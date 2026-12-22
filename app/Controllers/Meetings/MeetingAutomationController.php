<?php

declare(strict_types=1);

namespace App\Controllers\Meetings;

use App\Models\LeadModel;
use App\Models\Meetings\MeetingAutomationRuleModel;
use App\Models\ProductModel;
use App\Models\UserModel;
use App\Services\Meetings\MeetingAutomationService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class MeetingAutomationController extends BaseMeetingsController
{
    public function __construct(
        private readonly MeetingAutomationRuleModel $rules = new MeetingAutomationRuleModel(),
        private readonly MeetingAutomationService $automation = new MeetingAutomationService()
    ) {
    }

    public function index(): string
    {
        $tid  = $this->tenantId();
        $db   = Database::connect();
        $logs = $db->table('crm_meeting_automation_executions ex')
            ->select('ex.*, r.rule_name, l.lead_code, l.company_name')
            ->join('crm_meeting_automation_rules r', 'r.id = ex.rule_id', 'left')
            ->join('leads l', 'l.id = ex.lead_id', 'left')
            ->where('ex.tenant_id', $tid)
            ->orderBy('ex.id', 'DESC')
            ->limit(50)
            ->get()
            ->getResultArray();

        return view('meetings/automation', [
            'title'      => 'Meeting Automation Rules',
            'breadcrumbs'=> [['label' => 'Settings', 'url' => '/settings'], ['label' => 'Automation', 'url' => '/tm/automation'], ['label' => 'Meeting Automation']],
            'rules'      => $this->rules->where('tenant_id', $tid)->orderBy('priority', 'ASC')->findAll(),
            'executions' => $logs,
            'triggers'   => MeetingAutomationService::TRIGGERS,
            'users'      => model(UserModel::class)->getActiveAssignees(),
            'products'   => model(ProductModel::class)->getActiveList(),
            'leads'      => model(LeadModel::class)->select('id, lead_code, company_name')->orderBy('id', 'DESC')->findAll(50),
        ]);
    }

    public function listApi(): ResponseInterface
    {
        return crm_json_success('Automation rules loaded.', $this->rules->where('tenant_id', $this->tenantId())->orderBy('priority', 'ASC')->findAll());
    }

    public function saveApi(): ResponseInterface
    {
        $payload  = $this->getPayload();
        $ruleName = trim((string) ($payload['rule_name'] ?? ''));
        $trigger  = trim((string) ($payload['trigger_type'] ?? ''));
        if ($ruleName === '' || ! isset(MeetingAutomationService::TRIGGERS[$trigger])) {
            return crm_json_error('Valid rule name and trigger are required.', [], 422);
        }

        $conditions = is_array($payload['conditions'] ?? null) ? $payload['conditions'] : [];
        $actions    = is_array($payload['actions'] ?? null) ? $payload['actions'] : [];

        $this->rules->insert([
            'tenant_id'       => $this->tenantId(),
            'rule_name'       => $ruleName,
            'trigger_type'    => $trigger,
            'conditions_json' => json_encode($conditions),
            'actions_json'    => json_encode($actions),
            'priority'        => (int) ($payload['priority'] ?? 10),
            'is_active'       => isset($payload['is_active']) ? (int) (bool) $payload['is_active'] : 1,
            'created_by'      => $this->userId(),
        ]);

        return crm_json_success('Meeting automation rule saved.', $this->rules->find((int) $this->rules->getInsertID()), 201);
    }

    public function updateApi(int $id): ResponseInterface
    {
        $rule = $this->rules->where('id', $id)->where('tenant_id', $this->tenantId())->first();
        if (! $rule) {
            return crm_json_error('Rule not found.', [], 404);
        }
        $payload = $this->getPayload();
        $update  = [
            'rule_name'       => trim((string) ($payload['rule_name'] ?? $rule['rule_name'])),
            'trigger_type'    => trim((string) ($payload['trigger_type'] ?? $rule['trigger_type'])),
            'conditions_json' => is_array($payload['conditions'] ?? null) ? json_encode($payload['conditions']) : $rule['conditions_json'],
            'actions_json'    => is_array($payload['actions'] ?? null) ? json_encode($payload['actions']) : $rule['actions_json'],
            'priority'        => (int) ($payload['priority'] ?? $rule['priority']),
            'is_active'       => array_key_exists('is_active', $payload) ? (int) (bool) $payload['is_active'] : (int) $rule['is_active'],
        ];
        $this->rules->update($id, $update);
        return crm_json_success('Rule updated.', $this->rules->find($id));
    }

    public function toggleApi(int $id): ResponseInterface
    {
        $rule = $this->rules->where('id', $id)->where('tenant_id', $this->tenantId())->first();
        if (! $rule) {
            return crm_json_error('Rule not found.', [], 404);
        }
        $next = (int) $rule['is_active'] === 1 ? 0 : 1;
        $this->rules->update($id, ['is_active' => $next]);
        return crm_json_success($next === 1 ? 'Rule enabled.' : 'Rule disabled.', ['is_active' => $next]);
    }

    public function deleteApi(int $id): ResponseInterface
    {
        $rule = $this->rules->where('id', $id)->where('tenant_id', $this->tenantId())->first();
        if (! $rule) {
            return crm_json_error('Rule not found.', [], 404);
        }
        $this->rules->delete($id);
        return crm_json_success('Rule deleted.');
    }

    public function testRuleApi(int $id): ResponseInterface
    {
        $rule = $this->rules->where('id', $id)->where('tenant_id', $this->tenantId())->first();
        if (! $rule) {
            return crm_json_error('Rule not found.', [], 404);
        }
        $payload = $this->getPayload();
        $leadId  = (int) ($payload['lead_id'] ?? 0);
        $lead    = $leadId > 0 ? model(LeadModel::class)->findWithRelations($leadId) : model(LeadModel::class)->orderBy('id', 'DESC')->first();
        if (! $lead) {
            return crm_json_error('No lead available to simulate rule.', [], 422);
        }

        $res = $this->automation->evaluateLeadTrigger($this->tenantId(), (string) $rule['trigger_type'], $lead, [], $this->userId(), true);
        return crm_json_success('Dry-run simulation complete (no external notifications sent).', $res);
    }
}
