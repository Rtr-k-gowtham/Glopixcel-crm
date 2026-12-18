<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class AttendanceModel extends Model
{
    protected $table         = 'hr_attendance';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'employee_id', 'attendance_date', 'shift_id',
        'check_in_at', 'check_out_at', 'break_minutes', 'gross_minutes', 'net_minutes',
        'late_minutes', 'early_exit_mins', 'overtime_minutes', 'status_code',
        'source', 'work_mode', 'is_finalized', 'notes', 'created_by', 'updated_by',
    ];
}
