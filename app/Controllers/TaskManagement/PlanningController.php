<?php

declare(strict_types=1);

namespace App\Controllers\TaskManagement;

use App\Services\TaskManagement\TaskService;
use App\Services\TaskManagement\WorkloadService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class PlanningController extends BaseTmController
{
    public function __construct(
        private readonly TaskService $tasks = new TaskService(),
        private readonly WorkloadService $workload = new WorkloadService()
    ) {
    }

    public function calendar(): string|ResponseInterface
    {
        $events = [];
        $list = $this->tasks->queryTasks($this->tenantId(), $this->userId(), $this->canViewAll(), [], 250, 0)['rows'];
        foreach ($list as $t) {
            if (empty($t['planned_start_date']) && empty($t['due_date'])) {
                continue;
            }
            $start = $t['planned_start_date'] ?: $t['due_date'];
            $end   = $t['due_date'] ?: $start;
            $events[] = [
                'id'              => (int) $t['id'],
                'title'           => $t['task_code'] . ' · ' . $t['title'],
                'start'           => $start . (! empty($t['planned_start_time']) ? 'T' . $t['planned_start_time'] : ''),
                'end'             => $end . (! empty($t['due_time']) ? 'T' . $t['due_time'] : ''),
                'url'             => '/tasks/' . (int) $t['id'],
                'backgroundColor' => $t['is_overdue'] ? '#DC2626' : ($t['status'] === 'Completed' ? '#16A34A' : '#9224CC'),
                'borderColor'     => 'transparent',
                'extendedProps'   => [
                    'task_code' => $t['task_code'],
                    'status'    => $t['status'],
                    'priority'  => $t['priority'],
                    'assignee'  => $t['assignee_name'] ?? 'Unassigned',
                ],
            ];
        }

        // Include milestones on calendar
        $milestones = Database::connect()->table('tm_milestones m')
            ->select('m.*, p.project_code')
            ->join('tm_projects p', 'p.id = m.project_id', 'inner')
            ->where('m.tenant_id', $this->tenantId())
            ->where('m.deleted_at', null)
            ->where('m.due_date !=', null)
            ->get()
            ->getResultArray();

        foreach ($milestones as $m) {
            $events[] = [
                'id'              => 'mls-' . (int) $m['id'],
                'title'           => '◆ ' . $m['milestone_code'] . ': ' . $m['name'],
                'start'           => $m['due_date'],
                'allDay'          => true,
                'url'             => '/projects/' . (int) $m['project_id'],
                'backgroundColor' => '#2563EB',
                'borderColor'     => 'transparent',
            ];
        }

        if ($this->wantsJson()) {
            return crm_json_success('Calendar events loaded', ['events' => $events]);
        }

        $projectId  = $this->request->getGet('project_id') ? (int) $this->request->getGet('project_id') : null;
        $ganttTasks = $projectId
            ? $this->tasks->queryTasks($this->tenantId(), $this->userId(), $this->canViewAll(), ['project_id' => $projectId], 200, 0)['rows']
            : $list;
        $activeTab  = ($this->request->getGet('tab') === 'gantt') ? 'gantt' : 'calendar';

        return view('task_management/planning/calendar', array_merge($this->sharedLookups(), [
            'title'       => 'Calendar & Gantt Chart',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Calendar & Gantt']],
            'eventsJson'  => json_encode($events),
            'ganttTasks'  => $ganttTasks,
            'projectId'   => $projectId,
            'activeTab'   => $activeTab,
        ]));
    }

    public function gantt(): string|ResponseInterface
    {
        $projectId = $this->request->getGet('project_id') ? (int) $this->request->getGet('project_id') : null;
        $filters = $projectId ? ['project_id' => $projectId] : [];
        $tasks = $this->tasks->queryTasks($this->tenantId(), $this->userId(), $this->canViewAll(), $filters, 200, 0)['rows'];
        $deps = Database::connect()->table('tm_task_dependencies')->where('tenant_id', $this->tenantId())->get()->getResultArray();

        if ($this->wantsJson()) {
            return crm_json_success('Gantt data loaded', ['tasks' => $tasks, 'dependencies' => $deps]);
        }

        $events = [];
        foreach ($tasks as $t) {
            if (empty($t['planned_start_date']) && empty($t['due_date'])) continue;
            $start = $t['planned_start_date'] ?: $t['due_date'];
            $end   = $t['due_date'] ?: $start;
            $events[] = [
                'id'              => (int) $t['id'],
                'title'           => $t['task_code'] . ' · ' . $t['title'],
                'start'           => $start,
                'end'             => $end,
                'url'             => '/tasks/' . (int) $t['id'],
                'backgroundColor' => $t['is_overdue'] ? '#DC2626' : ($t['status'] === 'Completed' ? '#16A34A' : '#9224CC'),
                'borderColor'     => 'transparent',
            ];
        }

        return view('task_management/planning/calendar', array_merge($this->sharedLookups(), [
            'title'        => 'Calendar & Gantt Chart',
            'breadcrumbs'  => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Calendar & Gantt']],
            'eventsJson'   => json_encode($events),
            'ganttTasks'   => $tasks,
            'dependencies' => $deps,
            'projectId'    => $projectId,
            'activeTab'    => 'gantt',
        ]));
    }

    public function scheduler(): string|ResponseInterface
    {
        $startDate = (string) ($this->request->getGet('start_date') ?: date('Y-m-d', strtotime('monday this week')));
        $endDate   = (string) ($this->request->getGet('end_date') ?: date('Y-m-d', strtotime($startDate . ' +6 days')));
        $deptId    = $this->request->getGet('department_id') ? (int) $this->request->getGet('department_id') : null;

        $workload  = $this->workload->getTeamWorkload($this->tenantId(), $startDate, $endDate, $deptId);
        $tasks     = $this->tasks->queryTasks($this->tenantId(), $this->userId(), $this->canViewAll(), ['department_id' => $deptId], 200, 0)['rows'];
        $holidays  = Database::connect()->table('tm_holidays')->where('tenant_id', $this->tenantId())->where('holiday_date >=', $startDate)->where('holiday_date <=', $endDate)->get()->getResultArray();
        $leaves    = Database::connect()->table('tm_employee_leaves')->where('tenant_id', $this->tenantId())->where('status', 'Approved')->where('start_date <=', $endDate)->where('end_date >=', $startDate)->get()->getResultArray();

        if ($this->wantsJson()) {
            return crm_json_success('Scheduler data', ['workload' => $workload, 'tasks' => $tasks, 'holidays' => $holidays, 'leaves' => $leaves]);
        }

        return view('task_management/planning/scheduler', array_merge($this->sharedLookups(), [
            'title'       => 'Employee Scheduler',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Employee Scheduler']],
            'startDate'   => $startDate,
            'endDate'     => $endDate,
            'deptId'      => $deptId,
            'workload'    => $workload,
            'tasks'       => $tasks,
            'holidays'    => $holidays,
            'leaves'      => $leaves,
        ]));
    }

    public function workload(): string|ResponseInterface
    {
        $startDate = (string) ($this->request->getGet('start_date') ?: date('Y-m-d', strtotime('monday this week')));
        $endDate   = (string) ($this->request->getGet('end_date') ?: date('Y-m-d', strtotime('sunday this week')));
        $deptId    = $this->request->getGet('department_id') ? (int) $this->request->getGet('department_id') : null;

        $rows = $this->workload->getTeamWorkload($this->tenantId(), $startDate, $endDate, $deptId);
        if ($this->wantsJson()) {
            return crm_json_success('Workload loaded', ['workload' => $rows, 'start_date' => $startDate, 'end_date' => $endDate]);
        }

        $activeTasks = $this->tasks->queryTasks($this->tenantId(), $this->userId(), $this->canViewAll(), [], 150, 0)['rows'];

        return view('task_management/planning/workload', array_merge($this->sharedLookups(), [
            'title'       => 'Team Workload',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Team Workload']],
            'workload'    => $rows,
            'startDate'   => $startDate,
            'endDate'     => $endDate,
            'deptId'      => $deptId,
            'activeTasks' => $activeTasks,
        ]));
    }

    public function redistribute(): ResponseInterface
    {
        $payload = $this->getPayload();
        $taskIds = (array) ($payload['task_ids'] ?? []);
        $toUser  = (int) ($payload['to_user_id'] ?? 0);
        $reason  = trim((string) ($payload['reason'] ?? 'Workload balancing'));

        if ($taskIds === [] || $toUser <= 0) {
            return crm_json_error('Select tasks and target employee.', [], 422);
        }

        $res = $this->workload->redistributeTasks($this->tenantId(), $taskIds, $toUser, $reason, $this->userId());
        return crm_json_success("Redistributed {$res['moved']} task(s).", $res);
    }
}
