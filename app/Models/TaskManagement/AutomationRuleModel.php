<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class AutomationRuleModel extends Model
{
    protected $table         = 'tm_automation_rules';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['tenant_id', 'name', 'trigger_event', 'conditions_json', 'actions_json', 'is_active', 'created_by'];
}
