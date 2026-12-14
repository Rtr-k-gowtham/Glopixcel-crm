<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class DealActivityModel extends Model
{
    protected $table          = 'deal_activities';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'deal_id',
        'activity_type',
        'title',
        'description',
        'follow_up_date',
        'follow_up_time',
        'is_completed',
        'user_id',
    ];
}
