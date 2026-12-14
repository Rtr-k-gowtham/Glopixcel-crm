<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Models\IntegrationAccountModel;
use App\Models\IntegrationSourceModel;
use App\Models\IntegrationTokenModel;
use Config\Integrations as IntegrationsConfig;
use RuntimeException;

class MetaIntegrationService
{
    private IntegrationsConfig $config;
    private IntegrationRegistryService $registry;
    private TokenEncryptionService $enc;
    private OAuthConnectionService $oauth;

    public function __construct()
    {
        $this->config   = config(IntegrationsConfig::class);
        $this->registry = new IntegrationRegistryService();
        $this->enc      = new TokenEncryptionService();
        $this->oauth    = new OAuthConnectionService();
    }

    public function isConfigured(): bool
    {
        return $this->config->metaAppId !== '' && $this->config->metaAppSecret !== '';
    }

    public function getAuthorizationUrl(int $tenantId, int $userId): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Meta App credentials (META_APP_ID / META_APP_SECRET) are not configured in .env.');
        }

        $state  = $this->oauth->createState($tenantId, $userId, 'meta_lead_ads', '/integrations');
        $scopes = (string) (env('META_OAUTH_SCOPES') ?: implode(',', [
            'pages_show_list',
            'pages_read_engagement',
            'leads_retrieval',
        ]));

        return 'https://www.facebook.com/' . $this->config->metaGraphVersion . '/dialog/oauth?' . http_build_query([
            'client_id'     => $this->config->metaAppId,
            'redirect_uri'  => $this->config->metaRedirectUri,
            'state'         => $state,
            'scope'         => $scopes,
            'response_type' => 'code',
        ]);
    }

    /**
     * Handle Meta OAuth callback, exchange for long-lived token, and store encrypted credentials.
     */
    public function handleCallback(string $code, string $state): array
    {
        $stateRow = $this->oauth->consumeState($state, 'meta_lead_ads');
        $tenantId = (int) $stateRow['tenant_id'];
        $userId   = (int) $stateRow['user_id'];

        $tokenRes = $this->graphGet('/oauth/access_token', [
            'client_id'     => $this->config->metaAppId,
            'client_secret' => $this->config->metaAppSecret,
            'redirect_uri'  => $this->config->metaRedirectUri,
            'code'          => $code,
        ]);

        $shortToken = (string) ($tokenRes['access_token'] ?? '');
        if ($shortToken === '') {
            throw new RuntimeException('Failed to obtain Meta access token.');
        }

        // Exchange for 60-day long-lived token
        $longRes = $this->graphGet('/oauth/access_token', [
            'grant_type'        => 'fb_exchange_token',
            'client_id'         => $this->config->metaAppId,
            'client_secret'     => $this->config->metaAppSecret,
            'fb_exchange_token' => $shortToken,
        ]);

        $accessToken = (string) ($longRes['access_token'] ?? $shortToken);
        $expiresIn   = (int) ($longRes['expires_in'] ?? 5184000);
        $expiresAt   = date('Y-m-d H:i:s', time() + $expiresIn);

        $me = $this->graphGet('/me', ['fields' => 'id,name', 'access_token' => $accessToken]);
        $extId = (string) ($me['id'] ?? 'meta_' . time());
        $name  = (string) ($me['name'] ?? 'Meta Business Account');

        $accountId = $this->registry->upsertOAuthConnection(
            $tenantId,
            $userId,
            'meta_lead_ads',
            $extId,
            $name,
            $accessToken,
            null,
            $expiresAt,
            'leads_retrieval,pages_show_list,pages_read_engagement,pages_manage_metadata'
        );

        return ['account_id' => $accountId, 'redirect_after' => $stateRow['redirect_after'] ?: '/integrations'];
    }

    /**
     * Retrieve accessible Facebook Pages for a connected account.
     *
     * @return list<array<string, mixed>>
     */
    public function getPages(int $accountId, int $tenantId): array
    {
        $token = $this->getDecryptedToken($accountId, $tenantId);
        $res   = $this->graphGet('/me/accounts', [
            'fields'       => 'id,name,access_token,category,instagram_business_account',
            'access_token' => $token,
        ]);

        return $res['data'] ?? [];
    }

    /**
     * Retrieve Leadgen Forms for a specific Facebook Page.
     *
     * @return list<array<string, mixed>>
     */
    public function getForms(int $accountId, int $tenantId, string $pageId): array
    {
        $pages = $this->getPages($accountId, $tenantId);
        $pageToken = null;
        foreach ($pages as $p) {
            if ((string) $p['id'] === $pageId) {
                $pageToken = (string) ($p['access_token'] ?? '');
                break;
            }
        }
        if (! $pageToken) {
            $pageToken = $this->getDecryptedToken($accountId, $tenantId);
        }

        $res = $this->graphGet("/{$pageId}/leadgen_forms", [
            'fields'       => 'id,name,status,leads_count,questions',
            'access_token' => $pageToken,
        ]);

        return $res['data'] ?? [];
    }

    /**
     * Subscribe a Page to leadgen webhooks and save integration_sources.
     */
    public function configureSource(int $accountId, int $tenantId, array $input): int
    {
        $this->registry->getAuthorizedAccount($accountId, $tenantId);
        $pageId   = trim((string) ($input['page_id'] ?? ''));
        $pageName = trim((string) ($input['page_name'] ?? 'Facebook Page'));
        $formId   = trim((string) ($input['form_id'] ?? ''));
        $formName = trim((string) ($input['form_name'] ?? 'Lead Form'));

        if ($pageId === '' || $formId === '') {
            throw new RuntimeException('Page ID and Lead Form ID are required.');
        }

        // Subscribe page to leadgen webhook if page token is available
        try {
            $pages = $this->getPages($accountId, $tenantId);
            foreach ($pages as $p) {
                if ((string) $p['id'] === $pageId && ! empty($p['access_token'])) {
                    $this->graphPost("/{$pageId}/subscribed_apps", [
                        'subscribed_fields' => 'leadgen',
                        'access_token'      => $p['access_token'],
                    ]);
                    break;
                }
            }
        } catch (\Throwable $e) {
            // Continue saving source even if App Review / webhook subscription requires live review
        }

        $srcModel = model(IntegrationSourceModel::class);
        $existing = $srcModel
            ->where('tenant_id', $tenantId)
            ->where('integration_account_id', $accountId)
            ->where('external_form_id', $formId)
            ->first();

        $data = [
            'tenant_id'              => $tenantId,
            'integration_account_id' => $accountId,
            'source_type'            => 'meta_form',
            'external_page_id'       => $pageId,
            'external_page_name'     => $pageName,
            'external_form_id'       => $formId,
            'source_name'            => "{$pageName} — {$formName}",
            'status'                 => 'active',
        ];

        if ($existing !== null) {
            $srcModel->update((int) $existing['id'], $data);
            return (int) $existing['id'];
        }

        return (int) $srcModel->insert($data, true);
    }

    /**
     * Fetch a single lead from Meta Graph API by leadgen_id.
     *
     * @return array<string, mixed>
     */
    public function fetchLeadById(int $accountId, int $tenantId, string $leadgenId): array
    {
        $token = $this->getDecryptedToken($accountId, $tenantId);
        $res   = $this->graphGet("/{$leadgenId}", [
            'fields'       => 'id,created_time,field_data,ad_id,ad_name,adset_id,campaign_id,campaign_name,form_id,platform',
            'access_token' => $token,
        ]);

        return $this->flattenMetaLead($res);
    }

    /**
     * Manual sync of recent leads from a configured Meta form.
     *
     * @return array{imported: int, duplicates: int, failed: int}
     */
    public function syncSource(int $accountId, int $tenantId, int $sourceId, int $actorId): array
    {
        $source = model(IntegrationSourceModel::class)
            ->where('id', $sourceId)
            ->where('tenant_id', $tenantId)
            ->where('integration_account_id', $accountId)
            ->first();
        if ($source === null) {
            throw new RuntimeException('Meta form source not found.');
        }

        $token = $this->getDecryptedToken($accountId, $tenantId);
        $res   = $this->graphGet("/{$source['external_form_id']}/leads", [
            'fields'       => 'id,created_time,field_data,ad_id,ad_name,adset_id,campaign_id,campaign_name,form_id,platform',
            'limit'        => 50,
            'access_token' => $token,
        ]);

        $leads      = $res['data'] ?? [];
        $mapper     = new FieldMappingService();
        $importer   = new LeadImportService();
        $logger     = new IntegrationLoggingService();
        $stats      = ['imported' => 0, 'duplicates' => 0, 'failed' => 0];

        foreach ($leads as $rawLead) {
            $t0     = microtime(true);
            $flat   = $this->flattenMetaLead($rawLead);
            $mapped = $mapper->applyToRecord($tenantId, $sourceId, $flat);
            $result = $importer->importMappedLead($tenantId, $mapped, [
                'provider'           => 'meta_lead_ads',
                'external_record_id' => $flat['external_lead_id'] ?? '',
                'campaign_name'      => $flat['campaign_name'] ?? null,
                'form_name'          => $source['source_name'],
                'page_name'          => $source['external_page_name'],
                'raw_payload'        => $rawLead,
            ], $actorId);

            $ms = (int) round((microtime(true) - $t0) * 1000);
            $logger->record([
                'tenant_id'              => $tenantId,
                'integration_account_id' => $accountId,
                'integration_source_id'  => $sourceId,
                'provider'               => 'meta_lead_ads',
                'external_record_id'     => $flat['external_lead_id'] ?? null,
                'crm_record_id'          => $result['crm_record_id'],
                'event_type'             => 'manual_sync',
                'status'                 => $result['status'],
                'error_message'          => $result['error'],
                'raw_payload'            => $rawLead,
                'execution_time_ms'      => $ms,
            ]);

            if ($result['status'] === 'success') {
                $stats['imported']++;
            } elseif ($result['status'] === 'duplicate') {
                $stats['duplicates']++;
            } else {
                $stats['failed']++;
            }
        }

        model(IntegrationAccountModel::class)->update($accountId, ['last_synced_at' => date('Y-m-d H:i:s')]);

        return $stats;
    }

    public function testConnection(int $accountId, int $tenantId): array
    {
        $token = $this->getDecryptedToken($accountId, $tenantId);
        $me    = $this->graphGet('/me', ['fields' => 'id,name', 'access_token' => $token]);

        return ['ok' => ! empty($me['id']), 'account_name' => $me['name'] ?? '', 'external_id' => $me['id'] ?? ''];
    }

    public function verifySignature(string $rawBody, string $signatureHeader): bool
    {
        if ($this->config->metaAppSecret === '' || ! str_starts_with($signatureHeader, 'sha256=')) {
            return false;
        }
        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $this->config->metaAppSecret);

        return hash_equals($expected, $signatureHeader);
    }

    /**
     * @return array<string, mixed>
     */
    private function flattenMetaLead(array $raw): array
    {
        $flat = [
            'external_lead_id' => $raw['id'] ?? '',
            'created_time'     => $raw['created_time'] ?? '',
            'campaign_id'      => $raw['campaign_id'] ?? '',
            'campaign_name'    => $raw['campaign_name'] ?? '',
            'ad_id'            => $raw['ad_id'] ?? '',
            'ad_name'          => $raw['ad_name'] ?? '',
            'adset_id'         => $raw['adset_id'] ?? '',
            'form_id'          => $raw['form_id'] ?? '',
            'platform'         => $raw['platform'] ?? 'facebook',
        ];
        foreach (($raw['field_data'] ?? []) as $field) {
            $name = (string) ($field['name'] ?? '');
            $vals = $field['values'] ?? [];
            if ($name !== '') {
                $flat[$name] = is_array($vals) ? implode(', ', $vals) : (string) $vals;
            }
        }

        return $flat;
    }

    private function getDecryptedToken(int $accountId, int $tenantId): string
    {
        $this->registry->getAuthorizedAccount($accountId, $tenantId);
        $tok = model(IntegrationTokenModel::class)
            ->where('integration_account_id', $accountId)
            ->where('tenant_id', $tenantId)
            ->first();
        if ($tok === null) {
            throw new RuntimeException('No credentials found for this Meta account. Please reconnect.');
        }
        if (! empty($tok['token_expires_at']) && strtotime((string) $tok['token_expires_at']) < time()) {
            model(IntegrationAccountModel::class)->update($accountId, ['connection_status' => 'expired']);
            throw new RuntimeException('Meta access token has expired. Please reauthorize.');
        }

        $plain = $this->enc->decrypt((string) $tok['encrypted_access_token']);
        if (! $plain) {
            throw new RuntimeException('Unable to decrypt Meta access token.');
        }

        return $plain;
    }

    private function graphGet(string $path, array $query = []): array
    {
        $url = 'https://graph.facebook.com/' . $this->config->metaGraphVersion . $path . '?' . http_build_query($query);
        $client = service('curlrequest');
        $res    = $client->get($url, ['http_errors' => false, 'timeout' => 20]);
        $body   = json_decode((string) $res->getBody(), true) ?: [];

        if ($res->getStatusCode() >= 400 || isset($body['error'])) {
            $msg = $body['error']['message'] ?? ('Meta Graph API HTTP ' . $res->getStatusCode());
            throw new RuntimeException($msg);
        }

        return $body;
    }

    private function graphPost(string $path, array $params = []): array
    {
        $url    = 'https://graph.facebook.com/' . $this->config->metaGraphVersion . $path;
        $client = service('curlrequest');
        $res    = $client->post($url, ['form_params' => $params, 'http_errors' => false, 'timeout' => 20]);
        $body   = json_decode((string) $res->getBody(), true) ?: [];

        if ($res->getStatusCode() >= 400 || isset($body['error'])) {
            $msg = $body['error']['message'] ?? ('Meta Graph API HTTP ' . $res->getStatusCode());
            throw new RuntimeException($msg);
        }

        return $body;
    }
}
