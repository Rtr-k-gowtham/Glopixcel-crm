<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class EmployeeLeaveModel extends Model
{
    protected $table         = 'tm_employee_leaves';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['tenant_id', 'user_id', 'start_date', 'end_date', 'leave_type', 'status', 'reason'];
}
