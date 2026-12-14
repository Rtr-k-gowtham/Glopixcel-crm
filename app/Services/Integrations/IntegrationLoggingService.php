<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Models\IntegrationSyncLogModel;
use CodeIgniter\Database\BaseConnection;

class IntegrationLoggingService
{
    private BaseConnection $db;
    private IntegrationSyncLogModel $logModel;

    public function __construct()
    {
        $this->db       = db_connect();
        $this->logModel = model(IntegrationSyncLogModel::class);
    }

    public function record(array $data): int
    {
        return (int) $this->logModel->insert([
            'tenant_id'              => (int) ($data['tenant_id'] ?? 1),
            'integration_account_id' => ! empty($data['integration_account_id']) ? (int) $data['integration_account_id'] : null,
            'integration_source_id'  => ! empty($data['integration_source_id']) ? (int) $data['integration_source_id'] : null,
            'provider'               => (string) ($data['provider'] ?? 'unknown'),
            'external_record_id'     => $data['external_record_id'] ?? null,
            'crm_record_id'          => ! empty($data['crm_record_id']) ? (int) $data['crm_record_id'] : null,
            'event_type'             => (string) ($data['event_type'] ?? 'sync'),
            'status'                 => (string) ($data['status'] ?? 'pending'),
            'error_message'          => $data['error_message'] ?? null,
            'raw_payload'            => isset($data['raw_payload']) ? (is_string($data['raw_payload']) ? $data['raw_payload'] : json_encode($data['raw_payload'], JSON_UNESCAPED_UNICODE)) : null,
            'retry_count'            => (int) ($data['retry_count'] ?? 0),
            'next_retry_at'          => $data['next_retry_at'] ?? null,
            'execution_time_ms'      => (int) ($data['execution_time_ms'] ?? 0),
        ], true);
    }

    /**
     * Query filtered sync logs strictly scoped by tenant_id.
     *
     * @return list<array<string, mixed>>
     */
    public function getLogs(int $tenantId, array $filters = []): array
    {
        $builder = $this->db->table('integration_sync_logs l')
            ->select('l.*, a.account_name, s.source_name')
            ->join('integration_accounts a', 'a.id = l.integration_account_id', 'left')
            ->join('integration_sources s', 's.id = l.integration_source_id', 'left')
            ->where('l.tenant_id', $tenantId);

        if (! empty($filters['provider'])) {
            $builder->where('l.provider', (string) $filters['provider']);
        }
        if (! empty($filters['status'])) {
            $builder->where('l.status', (string) $filters['status']);
        }
        if (! empty($filters['account_id'])) {
            $builder->where('l.integration_account_id', (int) $filters['account_id']);
        }
        if (! empty($filters['event_type'])) {
            $builder->where('l.event_type', (string) $filters['event_type']);
        }
        if (! empty($filters['date_from'])) {
            $builder->where('l.created_at >=', (string) $filters['date_from'] . ' 00:00:00');
        }
        if (! empty($filters['date_to'])) {
            $builder->where('l.created_at <=', (string) $filters['date_to'] . ' 23:59:59');
        }

        return $builder->orderBy('l.id', 'DESC')->limit(250)->get()->getResultArray();
    }
}
