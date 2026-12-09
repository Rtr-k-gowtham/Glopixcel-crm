<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class MeetingModel extends Model
{
    protected $table         = 'meetings';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'lead_id',
        'meeting_type',
        'meeting_date',
        'meeting_time',
        'meeting_link',
        'meeting_location',
        'assigned_user_id',
        'agenda',
        'notes',
        'status',
        'created_by',
    ];
}
