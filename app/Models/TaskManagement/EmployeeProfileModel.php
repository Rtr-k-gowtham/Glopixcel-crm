<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class EmployeeProfileModel extends Model
{
    protected $table         = 'tm_employee_profiles';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'user_id', 'company_id', 'branch_id', 'department_id',
        'reporting_manager_id', 'designation', 'work_start', 'work_end',
        'daily_capacity_hours', 'skills_json', 'hourly_rate',
    ];
}
