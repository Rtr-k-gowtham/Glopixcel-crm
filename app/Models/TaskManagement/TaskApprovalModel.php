<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class TaskApprovalModel extends Model
{
    protected $table         = 'tm_task_approvals';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'task_id', 'submitted_by', 'current_level', 'status',
        'completion_notes', 'actual_hours', 'submitted_at', 'decided_at',
    ];
}
