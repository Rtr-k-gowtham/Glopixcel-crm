<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class TimesheetModel extends Model
{
    protected $table         = 'tm_timesheets';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'user_id', 'period_start', 'period_end', 'total_minutes',
        'billable_minutes', 'status', 'submitted_at', 'approved_by', 'approved_at',
        'rejection_reason',
    ];
}
