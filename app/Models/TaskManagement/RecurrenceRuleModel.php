<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class RecurrenceRuleModel extends Model
{
    protected $table         = 'tm_task_recurrence_rules';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'title', 'template_payload_json', 'frequency', 'interval_value',
        'weekdays_json', 'working_day_rule', 'start_date', 'end_date', 'max_occurrences',
        'due_offset_days', 'holiday_policy', 'missed_policy', 'status',
        'occurrences_generated', 'next_run_date', 'last_generated_at', 'created_by',
    ];
}
