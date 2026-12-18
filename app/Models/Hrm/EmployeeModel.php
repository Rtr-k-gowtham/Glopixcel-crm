<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class EmployeeModel extends Model
{
    protected $table          = 'hr_employees';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'tenant_id', 'user_id', 'employee_code', 'first_name', 'last_name', 'full_name',
        'profile_photo_path', 'dob', 'gender', 'phone_number', 'personal_email', 'official_email',
        'address', 'emergency_contact_name', 'emergency_contact_phone', 'company_id', 'branch_id',
        'department_id', 'designation_id', 'employment_type_id', 'reporting_manager_id',
        'shift_id', 'weekly_off_policy_id', 'attendance_policy_id', 'holiday_group_id',
        'date_of_joining', 'probation_months', 'probation_end_date', 'confirmation_date',
        'last_working_date', 'work_location', 'work_mode', 'status',
        'pan_masked', 'uan_masked', 'esi_number_masked', 'created_by', 'updated_by',
    ];
}
