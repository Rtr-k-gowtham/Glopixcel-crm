<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\IntegrationSettingModel;
use App\Models\IntegrationSourceModel;
use App\Services\Integrations\FieldMappingService;
use App\Services\Integrations\GoogleSheetsIntegrationService;
use App\Services\Integrations\IntegrationLoggingService;
use App\Services\Integrations\IntegrationRegistryService;
use App\Services\Integrations\MetaIntegrationService;
use App\Services\Integrations\SyncEngineService;
use App\Services\Integrations\WebhookProcessingService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Integrations as IntegrationsConfig;

class Integrations extends BaseController
{
    public function index(): string
    {
        $tenantId = crm_current_tenant_id();
        $registry = new IntegrationRegistryService();
        $data     = $registry->getDashboardData($tenantId);
        $cfg      = config(IntegrationsConfig::class);

        return view('integrations/index', [
            'title'         => 'Integrations',
            'breadcrumbs'   => [['label' => 'Settings', 'url' => '/settings'], ['label' => 'Integrations']],
            'kpis'          => $data['kpis'],
            'integrations'  => $data['integrations'],
            'accounts'      => $data['accounts'],
            'crmFields'     => (new FieldMappingService())->getCrmFields(),
            'metaReady'     => $cfg->metaAppId !== '' && $cfg->metaAppSecret !== '',
            'googleReady'   => $cfg->googleClientId !== '' && $cfg->googleClientSecret !== '',
            'webhookUrl'    => rtrim(base_url(), '/') . '/api/webhooks/meta',
            'metaRedirect'  => $cfg->metaRedirectUri,
            'googleRedirect'=> $cfg->googleRedirectUri,
        ]);
    }

    public function dashboardApi(): ResponseInterface
    {
        $data = (new IntegrationRegistryService())->getDashboardData(crm_current_tenant_id());

        return crm_json_success('Integrations loaded.', $data);
    }

    public function accountsApi(): ResponseInterface
    {
        $provider = $this->request->getGet('provider');
        $accounts = (new IntegrationRegistryService())->getTenantAccounts(crm_current_tenant_id(), $provider ?: null);

        return crm_json_success('Accounts loaded.', $accounts);
    }

