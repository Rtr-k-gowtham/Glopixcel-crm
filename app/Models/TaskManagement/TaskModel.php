<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class TaskModel extends Model
{
    protected $table          = 'tm_tasks';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'tenant_id', 'task_code', 'title', 'description', 'task_type',
        'company_id', 'branch_id', 'department_id', 'project_id', 'milestone_id',
        'parent_task_id', 'crm_entity_type', 'crm_entity_id',
        'primary_assignee_id', 'owner_id', 'assigned_by', 'reviewer_id',
        'priority', 'status', 'schedule_state', 'planned_start_date',
        'planned_start_time', 'due_date', 'due_time', 'scheduled_publish_at',
        'activated_at', 'completed_at', 'estimated_hours', 'actual_hours',
        'progress_percent', 'approval_required', 'is_billable', 'visibility',
        'is_template', 'is_archived', 'recurrence_rule_id', 'reminder_config_json',
        'sort_order', 'created_by', 'updated_by',
    ];
}
