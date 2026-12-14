<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class IntegrationSyncLogModel extends Model
{
    protected $table         = 'integration_sync_logs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'integration_account_id', 'integration_source_id', 'provider',
        'external_record_id', 'crm_record_id', 'event_type', 'status', 'error_message',
        'raw_payload', 'retry_count', 'next_retry_at', 'execution_time_ms',
    ];
}
