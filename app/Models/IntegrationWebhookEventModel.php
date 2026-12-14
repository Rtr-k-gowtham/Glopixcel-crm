<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class IntegrationWebhookEventModel extends Model
{
    protected $table         = 'integration_webhook_events';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'provider', 'external_event_id', 'tenant_id', 'payload',
        'processing_status', 'error_message', 'received_at', 'processed_at',
    ];
}
