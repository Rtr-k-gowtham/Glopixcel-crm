<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class ProjectModel extends Model
{
    protected $table          = 'tm_projects';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'tenant_id', 'project_code', 'name', 'description', 'project_type',
        'lead_id', 'deal_id', 'client_id', 'customer_name', 'company_id', 'branch_id',
        'department_id', 'manager_id', 'start_date', 'expected_end_date',
        'actual_end_date', 'estimated_hours', 'budget', 'priority', 'status',
        'progress_percent', 'billing_type', 'tags_text', 'settings_json',
        'is_template', 'created_by', 'updated_by',
    ];
}
