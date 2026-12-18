<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class LeaveTypeModel extends Model
{
    protected $table         = 'hr_leave_types';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'code', 'name', 'is_paid', 'annual_allocation', 'monthly_accrual',
        'carry_forward_limit', 'max_accumulation', 'encashable', 'half_day_allowed',
        'requires_document', 'probation_eligible', 'min_days', 'max_days', 'status',
    ];
}
