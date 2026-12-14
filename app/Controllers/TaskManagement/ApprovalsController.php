<?php

declare(strict_types=1);

namespace App\Controllers\TaskManagement;

use App\Models\TaskManagement\AutomationRuleModel;
use App\Models\TaskManagement\BranchModel;
use App\Models\TaskManagement\DepartmentModel;
use App\Models\TaskManagement\HolidayModel;
use App\Models\TaskManagement\TaskTemplateModel;
use App\Services\TaskManagement\ApprovalService;
use App\Services\TaskManagement\ReportingService;
use App\Services\TaskManagement\TaskService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class ApprovalsController extends BaseTmController
{
    public function __construct(
        private readonly ApprovalService $approvals = new ApprovalService(),
        private readonly ReportingService $reporting = new ReportingService(),
        private readonly TaskService $tasks = new TaskService()
    ) {
    }

    public function index(): string|ResponseInterface
    {
        $pending = $this->approvals->listPendingApprovals($this->tenantId(), $this->canViewAll() ? null : $this->userId());
        $extRequests = Database::connect()->table('tm_extension_requests er')
            ->select('er.*, t.task_code, t.title as task_title, u.full_name as requester_name')
            ->join('tm_tasks t', 't.id = er.task_id', 'inner')
            ->join('users u', 'u.id = er.requested_by', 'left')
            ->where('er.tenant_id', $this->tenantId())
            ->where('er.status', 'Pending')
            ->orderBy('er.created_at', 'DESC')
            ->get()
            ->getResultArray();

        if ($this->wantsJson()) {
            return crm_json_success('Approvals loaded', ['approvals' => $pending, 'extensions' => $extRequests]);
        }

        return view('task_management/approvals/index', [
            'title'       => 'Task Approvals & Extensions',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Approvals']],
            'approvals'   => $pending,
            'extensions'  => $extRequests,
        ]);
    }

    public function decideExtension(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $decision = (string) ($payload['decision'] ?? '');
        $db = Database::connect();
        $req = $db->table('tm_extension_requests')->where('id', $id)->where('tenant_id', $this->tenantId())->get()->getRowArray();
        if (! $req) {
            return crm_json_error('Extension request not found.', [], 404);
        }
        $status = $decision === 'approve' ? 'Approved' : 'Rejected';
        $db->table('tm_extension_requests')->where('id', $id)->update([
            'status'       => $status,
            'reviewed_by'  => $this->userId(),
            'review_notes' => $payload['notes'] ?? null,
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);
        if ($status === 'Approved') {
            $db->table('tm_tasks')->where('id', (int) $req['task_id'])->update([
                'due_date'   => $req['requested_due_date'],
                'updated_by' => $this->userId(),
            ]);
        }
        return crm_json_success("Extension request {$status}.");
    }

    public function templates(): string|ResponseInterface
    {
        $db = Database::connect();
        $templates = $db->table('tm_task_templates')->where('tenant_id', $this->tenantId())->where('is_active', 1)->get()->getResultArray();
        foreach ($templates as &$t) {
            $t['items'] = $db->table('tm_template_items')->where('template_id', (int) $t['id'])->orderBy('sort_order', 'ASC')->get()->getResultArray();
        }
        if ($this->wantsJson()) {
            return crm_json_success('Templates loaded', ['templates' => $templates]);
        }
        return view('task_management/templates/index', array_merge($this->sharedLookups(), [
            'title'       => 'Task & Project Templates',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Templates']],
            'templates'   => $templates,
        ]));
    }

    public function createTemplate(): ResponseInterface
    {
        $payload = $this->getPayload();
        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            return crm_json_error('Template name is required.', [], 422);
        }
        $model = new TaskTemplateModel();
        $model->insert([
            'tenant_id'   => $this->tenantId(),
            'name'        => $name,
            'category'    => $payload['category'] ?? 'General',
            'scope'       => $payload['scope'] ?? 'task_bundle',
            'description' => $payload['description'] ?? null,
            'is_active'   => 1,
            'created_by'  => $this->userId(),
        ]);
        $tplId = (int) $model->getInsertID();

        $db = Database::connect();
        $items = (array) ($payload['items'] ?? []);
        foreach ($items as $idx => $it) {
            if (empty($it['title'])) {
                continue;
            }
            $db->table('tm_template_items')->insert([
                'tenant_id'         => $this->tenantId(),
                'template_id'       => $tplId,
                'title'             => trim((string) $it['title']),
                'priority'          => $it['priority'] ?? 'Medium',
                'estimated_hours'   => (float) ($it['estimated_hours'] ?? 2.0),
                'start_offset_days' => (int) ($it['start_offset_days'] ?? 0),
                'due_offset_days'   => (int) ($it['due_offset_days'] ?? 2),
                'sort_order'        => $idx + 1,
            ]);
        }

        return crm_json_success('Template saved.', $model->find($tplId), 201);
    }

    public function applyTemplate(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $projectId = ! empty($payload['project_id']) ? (int) $payload['project_id'] : null;
        $baseDate = ! empty($payload['start_date']) ? $payload['start_date'] : date('Y-m-d');
        $assigneeId = ! empty($payload['assignee_id']) ? (int) $payload['assignee_id'] : $this->userId();

        $items = Database::connect()->table('tm_template_items')->where('template_id', $id)->where('tenant_id', $this->tenantId())->orderBy('sort_order', 'ASC')->get()->getResultArray();
        if ($items === []) {
            return crm_json_error('Template has no items.', [], 404);
        }

        $created = 0;
        foreach ($items as $it) {
            $res = $this->tasks->createTask($this->tenantId(), [
                'title'               => $it['title'],
                'description'         => $it['description'],
                'task_type'           => $projectId ? 'Project Task' : ($it['task_type'] ?? 'Internal Operations'),
                'project_id'          => $projectId,
                'primary_assignee_id' => $assigneeId,
                'priority'            => $it['priority'],
                'estimated_hours'     => (float) $it['estimated_hours'],
                'planned_start_date'  => date('Y-m-d', strtotime($baseDate . ' +' . (int) $it['start_offset_days'] . ' days')),
                'due_date'            => date('Y-m-d', strtotime($baseDate . ' +' . (int) $it['due_offset_days'] . ' days')),
                'checklist'           => json_decode((string) ($it['checklist_json'] ?? '[]'), true) ?: [],
            ], $this->userId());
            if ($res['ok']) {
                $created++;
            }
        }

        return crm_json_success("Created {$created} task(s) from template.", ['created' => $created], 201);
    }

    public function automation(): string|ResponseInterface
    {
        $db = Database::connect();
        $rules = $db->table('tm_automation_rules')->where('tenant_id', $this->tenantId())->orderBy('id', 'DESC')->get()->getResultArray();
        $logs  = $db->table('tm_automation_logs al')
            ->select('al.*, r.name as rule_name, t.task_code')
            ->join('tm_automation_rules r', 'r.id = al.rule_id', 'left')
            ->join('tm_tasks t', 't.id = al.task_id', 'left')
            ->where('al.tenant_id', $this->tenantId())
            ->orderBy('al.created_at', 'DESC')
            ->limit(40)
            ->get()
            ->getResultArray();

        if ($this->wantsJson()) {
            return crm_json_success('Automation rules loaded', ['rules' => $rules, 'logs' => $logs]);
        }

        return view('task_management/automation/index', [
            'title'       => 'Task Automation Engine',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Automation']],
            'rules'       => $rules,
            'logs'        => $logs,
        ]);
    }

    public function saveAutomationRule(): ResponseInterface
    {
        $payload = $this->getPayload();
        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            return crm_json_error('Rule name is required.', [], 422);
        }
        $model = new AutomationRuleModel();
        $model->insert([
            'tenant_id'       => $this->tenantId(),
            'name'            => $name,
            'trigger_event'   => $payload['trigger_event'] ?? 'task_created',
            'conditions_json' => json_encode($payload['conditions'] ?? []),
            'actions_json'    => json_encode($payload['actions'] ?? ['notify_manager' => true]),
            'is_active'       => 1,
            'created_by'      => $this->userId(),
        ]);
        return crm_json_success('Automation rule saved.', $model->find((int) $model->getInsertID()), 201);
    }

    public function toggleAutomationRule(int $id): ResponseInterface
    {
        $model = new AutomationRuleModel();
        $rule = $model->where('tenant_id', $this->tenantId())->find($id);
        if (! $rule) {
            return crm_json_error('Rule not found.', [], 404);
        }
        $newVal = (int) $rule['is_active'] === 1 ? 0 : 1;
        $model->update($id, ['is_active' => $newVal]);
        return crm_json_success('Rule toggled.', ['is_active' => $newVal]);
    }

    public function reports(): string|ResponseInterface
    {
        $reportKey = (string) ($this->request->getGet('report') ?: 'task_summary');
        $filters = [
            'department_id' => $this->request->getGet('department_id'),
            'project_id'    => $this->request->getGet('project_id'),
            'assignee_id'   => $this->request->getGet('assignee_id'),
            'date_from'     => $this->request->getGet('date_from') ?: date('Y-m-01'),
            'date_to'       => $this->request->getGet('date_to') ?: date('Y-m-t'),
        ];

        $data = $this->reporting->generateReport($this->tenantId(), $reportKey, $filters);

        if ($this->wantsJson()) {
            return crm_json_success('Report generated', array_merge($data, ['report' => $reportKey]));
        }

        return view('task_management/reports/index', array_merge($this->sharedLookups(), [
            'title'       => 'Task Management Reports',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Reports']],
            'reportList'  => ReportingService::REPORTS,
            'reportKey'   => $reportKey,
            'reportData'  => $data,
            'filters'     => $filters,
        ]));
    }

    public function exportReport(): ResponseInterface
    {
        $reportKey = (string) ($this->request->getGet('report') ?: 'task_summary');
        $format    = strtolower((string) ($this->request->getGet('format') ?: 'csv'));
        $filters   = [
            'department_id' => $this->request->getGet('department_id'),
            'project_id'    => $this->request->getGet('project_id'),
            'assignee_id'   => $this->request->getGet('assignee_id'),
            'date_from'     => $this->request->getGet('date_from') ?: date('Y-m-01'),
            'date_to'       => $this->request->getGet('date_to') ?: date('Y-m-t'),
        ];

        $title = ReportingService::REPORTS[$reportKey] ?? 'Task Report';
        $data = $this->reporting->generateReport($this->tenantId(), $reportKey, $filters);
        $file = $this->reporting->exportReport($title, $data['columns'], $data['rows'], $format);

        return $this->response
            ->setHeader('Content-Type', $file['mime'])
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file['filename'] . '"')
            ->setBody($file['content']);
    }

    public function settings(): string
    {
        $db = Database::connect();
        $tenantId = $this->tenantId();
        $settingsRows = $db->table('tm_settings')->where('tenant_id', $tenantId)->get()->getResultArray();
        $settingsMap = array_column($settingsRows, 'setting_value', 'setting_key');
        $holidays = $db->table('tm_holidays')->where('tenant_id', $tenantId)->orderBy('holiday_date', 'ASC')->get()->getResultArray();

        return view('task_management/settings/index', array_merge($this->sharedLookups(), [
            'title'       => 'Task Management Settings',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Settings']],
            'settingsMap' => $settingsMap,
            'holidays'    => $holidays,
        ]));
    }

    public function saveSettings(): ResponseInterface
    {
        $payload = $this->getPayload();
        $db = Database::connect();
        $tenantId = $this->tenantId();
        $now = date('Y-m-d H:i:s');

        if (! empty($payload['type']) && $payload['type'] === 'department') {
            (new DepartmentModel())->insert([
                'tenant_id'  => $tenantId,
                'company_id' => (int) ($payload['company_id'] ?: 1),
                'branch_id'  => ! empty($payload['branch_id']) ? (int) $payload['branch_id'] : null,
                'code'       => strtoupper(trim((string) $payload['code'])),
                'name'       => trim((string) $payload['name']),
                'manager_id' => ! empty($payload['manager_id']) ? (int) $payload['manager_id'] : null,
                'status'     => 'Active',
            ]);
            return crm_json_success('Department created.', [], 201);
        }

        if (! empty($payload['type']) && $payload['type'] === 'holiday') {
            (new HolidayModel())->insert([
                'tenant_id'    => $tenantId,
                'holiday_date' => $payload['holiday_date'],
                'name'         => trim((string) $payload['name']),
                'is_optional'  => ! empty($payload['is_optional']) ? 1 : 0,
            ]);
            return crm_json_success('Holiday added.', [], 201);
        }

        if (! empty($payload['type']) && $payload['type'] === 'branch') {
            (new BranchModel())->insert([
                'tenant_id'  => $tenantId,
                'company_id' => (int) ($payload['company_id'] ?: 1),
                'code'       => strtoupper(trim((string) $payload['code'])),
                'name'       => trim((string) $payload['name']),
                'city'       => trim((string) ($payload['city'] ?? '')),
                'status'     => 'Active',
            ]);
            return crm_json_success('Branch created.', [], 201);
        }

        foreach ((array) ($payload['settings'] ?? []) as $key => $val) {
            $exists = $db->table('tm_settings')->where('tenant_id', $tenantId)->where('setting_key', (string) $key)->get()->getRowArray();
            if ($exists) {
                $db->table('tm_settings')->where('id', (int) $exists['id'])->update(['setting_value' => (string) $val, 'updated_by' => $this->userId(), 'updated_at' => $now]);
            } else {
                $db->table('tm_settings')->insert(['tenant_id' => $tenantId, 'setting_key' => (string) $key, 'setting_value' => (string) $val, 'updated_by' => $this->userId(), 'updated_at' => $now]);
            }
        }

        return crm_json_success('Settings updated.');
    }

    public function archive(): string
    {
        $tenantId = $this->tenantId();
        $archivedTasks = $this->tasks->queryTasks($tenantId, $this->userId(), $this->canViewAll(), ['include_archived' => 1], 100, 0)['rows'];
        $archivedProjects = Database::connect()->table('tm_projects')->where('tenant_id', $tenantId)->where('status', 'Archived')->where('deleted_at', null)->get()->getResultArray();

        return view('task_management/archive/index', [
            'title'            => 'Task & Project Archive',
            'breadcrumbs'      => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Archive']],
            'archivedTasks'    => $archivedTasks,
            'archivedProjects' => $archivedProjects,
        ]);
    }
}
