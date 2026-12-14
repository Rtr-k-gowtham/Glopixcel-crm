<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Models\IntegrationAccountModel;
use App\Models\IntegrationModel;
use App\Models\IntegrationSettingModel;
use App\Models\IntegrationSourceModel;
use App\Models\IntegrationTokenModel;
use App\Services\ActivityLogService;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class IntegrationRegistryService
{
    private BaseConnection $db;
    private IntegrationModel $integrationModel;
    private IntegrationAccountModel $accountModel;
    private ActivityLogService $activityLog;

    public function __construct()
    {
        $this->db               = db_connect();
        $this->integrationModel = model(IntegrationModel::class);
        $this->accountModel     = model(IntegrationAccountModel::class);
        $this->activityLog      = new ActivityLogService();
    }

    /**
     * Get dashboard KPIs and integration catalog with tenant-scoped account counts.
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(int $tenantId): array
    {
        $catalog  = $this->integrationModel->orderBy('id', 'ASC')->findAll();
        $accounts = $this->getTenantAccounts($tenantId);

        $byInt = [];
        foreach ($accounts as $acc) {
            $byInt[(int) $acc['integration_id']][] = $acc;
        }

        $connectedCount    = 0;
        $disconnectedCount = 0;
        foreach ($catalog as &$item) {
            $accs = $byInt[(int) $item['id']] ?? [];
            $activeAccs = array_filter($accs, static fn ($a) => $a['connection_status'] === 'connected');
            $item['accounts']          = $accs;
            $item['connected_count']   = count($activeAccs);
            $item['is_connected']      = count($activeAccs) > 0;
            $item['last_synced_at']    = null;
            foreach ($accs as $a) {
                if (! empty($a['last_synced_at']) && ($item['last_synced_at'] === null || $a['last_synced_at'] > $item['last_synced_at'])) {
                    $item['last_synced_at'] = $a['last_synced_at'];
                }
            }
            if ($item['is_connected']) {
                $connectedCount++;
            } else {
                $disconnectedCount++;
            }
        }
        unset($item);

        $activeSyncs = $this->db->table('integration_settings')
            ->where('tenant_id', $tenantId)
            ->where('sync_enabled', 1)
            ->countAllResults();

        $failedSyncs = $this->db->table('integration_sync_logs')
            ->where('tenant_id', $tenantId)
            ->where('status', 'failed')
            ->countAllResults();

        $totalSyncedRecords = $this->db->table('integration_sync_logs')
            ->where('tenant_id', $tenantId)
            ->where('status', 'success')
            ->countAllResults();

        $lastSyncRow = $this->db->table('integration_sync_logs')
            ->select('created_at')
            ->where('tenant_id', $tenantId)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->get()
            ->getRowArray();

        return [
            'kpis' => [
                'total_integrations'        => count($catalog),
                'connected_integrations'    => $connectedCount,
                'disconnected_integrations' => $disconnectedCount,
                'active_syncs'              => $activeSyncs,
                'failed_syncs'              => $failedSyncs,
                'last_sync_at'              => $lastSyncRow['created_at'] ?? null,
                'total_records_synced'      => $totalSyncedRecords,
            ],
            'integrations' => $catalog,
            'accounts'     => $accounts,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getTenantAccounts(int $tenantId, ?string $provider = null): array
    {
        $builder = $this->db->table('integration_accounts a')
            ->select('a.*, i.provider, i.name AS integration_name, i.category, s.sync_enabled, s.sync_frequency, s.last_sync_at')
            ->join('integrations i', 'i.id = a.integration_id', 'inner')
            ->join('integration_settings s', 's.integration_account_id = a.id', 'left')
            ->where('a.tenant_id', $tenantId);

        if ($provider !== null && $provider !== '') {
            $builder->where('i.provider', $provider);
        }

        $accounts = $builder->orderBy('a.id', 'DESC')->get()->getResultArray();
        foreach ($accounts as &$acc) {
            $acc['sources'] = model(IntegrationSourceModel::class)
                ->where('tenant_id', $tenantId)
                ->where('integration_account_id', (int) $acc['id'])
                ->orderBy('id', 'DESC')
                ->findAll();
        }
        unset($acc);

        return $accounts;
    }

    public function getAuthorizedAccount(int $accountId, int $tenantId): array
    {
        $acc = $this->db->table('integration_accounts a')
            ->select('a.*, i.provider, i.name AS integration_name')
            ->join('integrations i', 'i.id = a.integration_id', 'inner')
            ->where('a.id', $accountId)
            ->where('a.tenant_id', $tenantId)
            ->get()
            ->getRowArray();

        if (! $acc) {
            throw new RuntimeException('Integration account not found or access denied.');
        }

        return $acc;
    }

    public function upsertOAuthConnection(
        int $tenantId,
        int $userId,
        string $provider,
        string $externalAccountId,
        string $accountName,
        string $accessToken,
        ?string $refreshToken,
        ?string $expiresAt,
        string $scopes
    ): int {
        $integration = $this->integrationModel->where('provider', $provider)->first();
        if ($integration === null) {
            throw new RuntimeException("Integration provider '{$provider}' is not registered.");
        }

        $enc      = new TokenEncryptionService();
        $now      = date('Y-m-d H:i:s');
        $existing = $this->accountModel
            ->where('tenant_id', $tenantId)
            ->where('integration_id', (int) $integration['id'])
            ->where('external_account_id', $externalAccountId)
            ->first();

        if ($existing !== null) {
            $accountId = (int) $existing['id'];
            $this->accountModel->update($accountId, [
                'account_name'      => $accountName,
                'connection_status' => 'connected',
                'is_enabled'        => 1,
                'connected_by'      => $userId,
                'connected_at'      => $now,
            ]);
        } else {
            $accountId = (int) $this->accountModel->insert([
                'tenant_id'           => $tenantId,
                'integration_id'      => (int) $integration['id'],
                'account_name'        => $accountName,
                'external_account_id' => $externalAccountId,
                'connection_status'   => 'connected',
                'is_enabled'          => 1,
                'connected_by'        => $userId,
                'connected_at'        => $now,
            ], true);
        }

        $tokModel = model(IntegrationTokenModel::class);
        $tokRow   = $tokModel->where('integration_account_id', $accountId)->first();
        $tokData  = [
            'tenant_id'              => $tenantId,
            'integration_account_id' => $accountId,
            'encrypted_access_token' => $enc->encrypt($accessToken),
            'token_expires_at'       => $expiresAt,
            'scopes'                 => $scopes,
        ];
        if ($refreshToken !== null && $refreshToken !== '') {
            $tokData['encrypted_refresh_token'] = $enc->encrypt($refreshToken);
        }
        if ($tokRow !== null) {
            $tokModel->update((int) $tokRow['id'], $tokData);
        } else {
            $tokModel->insert($tokData);
        }

        $setModel = model(IntegrationSettingModel::class);
        if ($setModel->where('integration_account_id', $accountId)->first() === null) {
            $setModel->insert([
                'tenant_id'              => $tenantId,
                'integration_account_id' => $accountId,
                'settings_json'          => json_encode([]),
                'sync_enabled'           => 1,
                'sync_frequency'         => 15,
            ]);
        }

        $this->activityLog->log('integrations', 'connected', "Connected {$integration['name']} account: {$accountName}", null, $userId);

        return $accountId;
    }

    public function renameAccount(int $accountId, int $tenantId, string $newName): void
    {
        $this->getAuthorizedAccount($accountId, $tenantId);
        $this->accountModel->update($accountId, ['account_name' => trim($newName)]);
    }

    public function toggleAccount(int $accountId, int $tenantId): int
    {
        $acc = $this->getAuthorizedAccount($accountId, $tenantId);
        $new = ((int) $acc['is_enabled']) === 1 ? 0 : 1;
        $this->accountModel->update($accountId, ['is_enabled' => $new]);

        return $new;
    }

    public function disconnectAccount(int $accountId, int $tenantId, int $actorId): void
    {
        $acc = $this->getAuthorizedAccount($accountId, $tenantId);

        // Remove encrypted tokens & pause sources without deleting previously imported CRM leads
        model(IntegrationTokenModel::class)->where('integration_account_id', $accountId)->delete();
        model(IntegrationSourceModel::class)->where('integration_account_id', $accountId)->set(['status' => 'paused'])->update();
        model(IntegrationSettingModel::class)->where('integration_account_id', $accountId)->set(['sync_enabled' => 0])->update();
        $this->accountModel->update($accountId, [
            'connection_status' => 'disconnected',
            'is_enabled'        => 0,
        ]);

        $this->activityLog->log('integrations', 'disconnected', "Disconnected {$acc['integration_name']} account: {$acc['account_name']}", null, $actorId);
    }
}
