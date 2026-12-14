<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;

class SchedulingService
{
    public function __construct(
        private readonly AuditService $audit = new AuditService(),
        private readonly DependencyService $dependencies = new DependencyService()
    ) {
    }

    /**
     * Checks all scheduling constraints before assigning/scheduling a task.
     */
    public function detectConflicts(
        int $tenantId,
        int $userId,
        ?string $startDate,
        ?string $startTime,
        ?string $dueDate,
        ?string $dueTime,
        float $estimatedHours = 0.0,
        ?int $excludeTaskId = null,
        ?int $milestoneId = null
    ): array {
        $db = Database::connect();
        $warnings = [];

        if ($startDate === null || $dueDate === null) {
            return $warnings;
        }

        $startDt = $startDate . ' ' . ($startTime ?: '09:30:00');
        $endDt   = $dueDate . ' ' . ($dueTime ?: '18:30:00');

        // 1. Overlapping schedules or tasks on the same user
        $overlap = $db->table('tm_task_schedules s')
            ->select('s.task_id, t.task_code, t.title, s.start_datetime, s.end_datetime')
            ->join('tm_tasks t', 't.id = s.task_id AND t.deleted_at IS NULL', 'inner')
            ->where('s.tenant_id', $tenantId)
            ->where('s.user_id', $userId)
            ->where('s.start_datetime <', $endDt)
            ->where('s.end_datetime >', $startDt);
        if ($excludeTaskId !== null) {
            $overlap->where('s.task_id !=', $excludeTaskId);
        }
        $overlappingRows = $overlap->get()->getResultArray();
        if ($overlappingRows !== []) {
            $codes = array_column($overlappingRows, 'task_code');
            $warnings[] = [
                'type'    => 'overlapping_tasks',
                'message' => 'Employee has overlapping scheduled tasks: ' . implode(', ', $codes),
                'items'   => $overlappingRows,
            ];
        }

        // 2. Employee Leave check
        $leaves = $db->table('tm_employee_leaves')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', 'Approved')
            ->where('start_date <=', $dueDate)
            ->where('end_date >=', $startDate)
            ->get()
            ->getResultArray();
        if ($leaves !== []) {
            $warnings[] = [
                'type'    => 'employee_on_leave',
                'message' => 'Employee has approved leave during this period (' . $leaves[0]['start_date'] . ' to ' . $leaves[0]['end_date'] . ').',
            ];
        }

        // 3. Holiday or non-working day on due date
        $holiday = $db->table('tm_holidays')
            ->where('tenant_id', $tenantId)
            ->where('holiday_date', $dueDate)
            ->where('is_optional', 0)
            ->get()
            ->getRowArray();
        if ($holiday) {
            $warnings[] = [
                'type'    => 'non_working_day',
                'message' => "Due date {$dueDate} falls on company holiday: {$holiday['name']}.",
            ];
        } elseif ((int) date('w', strtotime($dueDate)) === 0) {
            $warnings[] = [
                'type'    => 'non_working_day',
                'message' => "Due date {$dueDate} falls on Sunday (non-working day).",
            ];
        }

        // 4. Daily / window working capacity check
        $profile = $db->table('tm_employee_profiles')->where('user_id', $userId)->get()->getRowArray();
        $dailyCap = (float) ($profile['daily_capacity_hours'] ?? 8.0);
        $daysCount = max(1, (int) floor((strtotime($dueDate) - strtotime($startDate)) / 86400) + 1);
        $availableHours = $daysCount * $dailyCap;

        $existingEstRow = $db->table('tm_tasks')
            ->selectSum('estimated_hours', 'total_est')
            ->where('tenant_id', $tenantId)
            ->where('primary_assignee_id', $userId)
            ->where('deleted_at', null)
            ->whereNotIn('status', ['Completed', 'Cancelled'])
            ->where('due_date >=', $startDate)
            ->where('planned_start_date <=', $dueDate);
        if ($excludeTaskId !== null) {
            $existingEstRow->where('id !=', $excludeTaskId);
        }
        $existingEst = (float) (($existingEstRow->get()->getRowArray()['total_est'] ?? 0));
        if (($existingEst + $estimatedHours) > $availableHours) {
            $warnings[] = [
                'type'    => 'capacity_exceeded',
                'message' => sprintf('Assigned effort (%.1fh) exceeds available working capacity (%.1fh).', $existingEst + $estimatedHours, $availableHours),
            ];
        }

        // 5. Milestone deadline conflict
        if ($milestoneId !== null && $milestoneId > 0) {
            $milestone = $db->table('tm_milestones')->where('id', $milestoneId)->where('tenant_id', $tenantId)->get()->getRowArray();
            if ($milestone && ! empty($milestone['due_date']) && $dueDate > $milestone['due_date']) {
                $warnings[] = [
                    'type'    => 'milestone_conflict',
                    'message' => "Task due date ({$dueDate}) exceeds parent milestone due date ({$milestone['due_date']}).",
                ];
            }
        }

        // 6. Incomplete dependencies warning
        if ($excludeTaskId !== null) {
            $blockers = $this->dependencies->checkBlockingDependencies($tenantId, $excludeTaskId, 'In Progress');
            if ($blockers !== []) {
                $warnings[] = [
                    'type'    => 'incomplete_dependency',
                    'message' => 'Task has incomplete predecessor dependencies: ' . implode(', ', array_column($blockers, 'pred_code')),
                ];
            }
        }

        return $warnings;
    }

