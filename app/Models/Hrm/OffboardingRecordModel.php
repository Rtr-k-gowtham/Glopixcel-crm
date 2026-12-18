<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class OffboardingRecordModel extends Model
{
    protected $table         = 'hr_offboarding_records';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'employee_id', 'exit_type', 'resignation_date', 'notice_period_days',
        'last_working_date', 'reason', 'exit_interview_notes', 'settlement_amount',
        'status', 'manager_approved_by', 'hr_approved_by', 'access_deactivated', 'created_by',
    ];
}
