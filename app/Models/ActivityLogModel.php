<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ActivityLogModel extends Model
{
    protected $table         = 'activity_logs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'lead_id',
        'user_id',
        'module',
        'action',
        'description',
        'metadata',
        'ip_address',
        'created_at',
    ];
}
