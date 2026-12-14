<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class IntegrationTokenModel extends Model
{
    protected $table         = 'integration_tokens';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'integration_account_id', 'encrypted_access_token',
        'encrypted_refresh_token', 'token_expires_at', 'scopes',
    ];
}