    public function renameAccountApi(int $id): ResponseInterface
    {
        $input = $this->getPayload();
        $name  = trim((string) ($input['account_name'] ?? ''));
        if ($name === '') {
            return crm_json_error('Account name is required.', [], 422);
        }
        try {
            (new IntegrationRegistryService())->renameAccount($id, crm_current_tenant_id(), $name);
            return crm_json_success('Connection renamed.');
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function toggleAccountApi(int $id): ResponseInterface
    {
        try {
            $state = (new IntegrationRegistryService())->toggleAccount($id, crm_current_tenant_id());
            return crm_json_success($state === 1 ? 'Connection enabled.' : 'Connection paused.', ['is_enabled' => $state]);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function disconnectAccountApi(int $id): ResponseInterface
    {
        try {
            (new IntegrationRegistryService())->disconnectAccount($id, crm_current_tenant_id(), (int) auth('session')->id());
            return crm_json_success('Account disconnected and credentials removed.');
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function saveAccountSettingsApi(int $id): ResponseInterface
    {
        $tenantId = crm_current_tenant_id();
        try {
            (new IntegrationRegistryService())->getAuthorizedAccount($id, $tenantId);
            $input = $this->getPayload();
            $freq  = max(5, (int) ($input['sync_frequency'] ?? 15));
            $en    = ! empty($input['sync_enabled']) ? 1 : 0;
            model(IntegrationSettingModel::class)
                ->where('integration_account_id', $id)
                ->where('tenant_id', $tenantId)
                ->set(['sync_enabled' => $en, 'sync_frequency' => $freq])
                ->update();

            return crm_json_success('Sync settings updated.');
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function toggleSourceApi(int $sourceId): ResponseInterface
    {
        $tenantId = crm_current_tenant_id();
        $srcModel = model(IntegrationSourceModel::class);
        $src      = $srcModel->where('id', $sourceId)->where('tenant_id', $tenantId)->first();
        if ($src === null) {
            return crm_json_error('Source not found.', [], 404);
        }
        $next = $src['status'] === 'active' ? 'paused' : 'active';
        $srcModel->update($sourceId, ['status' => $next]);

        return crm_json_success("Source {$next}.", ['status' => $next]);
    }

    // --- Meta Lead Ads ---

    public function metaConnectApi(): ResponseInterface
    {
        try {
            $url = (new MetaIntegrationService())->getAuthorizationUrl(crm_current_tenant_id(), (int) auth('session')->id());
            return crm_json_success('Meta OAuth URL generated.', ['auth_url' => $url]);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function metaCallback(): RedirectResponse
    {
        $code  = (string) $this->request->getGet('code');
        $state = (string) $this->request->getGet('state');
        $err   = (string) ($this->request->getGet('error_description') ?: $this->request->getGet('error') ?: '');

        if ($err !== '' || $code === '') {
            return redirect()->to('/integrations')->with('error', 'Meta authorization cancelled or failed: ' . $err);
        }

        try {
            $res = (new MetaIntegrationService())->handleCallback($code, $state);
            return redirect()->to($res['redirect_after'])->with('success', 'Meta Lead Ads account connected successfully!');
        } catch (\Throwable $e) {
            return redirect()->to('/integrations')->with('error', 'Meta connection error: ' . $e->getMessage());
        }
    }

    public function metaPagesApi(): ResponseInterface
    {
        $accountId = (int) $this->request->getGet('account_id');
        try {
            $pages = (new MetaIntegrationService())->getPages($accountId, crm_current_tenant_id());
            return crm_json_success('Pages loaded.', $pages);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function metaFormsApi(): ResponseInterface
    {
        $accountId = (int) $this->request->getGet('account_id');
        $pageId    = (string) $this->request->getGet('page_id');
        try {
            $forms = (new MetaIntegrationService())->getForms($accountId, crm_current_tenant_id(), $pageId);
            return crm_json_success('Forms loaded.', $forms);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function metaConfigureApi(): ResponseInterface
    {
        $input     = $this->getPayload();
        $accountId = (int) ($input['account_id'] ?? 0);
        try {
            $sourceId = (new MetaIntegrationService())->configureSource($accountId, crm_current_tenant_id(), $input);
            return crm_json_success('Meta Page & Form configured.', ['source_id' => $sourceId]);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function metaSyncApi(): ResponseInterface
    {
        $input     = $this->getPayload();
        $accountId = (int) ($input['account_id'] ?? 0);
        $sourceId  = (int) ($input['source_id'] ?? 0);
        try {
            $stats = (new MetaIntegrationService())->syncSource($accountId, crm_current_tenant_id(), $sourceId, (int) auth('session')->id());
            return crm_json_success("Sync complete: {$stats['imported']} imported, {$stats['duplicates']} duplicates, {$stats['failed']} failed.", $stats);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function metaTestApi(): ResponseInterface
    {
        $input     = $this->getPayload();
        $accountId = (int) ($input['account_id'] ?? 0);
        try {
            $res = (new MetaIntegrationService())->testConnection($accountId, crm_current_tenant_id());
            return crm_json_success('Meta connection verified: ' . $res['account_name'], $res);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    // --- Google Sheets ---

    public function googleConnectApi(): ResponseInterface
    {
        try {
            $url = (new GoogleSheetsIntegrationService())->getAuthorizationUrl(crm_current_tenant_id(), (int) auth('session')->id());
            return crm_json_success('Google OAuth URL generated.', ['auth_url' => $url]);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function googleCallback(): RedirectResponse
    {
        $code  = (string) $this->request->getGet('code');
        $state = (string) $this->request->getGet('state');
        $err   = (string) ($this->request->getGet('error') ?: '');

        if ($err !== '' || $code === '') {
            return redirect()->to('/integrations')->with('error', 'Google authorization cancelled or failed: ' . $err);
        }

        try {
            $stateRow = db_connect()->table('integration_oauth_states')
                ->select('provider')
                ->where('state_token', $state)
                ->get()
                ->getRowArray();

            if (($stateRow['provider'] ?? '') === 'google_meet') {
                $res = (new \App\Services\Meetings\GoogleOAuthService())->handleCallback($code, $state);
                return redirect()->to($res['redirect_after'] ?? '/integrations/google-meet')->with('success', 'Google Meet & Calendar connected successfully!');
            }

            $res = (new GoogleSheetsIntegrationService())->handleCallback($code, $state);
            return redirect()->to($res['redirect_after'])->with('success', 'Google Sheets account connected successfully!');
        } catch (\Throwable $e) {
            return redirect()->to('/integrations')->with('error', 'Google connection error: ' . $e->getMessage());
        }
    }

    public function googleSpreadsheetsApi(): ResponseInterface
    {
        $accountId = (int) $this->request->getGet('account_id');
        try {
            $files = (new GoogleSheetsIntegrationService())->getSpreadsheets($accountId, crm_current_tenant_id());
            return crm_json_success('Spreadsheets loaded.', $files);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function googleWorksheetsApi(): ResponseInterface
    {
        $accountId     = (int) $this->request->getGet('account_id');
        $spreadsheetId = (string) $this->request->getGet('spreadsheet_id');
        $sheetName     = $this->request->getGet('sheet');
        try {
            $data = (new GoogleSheetsIntegrationService())->getWorksheetsAndHeaders($accountId, crm_current_tenant_id(), $spreadsheetId, $sheetName ?: null);
            return crm_json_success('Worksheets & headers loaded.', $data);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function googleConfigureApi(): ResponseInterface
    {
        $input     = $this->getPayload();
        $accountId = (int) ($input['account_id'] ?? 0);
        try {
            $sourceId = (new GoogleSheetsIntegrationService())->configureSource($accountId, crm_current_tenant_id(), $input);
            return crm_json_success('Google Sheet source configured.', ['source_id' => $sourceId]);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function googleSyncApi(): ResponseInterface
    {
        $input     = $this->getPayload();
        $accountId = (int) ($input['account_id'] ?? 0);
        $sourceId  = (int) ($input['source_id'] ?? 0);
        try {
            $stats = (new GoogleSheetsIntegrationService())->syncSource($accountId, crm_current_tenant_id(), $sourceId, (int) auth('session')->id());
            return crm_json_success("Sheet sync complete: {$stats['imported']} imported, {$stats['duplicates']} duplicates, {$stats['failed']} failed.", $stats);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    // --- Universal Field Mapping ---

    public function getMappingsApi(): ResponseInterface
    {
        $sourceId = (int) $this->request->getGet('source_id');
        $svc      = new FieldMappingService();
        $saved    = $svc->getMappings(crm_current_tenant_id(), $sourceId);

        return crm_json_success('Mappings loaded.', [
            'mappings'   => $saved,
            'crm_fields' => $svc->getCrmFields(),
        ]);
    }

    public function saveMappingsApi(): ResponseInterface
    {
        $input    = $this->getPayload();
        $sourceId = (int) ($input['source_id'] ?? 0);
        $mappings = is_array($input['mappings'] ?? null) ? $input['mappings'] : [];

        try {
            (new FieldMappingService())->saveMappings(crm_current_tenant_id(), $sourceId, $mappings);
            return crm_json_success('Field mappings saved.');
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    // --- Sync Logs & Retry ---

    public function syncLogsApi(): ResponseInterface
    {
        $filters = [
            'provider'   => $this->request->getGet('provider'),
            'status'     => $this->request->getGet('status'),
            'account_id' => $this->request->getGet('account_id'),
            'event_type' => $this->request->getGet('event_type'),
            'date_from'  => $this->request->getGet('date_from'),
            'date_to'    => $this->request->getGet('date_to'),
        ];
        $logs = (new IntegrationLoggingService())->getLogs(crm_current_tenant_id(), $filters);

        return crm_json_success('Sync logs loaded.', $logs);
    }

    public function retryLogApi(int $logId): ResponseInterface
    {
        try {
            $updated = (new SyncEngineService())->retryLog($logId, crm_current_tenant_id(), (int) auth('session')->id());
            return crm_json_success('Retry executed (' . strtoupper((string) ($updated['status'] ?? '')) . ').', $updated);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function exportLogsApi(): ResponseInterface
    {
        $logs = (new IntegrationLoggingService())->getLogs(crm_current_tenant_id(), [
            'provider' => $this->request->getGet('provider'),
            'status'   => $this->request->getGet('status'),
        ]);

        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, ['ID', 'Provider', 'Account', 'Event Type', 'External ID', 'CRM Lead ID', 'Status', 'Duration (ms)', 'Error', 'Date']);
        foreach ($logs as $l) {
            fputcsv($fh, [
                $l['id'],
                $l['provider'],
                $l['account_name'] ?? '-',
                $l['event_type'],
                $l['external_record_id'] ?? '-',
                $l['crm_record_id'] ?? '-',
                $l['status'],
                $l['execution_time_ms'],
                $l['error_message'] ?? '',
                $l['created_at'],
            ]);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="integration-sync-logs-' . date('Ymd-His') . '.csv"')
            ->setBody((string) $csv);
    }

    // --- Public Meta Webhook Verification & Ingestion ---

    public function metaWebhookVerify(): ResponseInterface
    {
        $mode      = trim((string) ($this->request->getGet('hub_mode') ?? ($_GET['hub_mode'] ?? '')));
        $token     = trim((string) ($this->request->getGet('hub_verify_token') ?? ($_GET['hub_verify_token'] ?? '')));
        $challenge = (string) ($this->request->getGet('hub_challenge') ?? ($_GET['hub_challenge'] ?? ''));
        $expected  = trim((string) config(IntegrationsConfig::class)->metaWebhookVerifyToken);

        if ($mode === 'subscribe' && $expected !== '' && hash_equals($expected, $token)) {
            return $this->response
                ->setStatusCode(200)
                ->setContentType('text/plain')
                ->setBody($challenge);
        }

        return $this->response
            ->setStatusCode(403)
            ->setContentType('text/plain')
            ->setBody('Verification failed.');
    }

    public function metaWebhookReceive(): ResponseInterface
    {
        $rawBody = (string) $this->request->getBody();
        $sig     = (string) $this->request->getHeaderLine('X-Hub-Signature-256');
        $metaSvc = new MetaIntegrationService();

        if (! $metaSvc->verifySignature($rawBody, $sig)) {
            return $this->response->setStatusCode(403)->setJSON(['error' => 'Invalid webhook signature.']);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload)) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'Invalid JSON payload.']);
        }

        $res = (new WebhookProcessingService())->processMetaWebhook($payload);

        return $this->response->setStatusCode(200)->setJSON(['status' => 'ok', 'result' => $res]);
    }

    /**
     * @return array<string, mixed>
     */
    private function getPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }

        return $this->request->getPost();
    }
}
