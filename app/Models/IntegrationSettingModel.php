<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class IntegrationSettingModel extends Model
{
    protected $table         = 'integration_settings';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'integration_account_id', 'settings_json',
        'sync_enabled', 'sync_frequency', 'last_sync_at',
    ];
}
