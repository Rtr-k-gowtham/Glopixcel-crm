<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use App\Models\TaskManagement\TimeEntryModel;
use App\Models\TaskManagement\TimesheetModel;
use Config\Database;

class TimeTrackingService
{
    public function __construct(
        private readonly TimeEntryModel $entries = new TimeEntryModel(),
        private readonly TimesheetModel $timesheets = new TimesheetModel(),
        private readonly AuditService $audit = new AuditService()
    ) {
    }

    public function getActiveTimer(int $tenantId, int $userId): ?array
    {
        $db = Database::connect();
        return $db->table('tm_time_entries te')
            ->select('te.*, t.task_code, t.title as task_title')
            ->join('tm_tasks t', 't.id = te.task_id', 'inner')
            ->where('te.tenant_id', $tenantId)
            ->where('te.user_id', $userId)
            ->where('te.is_running', 1)
            ->get()
            ->getRowArray() ?: null;
    }

    public function startTimer(int $tenantId, int $taskId, int $userId): array
    {
        $db = Database::connect();
        $task = $db->table('tm_tasks')->where('id', $taskId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        // Prevent overlapping running timer sessions for the same employee
        $active = $this->getActiveTimer($tenantId, $userId);
        if ($active && (int) $active['task_id'] !== $taskId) {
            return [
                'ok'      => false,
                'message' => 'You already have an active timer running on ' . $active['task_code'] . '. Stop it before starting another.',
            ];
        }
        if ($active && (int) $active['task_id'] === $taskId) {
            return ['ok' => true, 'entry' => $active, 'message' => 'Timer already running.'];
        }

        $now = date('Y-m-d H:i:s');
        $today = date('Y-m-d');
        $timesheetId = $this->getOrCreateWeeklyTimesheetId($tenantId, $userId, $today);

        $this->entries->insert([
            'tenant_id'           => $tenantId,
            'task_id'             => $taskId,
            'project_id'          => $task['project_id'],
            'user_id'             => $userId,
            'timesheet_id'        => $timesheetId,
            'source'              => 'timer',
            'work_date'           => $today,
            'started_at'          => $now,
            'accumulated_seconds' => 0,
            'duration_minutes'    => 0,
            'is_running'          => 1,
            'is_billable'         => (int) ($task['is_billable'] ?? 1),
        ]);
        $id = (int) $this->entries->getInsertID();

        $this->audit->logTaskActivity($tenantId, $taskId, ! empty($task['project_id']) ? (int) $task['project_id'] : null, null, $userId, 'timer_started', "Started timer on {$task['task_code']}");

        return ['ok' => true, 'id' => $id, 'entry' => $this->entries->find($id)];
    }

    public function pauseTimer(int $tenantId, int $taskId, int $userId): array
    {
        $entry = $this->entries
            ->where('tenant_id', $tenantId)
            ->where('task_id', $taskId)
            ->where('user_id', $userId)
            ->where('is_running', 1)
            ->where('paused_at', null)
            ->first();

        if (! $entry) {
            return ['ok' => false, 'message' => 'No active running timer found to pause.'];
        }

        $now = date('Y-m-d H:i:s');
        $elapsed = max(0, time() - strtotime((string) $entry['started_at']));
        $totalSec = ((int) $entry['accumulated_seconds']) + $elapsed;

        $this->entries->update((int) $entry['id'], [
            'paused_at'           => $now,
            'accumulated_seconds' => $totalSec,
        ]);

        return ['ok' => true, 'entry' => $this->entries->find((int) $entry['id'])];
    }

    public function resumeTimer(int $tenantId, int $taskId, int $userId): array
    {
        $entry = $this->entries
            ->where('tenant_id', $tenantId)
            ->where('task_id', $taskId)
            ->where('user_id', $userId)
            ->where('is_running', 1)
            ->where('paused_at !=', null)
            ->first();

        if (! $entry) {
            return ['ok' => false, 'message' => 'No paused timer found to resume.'];
        }

        $this->entries->update((int) $entry['id'], [
            'started_at' => date('Y-m-d H:i:s'),
            'paused_at'  => null,
        ]);

        return ['ok' => true, 'entry' => $this->entries->find((int) $entry['id'])];
    }

    public function stopTimer(int $tenantId, int $taskId, int $userId, ?string $notes = null): array
    {
        $entry = $this->entries
            ->where('tenant_id', $tenantId)
            ->where('task_id', $taskId)
            ->where('user_id', $userId)
            ->where('is_running', 1)
            ->first();

        if (! $entry) {
            return ['ok' => false, 'message' => 'No active timer found on this task.'];
        }

        $now = date('Y-m-d H:i:s');
        $totalSec = (int) $entry['accumulated_seconds'];
        if (empty($entry['paused_at']) && ! empty($entry['started_at'])) {
            $totalSec += max(0, time() - strtotime((string) $entry['started_at']));
        }
        $minutes = max(1, (int) round($totalSec / 60));

        $this->entries->update((int) $entry['id'], [
            'ended_at'            => $now,
            'paused_at'           => null,
            'accumulated_seconds' => $totalSec,
            'duration_minutes'    => $minutes,
            'is_running'          => 0,
            'notes'               => $notes ?? $entry['notes'],
        ]);

        $this->recalculateTaskAndTimesheet($tenantId, $taskId, ! empty($entry['timesheet_id']) ? (int) $entry['timesheet_id'] : null);

        return ['ok' => true, 'minutes' => $minutes, 'entry' => $this->entries->find((int) $entry['id'])];
    }

    public function addManualEntry(int $tenantId, int $taskId, int $userId, array $data): array
    {
        $db = Database::connect();
        $task = $db->table('tm_tasks')->where('id', $taskId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        $minutes = (int) ($data['duration_minutes'] ?? 0);
        if ($minutes <= 0 && ! empty($data['hours'])) {
            $minutes = (int) round(((float) $data['hours']) * 60);
        }
        if ($minutes <= 0) {
            return ['ok' => false, 'message' => 'Logged duration must be greater than zero.'];
        }

        $reason = trim((string) ($data['edit_reason'] ?? $data['notes'] ?? ''));
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Reason or work notes are required for manual time entry.'];
        }

        $workDate = $data['work_date'] ?? date('Y-m-d');
        $timesheetId = $this->getOrCreateWeeklyTimesheetId($tenantId, $userId, $workDate);

        $this->entries->insert([
            'tenant_id'        => $tenantId,
            'task_id'          => $taskId,
            'project_id'       => $task['project_id'],
            'user_id'          => $userId,
            'timesheet_id'     => $timesheetId,
            'source'           => 'manual',
            'work_date'        => $workDate,
            'duration_minutes' => $minutes,
            'is_running'       => 0,
            'is_billable'      => isset($data['is_billable']) ? ((int) (bool) $data['is_billable']) : (int) ($task['is_billable'] ?? 1),
            'notes'            => $data['notes'] ?? $reason,
            'edit_reason'      => $reason,
        ]);
        $id = (int) $this->entries->getInsertID();

        $this->recalculateTaskAndTimesheet($tenantId, $taskId, $timesheetId);

        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            ! empty($task['project_id']) ? (int) $task['project_id'] : null,
            ! empty($task['milestone_id']) ? (int) $task['milestone_id'] : null,
            $userId,
            'manual_time_logged',
            "Logged {$minutes} mins manually on {$task['task_code']}: {$reason}",
            ['entry_id' => $id, 'minutes' => $minutes],
            $task['crm_entity_type'] ?? null,
            ! empty($task['crm_entity_id']) ? (int) $task['crm_entity_id'] : null
        );

        return ['ok' => true, 'id' => $id, 'entry' => $this->entries->find($id)];
    }

