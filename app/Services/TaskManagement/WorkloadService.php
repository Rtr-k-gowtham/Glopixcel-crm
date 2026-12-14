<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;

class WorkloadService
{
    public function getTeamWorkload(int $tenantId, string $startDate, string $endDate, ?int $departmentId = null): array
    {
        $db = Database::connect();
        $today = date('Y-m-d');

        // Count working days in range excluding Sundays & holidays
        $holidays = array_column(
            $db->table('tm_holidays')
                ->select('holiday_date')
                ->where('tenant_id', $tenantId)
                ->where('holiday_date >=', $startDate)
                ->where('holiday_date <=', $endDate)
                ->where('is_optional', 0)
                ->get()
                ->getResultArray(),
            'holiday_date'
        );

        $workingDays = 0;
        $cur = strtotime($startDate);
        $endTs = strtotime($endDate);
        while ($cur <= $endTs) {
            $d = date('Y-m-d', $cur);
            if ((int) date('w', $cur) !== 0 && ! in_array($d, $holidays, true)) {
                $workingDays++;
            }
            $cur = strtotime('+1 day', $cur);
        }
        $workingDays = max(1, $workingDays);

        $empBuilder = $db->table('users u')
            ->select('u.id, u.full_name, u.username, ep.department_id, ep.designation, ep.daily_capacity_hours, d.name as department_name')
            ->join('tm_employee_profiles ep', 'ep.user_id = u.id', 'left')
            ->join('tm_departments d', 'd.id = ep.department_id', 'left')
            ->where('u.tenant_id', $tenantId)
            ->where('u.active', 1);

        if ($departmentId !== null && $departmentId > 0) {
            $empBuilder->where('ep.department_id', $departmentId);
        }

        $employees = $empBuilder->orderBy('u.full_name', 'ASC')->get()->getResultArray();
        $result = [];

        foreach ($employees as $emp) {
            $uid = (int) $emp['id'];
            $dailyCap = (float) ($emp['daily_capacity_hours'] ?: 8.0);

            // Subtract approved leave days falling inside date range
            $leaveRows = $db->table('tm_employee_leaves')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $uid)
                ->where('status', 'Approved')
                ->where('start_date <=', $endDate)
                ->where('end_date >=', $startDate)
                ->get()
                ->getResultArray();

            $leaveDays = 0;
            foreach ($leaveRows as $lr) {
                $ls = max(strtotime($startDate), strtotime((string) $lr['start_date']));
                $le = min($endTs, strtotime((string) $lr['end_date']));
                if ($le >= $ls) {
                    $leaveDays += (int) floor(($le - $ls) / 86400) + 1;
                }
            }

            $availableHours = max(0.0, ($workingDays - $leaveDays) * $dailyCap);

            $tasks = $db->table('tm_tasks')
                ->select('id, status, due_date, estimated_hours, actual_hours, progress_percent')
                ->where('tenant_id', $tenantId)
                ->where('primary_assignee_id', $uid)
                ->where('deleted_at', null)
                ->where('is_template', 0)
                ->where('parent_task_id', null)
                ->get()
                ->getResultArray();

            $assignedEffort = 0.0;
            $remainingEffort = 0.0;
            $completedHours = 0.0;
            $activeCount = 0;
            $overdueCount = 0;
            $upcomingCount = 0;

            foreach ($tasks as $t) {
                $est = (float) $t['estimated_hours'];
                $act = (float) $t['actual_hours'];
                $done = in_array($t['status'], ['Completed', 'Cancelled'], true);
                if ($done) {
                    $completedHours += $act;
                    continue;
                }
                $activeCount++;
                $assignedEffort += $est;
                $remainingEffort += max(0.0, $est * (1 - ((float) $t['progress_percent'] / 100)));
                if (! empty($t['due_date']) && $t['due_date'] < $today) {
                    $overdueCount++;
                } elseif (! empty($t['due_date']) && $t['due_date'] >= $today) {
                    $upcomingCount++;
                }
            }

            $pct = $availableHours > 0 ? round(($remainingEffort / $availableHours) * 100, 1) : ($remainingEffort > 0 ? 100.0 : 0.0);
            $band = $pct > 100 ? 'Over Capacity' : ($pct >= 80 ? 'Near Capacity' : 'Under Capacity');

            $result[] = [
                'user_id'          => $uid,
                'name'             => $emp['full_name'] ?: $emp['username'],
                'department_name'  => $emp['department_name'] ?? 'General',
                'designation'      => $emp['designation'] ?? 'Staff',
                'available_hours'  => round($availableHours, 1),
                'assigned_effort'  => round($assignedEffort, 1),
                'remaining_effort' => round($remainingEffort, 1),
                'completed_hours'  => round($completedHours, 1),
                'active_tasks'     => $activeCount,
                'overdue_tasks'    => $overdueCount,
                'upcoming_tasks'   => $upcomingCount,
                'workload_pct'     => $pct,
                'capacity_band'    => $band,
                'leave_days'       => $leaveDays,
            ];
        }

        return $result;
    }

    public function redistributeTasks(int $tenantId, array $taskIds, int $toUserId, string $reason, int $actorUserId): array
    {
        $assigner = new AssignmentService();
        $moved = 0;
        foreach (array_unique(array_map('intval', $taskIds)) as $tid) {
            if ($tid <= 0) {
                continue;
            }
            $res = $assigner->assign($tenantId, $tid, $toUserId, [], $actorUserId, $reason);
            if ($res['ok']) {
                $moved++;
            }
        }
        return ['ok' => true, 'moved' => $moved];
    }
}
