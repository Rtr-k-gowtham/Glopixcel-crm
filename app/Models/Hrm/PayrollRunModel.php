<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class PayrollRunModel extends Model
{
    protected $table         = 'hr_payroll_runs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'run_code', 'payroll_month', 'payroll_year', 'company_id',
        'branch_id', 'department_id', 'status', 'employee_count', 'total_gross',
        'total_deductions', 'total_employer', 'total_net', 'validation_json',
        'processed_by', 'approved_by', 'finalized_by', 'finalized_at',
    ];
}