    public function scheduleTask(
        int $tenantId,
        int $taskId,
        array $payload,
        int $actorUserId,
        bool $allowOverride = false
    ): array {
        $db = Database::connect();
        $task = $db->table('tm_tasks')
            ->where('id', $taskId)
            ->where('tenant_id', $tenantId)
            ->where('deleted_at', null)
            ->get()
            ->getRowArray();

        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        $userId = (int) ($payload['user_id'] ?? $task['primary_assignee_id'] ?? $actorUserId);
        $startDate = $payload['planned_start_date'] ?? $task['planned_start_date'] ?? date('Y-m-d');
        $startTime = $payload['planned_start_time'] ?? $task['planned_start_time'] ?? '09:30';
        $dueDate   = $payload['due_date'] ?? $task['due_date'] ?? $startDate;
        $dueTime   = $payload['due_time'] ?? $task['due_time'] ?? '18:30';
        $estHours  = isset($payload['estimated_hours']) ? (float) $payload['estimated_hours'] : (float) $task['estimated_hours'];
        $overrideReason = trim((string) ($payload['override_reason'] ?? ''));

        $conflicts = $this->detectConflicts(
            $tenantId,
            $userId,
            $startDate,
            $startTime,
            $dueDate,
            $dueTime,
            $estHours,
            $taskId,
            ! empty($task['milestone_id']) ? (int) $task['milestone_id'] : null
        );

        if ($conflicts !== [] && $overrideReason === '') {
            if (! $allowOverride) {
                return [
                    'ok'        => false,
                    'message'   => 'Schedule conflicts detected. Provide an override reason to proceed.',
                    'conflicts' => $conflicts,
                ];
            }
            return [
                'ok'        => false,
                'message'   => 'An override reason is mandatory when scheduling with conflicts.',
                'conflicts' => $conflicts,
            ];
        }

        if ($conflicts !== [] && ! $allowOverride) {
            return [
                'ok'        => false,
                'message'   => 'You are not authorized to override schedule conflicts.',
                'conflicts' => $conflicts,
            ];
        }

        $now = date('Y-m-d H:i:s');
        $publishAt = ! empty($payload['scheduled_publish_at']) ? $payload['scheduled_publish_at'] : $task['scheduled_publish_at'];
        $isFuture = $publishAt !== null && strtotime((string) $publishAt) > time();

        $taskUpdate = [
            'planned_start_date'   => $startDate,
            'planned_start_time'   => $startTime,
            'due_date'             => $dueDate,
            'due_time'             => $dueTime,
            'scheduled_publish_at' => $publishAt,
            'schedule_state'       => $isFuture ? 'Future Scheduled' : 'Scheduled',
            'status'               => $isFuture && $task['status'] === 'Draft' ? 'Scheduled' : $task['status'],
            'updated_by'           => $actorUserId,
            'updated_at'           => $now,
        ];
        $db->table('tm_tasks')->where('id', $taskId)->update($taskUpdate);

        $schedData = [
            'tenant_id'       => $tenantId,
            'task_id'         => $taskId,
            'user_id'         => $userId,
            'start_datetime'  => $startDate . ' ' . (strlen($startTime) === 5 ? $startTime . ':00' : $startTime),
            'end_datetime'    => $dueDate . ' ' . (strlen($dueTime) === 5 ? $dueTime . ':00' : $dueTime),
            'is_all_day'      => ! empty($payload['is_all_day']) ? 1 : 0,
            'has_conflict'    => $conflicts !== [] ? 1 : 0,
            'conflicts_json'  => $conflicts !== [] ? json_encode($conflicts) : null,
            'override_reason' => $overrideReason !== '' ? $overrideReason : null,
            'approved_by'     => $conflicts !== [] ? $actorUserId : null,
            'updated_at'      => $now,
        ];

        $existingSched = $db->table('tm_task_schedules')->where('task_id', $taskId)->get()->getRowArray();
        if ($existingSched) {
            $db->table('tm_task_schedules')->where('id', (int) $existingSched['id'])->update($schedData);
        } else {
            $schedData['created_at'] = $now;
            $db->table('tm_task_schedules')->insert($schedData);
        }

        $desc = "Scheduled task {$task['task_code']} ({$startDate} -> {$dueDate})";
        if ($conflicts !== []) {
            $desc .= " with conflict override: {$overrideReason}";
        }
        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            ! empty($task['project_id']) ? (int) $task['project_id'] : null,
            ! empty($task['milestone_id']) ? (int) $task['milestone_id'] : null,
            $actorUserId,
            'task_scheduled',
            $desc,
            ['conflicts' => $conflicts, 'override_reason' => $overrideReason],
            $task['crm_entity_type'] ?? null,
            ! empty($task['crm_entity_id']) ? (int) $task['crm_entity_id'] : null
        );

