<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class TimeEntryModel extends Model
{
    protected $table         = 'tm_time_entries';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'task_id', 'project_id', 'user_id', 'timesheet_id', 'source',
        'work_date', 'started_at', 'paused_at', 'ended_at', 'accumulated_seconds',
        'duration_minutes', 'is_running', 'is_billable', 'notes', 'edit_reason',
    ];
}
