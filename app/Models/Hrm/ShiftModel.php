<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class ShiftModel extends Model
{
    protected $table         = 'hr_shifts';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'code', 'name', 'shift_type', 'start_time', 'end_time',
        'break_minutes', 'min_full_day_hours', 'min_half_day_hours', 'grace_minutes',
        'early_exit_grace_mins', 'overtime_eligible', 'is_overnight', 'is_flexible', 'status',
    ];
}