        return [
            'ok'        => true,
            'warnings'  => $conflicts,
            'task'      => $db->table('tm_tasks')->where('id', $taskId)->get()->getRowArray(),
        ];
    }

    /**
     * Activates scheduled tasks whose scheduled_publish_at <= now.
     */
    public function activateDueScheduledTasks(): int
    {
        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');

        $dueTasks = $db->table('tm_tasks')
            ->where('deleted_at', null)
            ->where('schedule_state', 'Future Scheduled')
            ->where('scheduled_publish_at <=', $now)
            ->get()
            ->getResultArray();

        $count = 0;
        $notifier = new NotificationService();

        foreach ($dueTasks as $t) {
            $newStatus = $t['status'] === 'Scheduled' || $t['status'] === 'Draft' ? 'Assigned' : $t['status'];
            $db->table('tm_tasks')->where('id', (int) $t['id'])->update([
                'schedule_state' => 'Active',
                'status'         => $newStatus,
                'activated_at'   => $now,
                'updated_at'     => $now,
            ]);

            $this->audit->logStatusTransition((int) $t['tenant_id'], (int) $t['id'], $t['status'], $newStatus, null, 'Scheduled publish time reached');
            $this->audit->logTaskActivity(
                (int) $t['tenant_id'],
                (int) $t['id'],
                ! empty($t['project_id']) ? (int) $t['project_id'] : null,
                ! empty($t['milestone_id']) ? (int) $t['milestone_id'] : null,
                null,
                'task_activated',
                "Scheduled task {$t['task_code']} automatically activated",
                [],
                $t['crm_entity_type'] ?? null,
                ! empty($t['crm_entity_id']) ? (int) $t['crm_entity_id'] : null
            );

            if (! empty($t['primary_assignee_id'])) {
                $notifier->notifyUser(
                    (int) $t['primary_assignee_id'],
                    'Scheduled Task Now Active: ' . $t['task_code'],
                    'Task "' . $t['title'] . '" is now active.',
                    '/tasks/' . (int) $t['id'],
                    'info',
                    'sched-act-' . (int) $t['id'],
                    (int) $t['tenant_id'],
                    (int) $t['id'],
                    'scheduled_activation'
                );
            }
            $count++;
        }

        return $count;
    }
}
