<?php

declare(strict_types=1);

namespace App\Models\Meetings;

use CodeIgniter\Model;

class MeetingAutomationRuleModel extends Model
{
    protected $table         = 'crm_meeting_automation_rules';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id',
        'rule_name',
        'trigger_type',
        'conditions_json',
        'actions_json',
        'priority',
        'is_active',
        'created_by',
    ];
}