    public function submitTimesheet(int $tenantId, int $timesheetId, int $userId): array
    {
        $ts = $this->timesheets->where('tenant_id', $tenantId)->where('user_id', $userId)->find($timesheetId);
        if (! $ts) {
            return ['ok' => false, 'message' => 'Timesheet not found.'];
        }
        $this->recalculateTimesheetTotals($timesheetId);
        $this->timesheets->update($timesheetId, [
            'status'       => 'Submitted',
            'submitted_at' => date('Y-m-d H:i:s'),
        ]);
        return ['ok' => true, 'timesheet' => $this->timesheets->find($timesheetId)];
    }

    public function decideTimesheet(int $tenantId, int $timesheetId, int $reviewerId, string $decision, ?string $comments = null): array
    {
        $ts = $this->timesheets->where('tenant_id', $tenantId)->find($timesheetId);
        if (! $ts) {
            return ['ok' => false, 'message' => 'Timesheet not found.'];
        }
        if (! in_array($decision, ['Approved', 'Rejected'], true)) {
            return ['ok' => false, 'message' => 'Decision must be Approved or Rejected.'];
        }
        if ($decision === 'Rejected' && trim((string) $comments) === '') {
            return ['ok' => false, 'message' => 'Rejection reason is required.'];
        }

        $now = date('Y-m-d H:i:s');
        $this->timesheets->update($timesheetId, [
            'status'           => $decision,
            'approved_by'      => $reviewerId,
            'approved_at'      => $now,
            'rejection_reason' => $decision === 'Rejected' ? $comments : null,
        ]);

        Database::connect()->table('tm_timesheet_approvals')->insert([
            'tenant_id'    => $tenantId,
            'timesheet_id' => $timesheetId,
            'reviewer_id'  => $reviewerId,
            'action'       => $decision,
            'comments'     => $comments,
            'created_at'   => $now,
        ]);

        return ['ok' => true, 'timesheet' => $this->timesheets->find($timesheetId)];
    }

