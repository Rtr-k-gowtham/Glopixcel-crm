<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class IntegrationAccountModel extends Model
{
    protected $table         = 'integration_accounts';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'integration_id', 'account_name', 'external_account_id',
        'connection_status', 'is_enabled', 'connected_by', 'connected_at', 'last_synced_at',
    ];
}
