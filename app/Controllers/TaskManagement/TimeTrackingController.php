<?php

declare(strict_types=1);

namespace App\Controllers\TaskManagement;

use App\Services\TaskManagement\TimeTrackingService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class TimeTrackingController extends BaseTmController
{
    public function __construct(
        private readonly TimeTrackingService $timeTracking = new TimeTrackingService()
    ) {
    }

    public function index(): string|ResponseInterface
    {
        $scope = (string) ($this->request->getGet('scope') ?: 'mine');
        $db = Database::connect();
        $tenantId = $this->tenantId();
        $userId = $this->userId();

        $entriesQ = $db->table('tm_time_entries te')
            ->select('te.*, t.task_code, t.title as task_title, p.name as project_name, u.full_name as user_name')
            ->join('tm_tasks t', 't.id = te.task_id', 'inner')
            ->join('tm_projects p', 'p.id = te.project_id', 'left')
            ->join('users u', 'u.id = te.user_id', 'left')
            ->where('te.tenant_id', $tenantId);

        $sheetsQ = $db->table('tm_timesheets')
            ->select('tm_timesheets.*, users.full_name as user_name')
            ->join('users', 'users.id = tm_timesheets.user_id', 'left')
            ->where('tm_timesheets.tenant_id', $tenantId);

        $canTeam = $this->canViewAll() || (crm_current_user()?->can('tm.timesheets_approve') ?? false);
        if ($scope !== 'team' || ! $canTeam) {
            $entriesQ->where('te.user_id', $userId);
            $sheetsQ->where('tm_timesheets.user_id', $userId);
            $scope = 'mine';
        }

        $entries = $entriesQ->orderBy('te.work_date', 'DESC')->orderBy('te.id', 'DESC')->limit(100)->get()->getResultArray();
        $sheets  = $sheetsQ->orderBy('tm_timesheets.period_start', 'DESC')->limit(30)->get()->getResultArray();
        $activeTimer = $this->timeTracking->getActiveTimer($tenantId, $userId);

        if ($this->wantsJson()) {
            return crm_json_success('Timesheets loaded', [
                'entries'      => $entries,
                'timesheets'   => $sheets,
                'active_timer' => $activeTimer,
            ]);
        }

        $myTasks = $db->table('tm_tasks')
            ->select('id, task_code, title')
            ->where('tenant_id', $tenantId)
            ->where('deleted_at', null)
            ->orderBy('id', 'DESC')
            ->limit(100)
            ->get()
            ->getResultArray();

        return view('task_management/timesheets/index', array_merge($this->sharedLookups(), [
            'title'       => $scope === 'team' ? 'Team Timesheets' : 'My Timesheet',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => $scope === 'team' ? 'Team Timesheets' : 'My Timesheet']],
            'scope'       => $scope,
            'entries'     => $entries,
            'timesheets'  => $sheets,
            'activeTimer' => $activeTimer,
            'myTasks'     => $myTasks,
            'canApproveTs'=> $canTeam,
        ]));
    }

    public function addManual(): ResponseInterface
    {
        $payload = $this->getPayload();
        $taskId = (int) ($payload['task_id'] ?? 0);
        if ($taskId <= 0) {
            return crm_json_error('Select a task first.', [], 422);
        }
        $res = $this->timeTracking->addManualEntry($this->tenantId(), $taskId, $this->userId(), $payload);
        return $res['ok'] ? crm_json_success('Time logged.', $res['entry'], 201) : crm_json_error($res['message'], [], 422);
    }

    public function submit(int $id): ResponseInterface
    {
        $res = $this->timeTracking->submitTimesheet($this->tenantId(), $id, $this->userId());
        return $res['ok'] ? crm_json_success('Timesheet submitted.', $res['timesheet']) : crm_json_error($res['message'], [], 422);
    }

    public function decide(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->timeTracking->decideTimesheet(
            $this->tenantId(),
            $id,
            $this->userId(),
            (string) ($payload['decision'] ?? ''),
            $payload['comments'] ?? null
        );
        return $res['ok'] ? crm_json_success('Timesheet updated.', $res['timesheet']) : crm_json_error($res['message'], [], 422);
    }
}
