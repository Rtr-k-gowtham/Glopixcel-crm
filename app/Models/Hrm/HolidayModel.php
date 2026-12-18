<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class HolidayModel extends Model
{
    protected $table         = 'hr_holidays';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'company_id', 'branch_id', 'holiday_group_id',
        'name', 'holiday_date', 'holiday_type', 'description', 'is_optional', 'status', 'created_by',
    ];
}
