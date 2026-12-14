<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Models\IntegrationAccountModel;
use App\Models\IntegrationSourceModel;
use App\Models\IntegrationTokenModel;
use Config\Integrations as IntegrationsConfig;
use RuntimeException;

class GoogleSheetsIntegrationService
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
        return $this->config->googleClientId !== '' && $this->config->googleClientSecret !== '';
    }

    public function getAuthorizationUrl(int $tenantId, int $userId): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Google OAuth credentials (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET) are not configured in .env.');
        }

        $state  = $this->oauth->createState($tenantId, $userId, 'google_sheets', '/integrations');
        $scopes = implode(' ', [
            'https://www.googleapis.com/auth/spreadsheets.readonly',
            'https://www.googleapis.com/auth/drive.readonly',
            'https://www.googleapis.com/auth/userinfo.email',
            'https://www.googleapis.com/auth/userinfo.profile',
        ]);

        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id'     => $this->config->googleClientId,
            'redirect_uri'  => $this->config->googleRedirectUri,
            'response_type' => 'code',
            'scope'         => $scopes,
            'access_type'   => 'offline',
            'prompt'        => 'consent',
            'state'         => $state,
        ]);
    }

    public function handleCallback(string $code, string $state): array
    {
        $stateRow = $this->oauth->consumeState($state, 'google_sheets');
        $tenantId = (int) $stateRow['tenant_id'];
        $userId   = (int) $stateRow['user_id'];

        $client = service('curlrequest');
        $res    = $client->post('https://oauth2.googleapis.com/token', [
            'form_params' => [
                'code'          => $code,
                'client_id'     => $this->config->googleClientId,
                'client_secret' => $this->config->googleClientSecret,
                'redirect_uri'  => $this->config->googleRedirectUri,
                'grant_type'    => 'authorization_code',
            ],
            'http_errors' => false,
            'timeout'     => 20,
        ]);

        $body = json_decode((string) $res->getBody(), true) ?: [];
        if ($res->getStatusCode() >= 400 || empty($body['access_token'])) {
            throw new RuntimeException($body['error_description'] ?? $body['error'] ?? 'Google OAuth token exchange failed.');
        }

        $accessToken  = (string) $body['access_token'];
        $refreshToken = $body['refresh_token'] ?? null;
        $expiresAt    = date('Y-m-d H:i:s', time() + (int) ($body['expires_in'] ?? 3600));

        $userInfo = $this->googleGet('https://www.googleapis.com/oauth2/v2/userinfo', $accessToken);
        $extId    = (string) ($userInfo['id'] ?? $userInfo['email'] ?? 'google_' . time());
        $accName  = (string) ($userInfo['email'] ?? $userInfo['name'] ?? 'Google Account');

        $accountId = $this->registry->upsertOAuthConnection(
            $tenantId,
            $userId,
            'google_sheets',
            $extId,
            $accName,
            $accessToken,
            $refreshToken,
            $expiresAt,
            'spreadsheets.readonly drive.readonly'
        );

        return ['account_id' => $accountId, 'redirect_after' => $stateRow['redirect_after'] ?: '/integrations'];
    }

    /**
     * List accessible Google Spreadsheets via Drive API.
     *
     * @return list<array<string, mixed>>
     */
    public function getSpreadsheets(int $accountId, int $tenantId): array
    {
        $token = $this->getValidAccessToken($accountId, $tenantId);
        $res   = $this->googleGet('https://www.googleapis.com/drive/v3/files?' . http_build_query([
            'q'        => "mimeType='application/vnd.google-apps.spreadsheet' and trashed=false",
            'fields'   => 'files(id,name,modifiedTime)',
            'pageSize' => 50,
        ]), $token);

        return $res['files'] ?? [];
    }

    /**
     * List worksheets and header row for a specific spreadsheet.
     *
     * @return array{worksheets: list<string>, headers: list<string>}
     */
    public function getWorksheetsAndHeaders(int $accountId, int $tenantId, string $spreadsheetId, ?string $sheetName = null): array
    {
        $token = $this->getValidAccessToken($accountId, $tenantId);
        $meta  = $this->googleGet("https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheetId}?fields=sheets.properties.title", $token);
        $sheets = [];
        foreach (($meta['sheets'] ?? []) as $s) {
            if (! empty($s['properties']['title'])) {
                $sheets[] = (string) $s['properties']['title'];
            }
        }

        $targetSheet = $sheetName ?: ($sheets[0] ?? 'Sheet1');
        $headers     = [];
        if ($targetSheet !== '') {
            $range = rawurlencode("'{$targetSheet}'!1:1");
            $vals  = $this->googleGet("https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheetId}/values/{$range}", $token);
            $headers = array_values(array_filter(array_map('trim', $vals['values'][0] ?? []), static fn ($v) => $v !== ''));
        }

        return ['worksheets' => $sheets, 'headers' => $headers];
    }

    public function configureSource(int $accountId, int $tenantId, array $input): int
    {
        $this->registry->getAuthorizedAccount($accountId, $tenantId);
        $spreadsheetId   = trim((string) ($input['spreadsheet_id'] ?? ''));
        $spreadsheetName = trim((string) ($input['spreadsheet_name'] ?? 'Google Sheet'));
        $worksheetName   = trim((string) ($input['worksheet_name'] ?? 'Sheet1'));

        if ($spreadsheetId === '' || $worksheetName === '') {
            throw new RuntimeException('Spreadsheet ID and Worksheet name are required.');
        }

        $srcModel = model(IntegrationSourceModel::class);
        $existing = $srcModel
            ->where('tenant_id', $tenantId)
            ->where('integration_account_id', $accountId)
            ->where('spreadsheet_id', $spreadsheetId)
            ->where('worksheet_name', $worksheetName)
            ->first();

        $data = [
            'tenant_id'              => $tenantId,
            'integration_account_id' => $accountId,
            'source_type'            => 'google_sheet',
            'spreadsheet_id'         => $spreadsheetId,
            'worksheet_name'         => $worksheetName,
            'source_name'            => "{$spreadsheetName} ({$worksheetName})",
            'status'                 => 'active',
        ];

        if ($existing !== null) {
            $srcModel->update((int) $existing['id'], $data);
            return (int) $existing['id'];
        }

        $data['last_synced_row'] = 1; // Header row is row 1
        return (int) $srcModel->insert($data, true);
    }

    /**
     * Poll new rows added after last_synced_row and import them into CRM.
     *
     * @return array{imported: int, duplicates: int, failed: int}
     */
    public function syncSource(int $accountId, int $tenantId, int $sourceId, int $actorId): array
    {
        $srcModel = model(IntegrationSourceModel::class);
        $source   = $srcModel
            ->where('id', $sourceId)
            ->where('tenant_id', $tenantId)
            ->where('integration_account_id', $accountId)
            ->first();
        if ($source === null) {
            throw new RuntimeException('Google Sheet source not found.');
        }

        $token     = $this->getValidAccessToken($accountId, $tenantId);
        $sheetId   = (string) $source['spreadsheet_id'];
        $sheetName = (string) $source['worksheet_name'];
        $range     = rawurlencode("'{$sheetName}'!A1:ZZ");
        $resp      = $this->googleGet("https://sheets.googleapis.com/v4/spreadsheets/{$sheetId}/values/{$range}", $token);

        $rows = $resp['values'] ?? [];
        if (count($rows) <= 1) {
            return ['imported' => 0, 'duplicates' => 0, 'failed' => 0];
        }

        $headers  = array_map(static fn ($h) => trim((string) $h), $rows[0]);
        $lastRow  = max(1, (int) ($source['last_synced_row'] ?? 1));
        $mapper   = new FieldMappingService();
        $importer = new LeadImportService();
        $logger   = new IntegrationLoggingService();
        $stats    = ['imported' => 0, 'duplicates' => 0, 'failed' => 0];

        for ($i = $lastRow; $i < count($rows); $i++) {
            $rowNum = $i + 1;
            $rawRow = $rows[$i];
            if (array_filter($rawRow, static fn ($v) => trim((string) $v) !== '') === []) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $colIdx => $colName) {
                if ($colName !== '') {
                    $assoc[$colName] = $rawRow[$colIdx] ?? '';
                }
            }

            $t0     = microtime(true);
            $mapped = $mapper->applyToRecord($tenantId, $sourceId, $assoc);
            $extId  = $sheetId . ':' . $sheetName . ':row_' . $rowNum;
            $result = $importer->importMappedLead($tenantId, $mapped, [
                'provider'           => 'google_sheets',
                'external_record_id' => $extId,
                'form_name'          => $sheetName,
                'page_name'          => $source['source_name'],
                'raw_payload'        => $assoc,
            ], $actorId);

            $ms = (int) round((microtime(true) - $t0) * 1000);
            $logger->record([
                'tenant_id'              => $tenantId,
                'integration_account_id' => $accountId,
                'integration_source_id'  => $sourceId,
                'provider'               => 'google_sheets',
                'external_record_id'     => $extId,
                'crm_record_id'          => $result['crm_record_id'],
                'event_type'             => 'sheet_poll',
                'status'                 => $result['status'],
                'error_message'          => $result['error'],
                'raw_payload'            => $assoc,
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

        $srcModel->update($sourceId, ['last_synced_row' => count($rows)]);
        model(IntegrationAccountModel::class)->update($accountId, ['last_synced_at' => date('Y-m-d H:i:s')]);

        return $stats;
    }

    private function getValidAccessToken(int $accountId, int $tenantId): string
    {
        $this->registry->getAuthorizedAccount($accountId, $tenantId);
        $tokModel = model(IntegrationTokenModel::class);
        $tok      = $tokModel->where('integration_account_id', $accountId)->where('tenant_id', $tenantId)->first();
        if ($tok === null) {
            throw new RuntimeException('No Google credentials found. Please reconnect.');
        }

        $accessToken = $this->enc->decrypt((string) $tok['encrypted_access_token']);
        $expiresAt   = $tok['token_expires_at'] ? strtotime((string) $tok['token_expires_at']) : 0;

        if ($expiresAt > 0 && $expiresAt <= time() + 60) {
            $refreshToken = $this->enc->decrypt((string) ($tok['encrypted_refresh_token'] ?? ''));
            if (! $refreshToken) {
                model(IntegrationAccountModel::class)->update($accountId, ['connection_status' => 'expired']);
                throw new RuntimeException('Google token expired and no refresh token is available. Please reconnect.');
            }

            $client = service('curlrequest');
            $res    = $client->post('https://oauth2.googleapis.com/token', [
                'form_params' => [
                    'client_id'     => $this->config->googleClientId,
                    'client_secret' => $this->config->googleClientSecret,
                    'refresh_token' => $refreshToken,
                    'grant_type'    => 'refresh_token',
                ],
                'http_errors' => false,
                'timeout'     => 20,
            ]);
            $body = json_decode((string) $res->getBody(), true) ?: [];
            if ($res->getStatusCode() >= 400 || empty($body['access_token'])) {
                model(IntegrationAccountModel::class)->update($accountId, ['connection_status' => 'expired']);
                throw new RuntimeException('Failed to refresh Google access token. Please reconnect.');
            }

            $accessToken = (string) $body['access_token'];
            $tokModel->update((int) $tok['id'], [
                'encrypted_access_token' => $this->enc->encrypt($accessToken),
                'token_expires_at'       => date('Y-m-d H:i:s', time() + (int) ($body['expires_in'] ?? 3600)),
            ]);
        }

        if (! $accessToken) {
            throw new RuntimeException('Unable to decrypt Google access token.');
        }

        return $accessToken;
    }

    private function googleGet(string $url, string $token): array
    {
        $client = service('curlrequest');
        $res    = $client->get($url, [
            'headers'     => ['Authorization' => 'Bearer ' . $token],
            'http_errors' => false,
            'timeout'     => 20,
        ]);
        $body = json_decode((string) $res->getBody(), true) ?: [];
        if ($res->getStatusCode() >= 400 || isset($body['error'])) {
            $msg = $body['error']['message'] ?? ('Google API HTTP ' . $res->getStatusCode());
            throw new RuntimeException($msg);
        }

        return $body;
    }
}
