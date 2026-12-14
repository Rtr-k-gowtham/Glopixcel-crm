<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class MilestoneModel extends Model
{
    protected $table          = 'tm_milestones';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'tenant_id', 'milestone_code', 'project_id', 'name', 'description',
        'owner_id', 'start_date', 'due_date', 'completion_date', 'estimated_hours',
        'weight', 'progress_percent', 'status', 'completion_criteria', 'depends_on_id',
        'deliverables', 'sort_order', 'created_by', 'updated_by',
    ];
}
