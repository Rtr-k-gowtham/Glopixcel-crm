<?php

declare(strict_types=1);

namespace App\Models\Meetings;

use CodeIgniter\Model;

class GoogleAccountModel extends Model
{
    protected $table         = 'crm_google_accounts';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id',
        'user_id',
        'google_email',
        'authentication_type',
        'impersonated_email',
        'encrypted_refresh_token',
        'encrypted_access_token',
        'encrypted_service_json',
        'service_account_json_path',
        'token_expiry',
        'calendar_id',
        'scopes',
        'meet_enabled',
        'is_default',
        'connection_status',
        'last_error',
        'last_sync_at',
        'sync_token',
    ];
}
