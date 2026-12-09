<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class FollowUpModel extends Model
{
    protected $table         = 'follow_ups';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'lead_id',
        'follow_up_date',
        'follow_up_time',
        'assigned_user_id',
        'status',
        'notes',
        'completed_at',
        'created_by',
    ];
}
