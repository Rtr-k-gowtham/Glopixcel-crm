<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class LeaveRequestModel extends Model
{
    protected $table         = 'hr_leave_requests';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'employee_id', 'leave_type_id', 'start_date', 'end_date',
        'day_portion', 'total_days', 'reason', 'contact_info', 'attachment_path',
        'status', 'manager_id', 'approved_by', 'approval_notes', 'decided_at',
    ];
}
