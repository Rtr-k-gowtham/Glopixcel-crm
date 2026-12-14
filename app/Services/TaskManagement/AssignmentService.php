<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;

class AssignmentService
{
    public function __construct(
        private readonly AuditService $audit = new AuditService(),
        private readonly NotificationService $notifications = new NotificationService(),
        private readonly AutomationService $automation = new AutomationService()
    ) {
    }

    public function assign(
        int $tenantId,
        int $taskId,
        int $primaryAssigneeId,
        array $additionalIds,
        int $actorUserId,
        ?string $reason = null,
        bool $isDelegation = false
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

        $targetUser = $db->table('users')->where('id', $primaryAssigneeId)->where('tenant_id', $tenantId)->where('active', 1)->get()->getRowArray();
        if (! $targetUser) {
            return ['ok' => false, 'message' => 'Target employee is not active in this company.'];
        }

        $oldPrimary = ! empty($task['primary_assignee_id']) ? (int) $task['primary_assignee_id'] : null;
        $now = date('Y-m-d H:i:s');

        $db->transStart();

        $newStatus = $task['status'] === 'Draft' ? 'Assigned' : $task['status'];
        $db->table('tm_tasks')->where('id', $taskId)->update([
            'primary_assignee_id' => $primaryAssigneeId,
            'assigned_by'         => $actorUserId,
            'status'              => $newStatus,
            'updated_by'          => $actorUserId,
            'updated_at'          => $now,
        ]);

        // Replace assignees keeping track of primary + additional
        $db->table('tm_task_assignees')->where('task_id', $taskId)->delete();
        $allIds = array_values(array_unique(array_merge([$primaryAssigneeId], array_map('intval', $additionalIds))));
        foreach ($allIds as $uid) {
            if ($uid <= 0) {
                continue;
            }
            $db->table('tm_task_assignees')->insert([
                'tenant_id'   => $tenantId,
                'task_id'     => $taskId,
                'user_id'     => $uid,
                'role'        => $uid === $primaryAssigneeId ? 'Primary' : ($isDelegation ? 'Delegated' : 'Assignee'),
                'assigned_by' => $actorUserId,
                'created_at'  => $now,
            ]);
        }

        $actionType = $isDelegation ? 'delegated' : ($oldPrimary !== null && $oldPrimary !== $primaryAssigneeId ? 'reassigned' : 'assigned');
        $this->audit->logAssignment($tenantId, $taskId, $oldPrimary, $primaryAssigneeId, $actorUserId, $actionType, $reason);

        $assigneeName = $targetUser['full_name'] ?: $targetUser['username'];
        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            ! empty($task['project_id']) ? (int) $task['project_id'] : null,
            ! empty($task['milestone_id']) ? (int) $task['milestone_id'] : null,
            $actorUserId,
            'task_' . $actionType,
            "Task {$task['task_code']} {$actionType} to {$assigneeName}",
            ['from_user_id' => $oldPrimary, 'to_user_id' => $primaryAssigneeId, 'reason' => $reason],
            $task['crm_entity_type'] ?? null,
            ! empty($task['crm_entity_id']) ? (int) $task['crm_entity_id'] : null
        );

        $db->transComplete();

        foreach ($allIds as $uid) {
            $this->notifications->notifyUser(
                $uid,
                'Task Assigned: ' . $task['task_code'],
                'You have been assigned to "' . $task['title'] . '".',
                '/tasks/' . $taskId,
                'info',
                null,
                $tenantId,
                $taskId,
                'assignment'
            );
        }

        $updatedTask = $db->table('tm_tasks')->where('id', $taskId)->get()->getRowArray();
        if ($updatedTask) {
            $this->automation->dispatch('task_assigned', $tenantId, $updatedTask, $actorUserId);
        }

