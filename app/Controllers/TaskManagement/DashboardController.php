<?php

declare(strict_types=1);

namespace App\Controllers\TaskManagement;

use App\Services\TaskManagement\ReportingService;
use App\Services\TaskManagement\TaskService;
use App\Services\TaskManagement\TimeTrackingService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class DashboardController extends BaseTmController
{
    public function __construct(
        private readonly ReportingService $reporting = new ReportingService(),
        private readonly TaskService $taskService = new TaskService(),
        private readonly TimeTrackingService $timeService = new TimeTrackingService()
    ) {
    }

    public function index(): string|ResponseInterface
    {
        $filters = [
            'department_id' => $this->request->getGet('department_id'),
            'project_id'    => $this->request->getGet('project_id'),
            'assignee_id'   => $this->request->getGet('assignee_id'),
            'date_from'     => $this->request->getGet('date_from'),
            'date_to'       => $this->request->getGet('date_to'),
        ];

        $data = $this->reporting->getDashboardData(
            $this->tenantId(),
            $filters,
            $this->userId(),
            $this->canViewAll()
        );

        if ($this->wantsJson()) {
            return crm_json_success('TM dashboard loaded', $data);
        }

        return view('task_management/dashboard', array_merge($this->sharedLookups(), [
            'title'       => 'Task Management Overview',
            'breadcrumbs' => [['label' => 'Task Management'], ['label' => 'Overview']],
            'dash'        => $data,
            'filters'     => $filters,
        ]));
    }

    public function workspace(): string|ResponseInterface
    {
        $tab = (string) ($this->request->getGet('tab') ?: 'today');
        $res = $this->taskService->queryTasks(
            $this->tenantId(),
            $this->userId(),
            false,
            ['workspace_tab' => $tab],
            100,
            0
        );

        $activeTimer = $this->timeService->getActiveTimer($this->tenantId(), $this->userId());

        if ($this->wantsJson()) {
            return crm_json_success('Workspace tasks loaded', [
                'tab'          => $tab,
                'tasks'        => $res['rows'],
                'active_timer' => $activeTimer,
            ]);
        }

        $counts = [];
        foreach (['today', 'upcoming', 'overdue', 'pending_review', 'personal', 'assigned_by_me', 'following'] as $k) {
            $counts[$k] = $this->taskService->queryTasks($this->tenantId(), $this->userId(), false, ['workspace_tab' => $k], 1, 0)['total'];
        }

        return view('task_management/workspace/index', array_merge($this->sharedLookups(), [
            'title'       => 'My Workspace',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'My Workspace']],
            'tab'         => $tab,
            'tasks'       => $res['rows'],
            'counts'      => $counts,
            'activeTimer' => $activeTimer,
        ]));
    }

    public function globalSearch(): ResponseInterface
    {
        $q = trim((string) ($this->request->getGet('q') ?? ''));
        if ($q === '') {
            return crm_json_success('Search empty', ['tasks' => [], 'projects' => [], 'milestones' => []]);
        }

        $tenantId = $this->tenantId();
        $db = Database::connect();

        $tasks = $this->taskService->queryTasks($tenantId, $this->userId(), $this->canViewAll(), ['search' => $q], 10, 0)['rows'];

        $projects = $db->table('tm_projects')
            ->select('id, project_code, name, status')
            ->where('tenant_id', $tenantId)
            ->where('deleted_at', null)
            ->groupStart()->like('project_code', $q)->orLike('name', $q)->groupEnd()
            ->limit(6)
            ->get()
            ->getResultArray();

        $milestones = $db->table('tm_milestones')
            ->select('id, project_id, milestone_code, name, status')
            ->where('tenant_id', $tenantId)
            ->where('deleted_at', null)
            ->groupStart()->like('milestone_code', $q)->orLike('name', $q)->groupEnd()
            ->limit(6)
            ->get()
            ->getResultArray();

        return crm_json_success('Search results', [
            'tasks'      => $tasks,
            'projects'   => $projects,
            'milestones' => $milestones,
        ]);
    }
}
