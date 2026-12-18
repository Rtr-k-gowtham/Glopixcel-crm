<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class SalaryComponentModel extends Model
{
    protected $table         = 'hr_salary_components';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'code', 'name', 'category', 'calc_type', 'default_value',
        'percentage_of', 'formula_expr', 'wage_ceiling', 'is_taxable', 'is_statutory',
        'prorate_by_days', 'rounding_mode', 'sort_order', 'effective_from', 'status',
    ];
}
