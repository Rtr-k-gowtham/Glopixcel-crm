<?php

declare(strict_types=1);

namespace App\Controllers\Hrm;

use App\Services\Hrm\OnboardingService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class OnboardingController extends BaseHrController
{
    public function __construct(
        private readonly OnboardingService $onboarding = new OnboardingService()
    ) {
    }

    public function index(): string|ResponseInterface
    {
        $dash = $this->onboarding->getDashboard($this->tenantId());
        if ($this->wantsJson()) return crm_json_success('Onboarding dashboard', $dash);
        return view('hrm/onboarding/index', array_merge($this->sharedLookups(), [
            'title'       => 'Onboarding Dashboard',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Onboarding']],
            'dash'        => $dash,
        ]));
    }

    public function start(): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->onboarding->startOnboarding($this->tenantId(), (int) ($payload['employee_id'] ?? 0), (int) ($payload['template_id'] ?? 0), $this->userId());
        return $res['ok'] ? crm_json_success('Onboarding started.', $res, 201) : crm_json_error($res['message'], [], 422);
    }

    public function templates(): string
    {
        $db = Database::connect();
        $templates = $db->table('hr_onboarding_templates')->where('tenant_id', $this->tenantId())->get()->getResultArray();
        foreach ($templates as &$t) {
            $t['tasks'] = $db->table('hr_onboarding_template_tasks')->where('template_id', (int) $t['id'])->orderBy('sort_order', 'ASC')->get()->getResultArray();
        }
        return view('hrm/onboarding/templates', array_merge($this->sharedLookups(), [
            'title'       => 'Onboarding Templates',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Onboarding Templates']],
            'templates'   => $templates,
        ]));
    }

    public function createTemplate(): ResponseInterface
    {
        $payload = $this->getPayload();
        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') return crm_json_error('Template name required.', [], 422);

        $db = Database::connect();
        $now = date('Y-m-d H:i:s');
        $db->table('hr_onboarding_templates')->insert([
            'tenant_id'   => $this->tenantId(),
            'name'        => $name,
            'description' => $payload['description'] ?? null,
            'status'      => 'Active',
            'created_by'  => $this->userId(),
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);
        $tplId = (int) $db->insertID();

        foreach ((array) ($payload['tasks'] ?? []) as $i => $t) {
            if (empty($t['title'])) continue;
            $db->table('hr_onboarding_template_tasks')->insert([
                'tenant_id'       => $this->tenantId(),
                'template_id'     => $tplId,
                'title'           => trim((string) $t['title']),
                'assigned_role'   => $t['assigned_role'] ?? 'HR',
                'due_offset_days' => (int) ($t['due_offset_days'] ?? ($i + 1)),
                'is_mandatory'    => 1,
                'sort_order'      => $i + 1,
            ]);
        }
        return crm_json_success('Onboarding template created.', ['id' => $tplId], 201);
    }

    public function tasks(): string
    {
        $tasks = Database::connect()->table('hr_onboarding_tasks ot')
            ->select('ot.*, e.employee_code, e.full_name')
            ->join('hr_employees e', 'e.id = ot.employee_id', 'inner')
            ->where('ot.tenant_id', $this->tenantId())
            ->orderBy('ot.due_date', 'ASC')
            ->get()
            ->getResultArray();

        return view('hrm/onboarding/tasks', array_merge($this->sharedLookups(), [
            'title'       => 'Onboarding Tasks',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Onboarding Tasks']],
            'tasks'       => $tasks,
        ]));
    }

    public function completeTask(int $taskId): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->onboarding->completeTask($this->tenantId(), $taskId, $this->userId(), $payload['notes'] ?? null);
        return $res['ok'] ? crm_json_success('Task completed.', $res) : crm_json_error($res['message'], [], 404);
    }

    public function probation(): string
    {
        $reviews = Database::connect()->table('hr_probation_reviews pr')
            ->select('pr.*, e.employee_code, e.full_name, e.date_of_joining, d.name as department_name')
            ->join('hr_employees e', 'e.id = pr.employee_id', 'inner')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->where('pr.tenant_id', $this->tenantId())
            ->orderBy('pr.probation_end_date', 'ASC')
            ->get()
            ->getResultArray();

        return view('hrm/onboarding/probation', [
            'title'       => 'Probation Management',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Probation']],
            'reviews'     => $reviews,
        ]);
    }

    public function decideProbation(int $reviewId): ResponseInterface
    {
        $res = $this->onboarding->decideProbation($this->tenantId(), $reviewId, $this->getPayload(), $this->userId());
        return $res['ok'] ? crm_json_success('Probation decision saved.') : crm_json_error($res['message'], [], 404);
    }
}