    public function getOrCreateWeeklyTimesheetId(int $tenantId, int $userId, string $date): int
    {
        $tsTime = strtotime($date);
        $monday = date('Y-m-d', strtotime('monday this week', $tsTime));
        $sunday = date('Y-m-d', strtotime($monday . ' +6 days'));

        $existing = $this->timesheets
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('period_start', $monday)
            ->where('period_end', $sunday)
            ->first();

        if ($existing) {
            return (int) $existing['id'];
        }

        $this->timesheets->insert([
            'tenant_id'    => $tenantId,
            'user_id'      => $userId,
            'period_start' => $monday,
            'period_end'   => $sunday,
            'status'       => 'Open',
        ]);

        return (int) $this->timesheets->getInsertID();
    }

    private function recalculateTaskAndTimesheet(int $tenantId, int $taskId, ?int $timesheetId): void
    {
        $db = Database::connect();
        $row = $db->table('tm_time_entries')
            ->selectSum('duration_minutes', 'mins')
            ->where('tenant_id', $tenantId)
            ->where('task_id', $taskId)
            ->get()
            ->getRowArray();

        $hours = round(((float) ($row['mins'] ?? 0)) / 60, 2);
        $db->table('tm_tasks')->where('id', $taskId)->update(['actual_hours' => $hours]);

        if ($timesheetId !== null) {
            $this->recalculateTimesheetTotals($timesheetId);
        }
    }

    private function recalculateTimesheetTotals(int $timesheetId): void
    {
        $db = Database::connect();
        $all = $db->table('tm_time_entries')
            ->select('duration_minutes, is_billable')
            ->where('timesheet_id', $timesheetId)
            ->get()
            ->getResultArray();

        $total = 0;
        $billable = 0;
        foreach ($all as $r) {
            $m = (int) $r['duration_minutes'];
            $total += $m;
            if ((int) $r['is_billable'] === 1) {
                $billable += $m;
            }
        }
        $this->timesheets->update($timesheetId, [
            'total_minutes'    => $total,
            'billable_minutes' => $billable,
        ]);
    }
}
