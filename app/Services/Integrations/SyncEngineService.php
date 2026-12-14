<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Models\IntegrationAccountModel;
use App\Models\IntegrationSettingModel;
use App\Models\IntegrationSourceModel;
use App\Models\IntegrationSyncLogModel;
use RuntimeException;

class SyncEngineService
{
    private IntegrationLoggingService $logger;

    public function __construct()
    {
        $this->logger = new IntegrationLoggingService();
    }

    /**
     * Run all due scheduled syncs (for Google Sheets polling & failed retries).
     *
     * @return array{synced_sources: int, retried: int}
     */
    public function runScheduledSyncs(): array
    {
        $syncedSources = 0;
        $settingsRows  = model(IntegrationSettingModel::class)->where('sync_enabled', 1)->findAll();
        $nowTs         = time();

        foreach ($settingsRows as $st) {
            $freqMin  = max(5, (int) ($st['sync_frequency'] ?? 15));
            $lastSync = ! empty($st['last_sync_at']) ? strtotime((string) $st['last_sync_at']) : 0;
            if ($lastSync > 0 && ($nowTs - $lastSync) < ($freqMin * 60)) {
                continue;
            }

            $acc = model(IntegrationAccountModel::class)->find((int) $st['integration_account_id']);
            if ($acc === null || $acc['connection_status'] !== 'connected' || (int) $acc['is_enabled'] !== 1) {
                continue;
            }

            $sources = model(IntegrationSourceModel::class)
                ->where('integration_account_id', (int) $acc['id'])
                ->where('status', 'active')
                ->findAll();

            $actorId = (int) ($acc['connected_by'] ?: 1);
            foreach ($sources as $src) {
                try {
                    if ($src['source_type'] === 'google_sheet') {
                        (new GoogleSheetsIntegrationService())->syncSource((int) $acc['id'], (int) $acc['tenant_id'], (int) $src['id'], $actorId);
                        $syncedSources++;
                    } elseif ($src['source_type'] === 'meta_form') {
                        (new MetaIntegrationService())->syncSource((int) $acc['id'], (int) $acc['tenant_id'], (int) $src['id'], $actorId);
                        $syncedSources++;
                    }
                } catch (\Throwable $e) {
                    $this->logger->record([
                        'tenant_id'              => (int) $acc['tenant_id'],
                        'integration_account_id' => (int) $acc['id'],
                        'integration_source_id'  => (int) $src['id'],
                        'provider'               => $src['source_type'] === 'google_sheet' ? 'google_sheets' : 'meta_lead_ads',
                        'event_type'             => 'scheduled_sync',
                        'status'                 => 'failed',
                        'error_message'          => $e->getMessage(),
                        'next_retry_at'          => date('Y-m-d H:i:s', time() + 300),
                    ]);
                }
            }

            model(IntegrationSettingModel::class)->update((int) $st['id'], ['last_sync_at' => date('Y-m-d H:i:s')]);
        }

        // Retry failed logs whose exponential backoff window has arrived (max 3 auto retries)
        $retried  = 0;
        $dueLogs  = model(IntegrationSyncLogModel::class)
            ->where('status', 'failed')
            ->where('retry_count <', 3)
            ->where('next_retry_at <=', date('Y-m-d H:i:s'))
            ->findAll(25);

        foreach ($dueLogs as $log) {
            try {
                $this->retryLog((int) $log['id'], (int) $log['tenant_id'], 1);
                $retried++;
            } catch (\Throwable $e) {
                // Retry failure already recorded inside retryLog
            }
        }

        return ['synced_sources' => $syncedSources, 'retried' => $retried];
    }

    /**
     * Retry a failed sync log entry with exponential backoff.
     */
    public function retryLog(int $logId, int $tenantId, int $actorId): array
    {
        $logModel = model(IntegrationSyncLogModel::class);
        $log      = $logModel->where('id', $logId)->where('tenant_id', $tenantId)->first();
        if ($log === null) {
            throw new RuntimeException('Sync log entry not found.');
        }

        $raw = json_decode((string) ($log['raw_payload'] ?? '{}'), true);
        if (! is_array($raw) || $raw === []) {
            throw new RuntimeException('No raw payload stored for this log entry to retry.');
        }

        $t0       = microtime(true);
        $sourceId = (int) ($log['integration_source_id'] ?? 0);
        $mapper   = new FieldMappingService();
        $mapped   = $sourceId > 0 ? $mapper->applyToRecord($tenantId, $sourceId, $raw) : $raw;
        $importer = new LeadImportService();

        $res = $importer->importMappedLead($tenantId, $mapped, [
            'provider'           => $log['provider'],
            'external_record_id' => $log['external_record_id'] ?? '',
            'raw_payload'        => $raw,
        ], $actorId);

        $ms         = (int) round((microtime(true) - $t0) * 1000);
        $retryCount = ((int) $log['retry_count']) + 1;
        $backoffSec = (int) (pow(2, $retryCount) * 60);

        $logModel->update($logId, [
            'status'            => $res['status'],
            'crm_record_id'     => $res['crm_record_id'],
            'error_message'     => $res['error'],
            'retry_count'       => $retryCount,
            'next_retry_at'     => $res['status'] === 'failed' ? date('Y-m-d H:i:s', time() + $backoffSec) : null,
            'execution_time_ms' => $ms,
        ]);

        return $logModel->find($logId) ?? [];
    }
}
