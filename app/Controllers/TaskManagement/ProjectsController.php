<?php

declare(strict_types=1);

namespace App\Controllers\TaskManagement;

use App\Services\TaskManagement\MilestoneService;
use App\Services\TaskManagement\ProjectService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class ProjectsController extends BaseTmController
{
    public function __construct(
        private readonly ProjectService $projects = new ProjectService(),
        private readonly MilestoneService $milestones = new MilestoneService()
    ) {
    }

    public function index(): string|ResponseInterface
    {
        $filters = [
            'status'           => $this->request->getGet('status'),
            'project_type'     => $this->request->getGet('project_type'),
            'department_id'    => $this->request->getGet('department_id'),
            'search'           => $this->request->getGet('search'),
            'include_archived' => $this->request->getGet('archived'),
        ];

        $list = $this->projects->listProjects($this->tenantId(), $filters, $this->userId(), $this->canViewAll());

        if ($this->wantsJson()) {
            return crm_json_success('Projects loaded', ['projects' => $list]);
        }

        return view('task_management/projects/index', array_merge($this->sharedLookups(), [
            'title'       => 'Projects',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Projects']],
            'projectList' => $list,
            'filters'     => $filters,
        ]));
    }

    public function create(): ResponseInterface
    {
        $payload = $this->getPayload();
        if (empty(trim((string) ($payload['name'] ?? '')))) {
            return crm_json_error('Project name is required.', ['name' => 'Project name is required.'], 422);
        }

        $res = $this->projects->create($this->tenantId(), $payload, $this->userId());
        if (! $res['ok']) {
            return crm_json_error($res['message'] ?? 'Could not create project.', [], 422);
        }

        return crm_json_success('Project created successfully.', $res['project'], 201);
    }

    public function show(int $id): string|ResponseInterface|RedirectResponse
    {
        $detail = $this->projects->getProjectDetail($this->tenantId(), $id);
        if ($detail === null) {
            if ($this->wantsJson()) {
                return crm_json_error('Project not found.', [], 404);
            }
            return redirect()->to('/projects')->with('error', 'Project not found.');
        }

        if ($this->wantsJson()) {
            return crm_json_success('Project loaded', $detail);
        }

        return view('task_management/projects/show', array_merge($this->sharedLookups(), [
            'title'       => $detail['project']['project_code'] . ' — ' . $detail['project']['name'],
            'breadcrumbs' => [
                ['label' => 'Task Management', 'url' => '/tm/dashboard'],
                ['label' => 'Projects', 'url' => '/projects'],
                ['label' => $detail['project']['project_code']],
            ],
            'detail'      => $detail,
        ]));
    }

    public function update(int $id): ResponseInterface
    {
        $res = $this->projects->update($this->tenantId(), $id, $this->getPayload(), $this->userId());
        return $res['ok']
            ? crm_json_success('Project updated.', $res['project'])
            : crm_json_error($res['message'] ?? 'Update failed.', [], 422);
    }

    public function duplicate(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->projects->duplicateProject($this->tenantId(), $id, $this->userId(), $payload['name'] ?? null);
        return $res['ok']
            ? crm_json_success('Project duplicated.', $res['project'], 201)
            : crm_json_error($res['message'] ?? 'Duplication failed.', [], 422);
    }

    public function archive(int $id): ResponseInterface
    {
        $res = $this->projects->archiveOrRestore($this->tenantId(), $id, true, $this->userId());
        return $res['ok'] ? crm_json_success('Project archived.', $res) : crm_json_error($res['message'], [], 404);
    }

    public function restore(int $id): ResponseInterface
    {
        $res = $this->projects->archiveOrRestore($this->tenantId(), $id, false, $this->userId());
        return $res['ok'] ? crm_json_success('Project restored.', $res) : crm_json_error($res['message'], [], 404);
    }

    public function milestones(int $projectId): ResponseInterface
    {
        return crm_json_success('Milestones loaded', [
            'milestones' => $this->milestones->listByProject($this->tenantId(), $projectId),
        ]);
    }

    public function createMilestone(int $projectId): ResponseInterface
    {
        $payload = $this->getPayload();
        if (empty(trim((string) ($payload['name'] ?? '')))) {
            return crm_json_error('Milestone name is required.', ['name' => 'Required'], 422);
        }
        $res = $this->milestones->create($this->tenantId(), $projectId, $payload, $this->userId());
        return $res['ok']
            ? crm_json_success('Milestone created.', $res['milestone'], 201)
            : crm_json_error($res['message'] ?? 'Failed to create milestone.', [], 422);
    }

    public function updateMilestone(int $milestoneId): ResponseInterface
    {
        $res = $this->milestones->update($this->tenantId(), $milestoneId, $this->getPayload(), $this->userId());
        return $res['ok']
            ? crm_json_success('Milestone updated.', $res['milestone'])
            : crm_json_error($res['message'] ?? 'Failed to update milestone.', [], 422);
    }

    public function allMilestones(): string|ResponseInterface
    {
        $db = Database::connect();
        $list = $db->table('tm_milestones m')
            ->select('m.*, p.project_code, p.name as project_name, u.full_name as owner_name')
            ->join('tm_projects p', 'p.id = m.project_id', 'inner')
            ->join('users u', 'u.id = m.owner_id', 'left')
            ->where('m.tenant_id', $this->tenantId())
            ->where('m.deleted_at', null)
            ->orderBy('m.due_date', 'ASC')
            ->get()
            ->getResultArray();

        if ($this->wantsJson()) {
            return crm_json_success('Milestones loaded', ['milestones' => $list]);
        }

        return view('task_management/projects/milestones', array_merge($this->sharedLookups(), [
            'title'       => 'Milestones',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Milestones']],
            'milestoneList' => $list,
        ]));
    }
}
