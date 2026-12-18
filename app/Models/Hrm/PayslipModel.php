<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class PayslipModel extends Model
{
    protected $table         = 'hr_payslips';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $allowedFields = [
        'tenant_id', 'payslip_number', 'payroll_run_id', 'payroll_item_id',
        'employee_id', 'payroll_month', 'payroll_year', 'generated_at',
    ];
}