        return ['ok' => true, 'task' => $updatedTask];
    }

    public function acknowledge(int $tenantId, int $taskId, int $userId): array
    {
        $db = Database::connect();
        $task = $db->table('tm_tasks')->where('id', $taskId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        $now = date('Y-m-d H:i:s');
        $db->table('tm_task_assignees')
            ->where('task_id', $taskId)
            ->where('user_id', $userId)
            ->update(['acknowledged_at' => $now]);

        if (in_array($task['status'], ['Assigned', 'Scheduled'], true)) {
            $db->table('tm_tasks')->where('id', $taskId)->update([
                'status'     => 'Acknowledged',
                'updated_by' => $userId,
                'updated_at' => $now,
            ]);
            $this->audit->logStatusTransition($tenantId, $taskId, $task['status'], 'Acknowledged', $userId, 'Assignee acknowledged task');
        }

        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            ! empty($task['project_id']) ? (int) $task['project_id'] : null,
            ! empty($task['milestone_id']) ? (int) $task['milestone_id'] : null,
            $userId,
            'task_acknowledged',
            "Task {$task['task_code']} acknowledged",
            [],
            $task['crm_entity_type'] ?? null,
            ! empty($task['crm_entity_id']) ? (int) $task['crm_entity_id'] : null
        );

        return ['ok' => true, 'task' => $db->table('tm_tasks')->where('id', $taskId)->get()->getRowArray()];
    }

    /**
     * Explainable intelligent employee recommendation ranked by capacity, department match, leave, and overdue load.
     */
    public function recommendAssignees(int $tenantId, ?int $departmentId = null, ?string $dueDate = null): array
    {
        $db = Database::connect();
        $today = date('Y-m-d');
        $checkDate = $dueDate ?: $today;

        $employees = $db->table('users u')
            ->select('u.id, u.full_name, u.username, ep.department_id, ep.designation, ep.daily_capacity_hours, ep.skills_json, d.name as department_name')
            ->join('tm_employee_profiles ep', 'ep.user_id = u.id', 'left')
            ->join('tm_departments d', 'd.id = ep.department_id', 'left')
            ->where('u.tenant_id', $tenantId)
            ->where('u.active', 1)
            ->get()
            ->getResultArray();

        $results = [];
        foreach ($employees as $emp) {
            $uid = (int) $emp['id'];
            $activeCount = $db->table('tm_tasks')
                ->where('tenant_id', $tenantId)
                ->where('primary_assignee_id', $uid)
                ->where('deleted_at', null)
                ->whereNotIn('status', ['Completed', 'Cancelled'])
                ->countAllResults();

            $overdueCount = $db->table('tm_tasks')
                ->where('tenant_id', $tenantId)
                ->where('primary_assignee_id', $uid)
                ->where('deleted_at', null)
                ->whereNotIn('status', ['Completed', 'Cancelled'])
                ->where('due_date <', $today)
                ->countAllResults();

            $estRow = $db->table('tm_tasks')
                ->selectSum('estimated_hours', 'hrs')
                ->where('tenant_id', $tenantId)
                ->where('primary_assignee_id', $uid)
                ->where('deleted_at', null)
                ->whereNotIn('status', ['Completed', 'Cancelled'])
                ->get()
                ->getRowArray();
            $scheduledHours = (float) ($estRow['hrs'] ?? 0);

            $onLeave = $db->table('tm_employee_leaves')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $uid)
                ->where('status', 'Approved')
                ->where('start_date <=', $checkDate)
                ->where('end_date >=', $today)
                ->countAllResults() > 0;

            $dailyCap = (float) ($emp['daily_capacity_hours'] ?: 8.0);
            $weeklyCap = $dailyCap * 5;
            $workloadPct = $weeklyCap > 0 ? round(($scheduledHours / $weeklyCap) * 100, 1) : 0.0;

            // Explainable scoring (0-100)
            $score = 100;
            $reasons = [];
            if ($departmentId !== null && (int) ($emp['department_id'] ?? 0) === $departmentId) {
                $score += 10;
                $reasons[] = 'Department match';
            }
            if ($onLeave) {
                $score -= 50;
                $reasons[] = 'On approved leave';
            }
            if ($overdueCount > 0) {
                $score -= min(30, $overdueCount * 10);
                $reasons[] = "{$overdueCount} overdue task(s)";
            }
            $score -= min(40, (int) round($workloadPct * 0.4));
            if ($workloadPct <= 60 && ! $onLeave) {
                $reasons[] = 'Healthy available capacity';
            }

            $results[] = [
                'user_id'         => $uid,
                'name'            => $emp['full_name'] ?: $emp['username'],
                'department_name' => $emp['department_name'] ?? 'General',
                'designation'     => $emp['designation'] ?? 'Staff',
                'active_tasks'    => $activeCount,
                'overdue_tasks'   => $overdueCount,
                'scheduled_hours' => $scheduledHours,
                'available_hours' => max(0.0, round($weeklyCap - $scheduledHours, 1)),
                'on_leave'        => $onLeave,
                'workload_pct'    => $workloadPct,
                'match_score'     => max(0, min(100, $score)),
                'reason'          => $reasons !== [] ? implode(' · ', $reasons) : 'Available',
            ];
        }

        usort($results, static fn (array $a, array $b): int => $b['match_score'] <=> $a['match_score']);

        return $results;
    }
}
