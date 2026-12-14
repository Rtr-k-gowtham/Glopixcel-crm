<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;

class AutomationService
{
    /** @var array<string, bool> */
    private static array $inFlightGuard = [];

    public function __construct(
        private readonly NotificationService $notifications = new NotificationService()
    ) {
    }

    public function dispatch(string $triggerEvent, int $tenantId, array $task, ?int $actorUserId = null): int
    {
        $taskId = (int) ($task['id'] ?? 0);
        if ($taskId <= 0) {
            return 0;
        }

        // Prevent synchronous recursion / automation loops within the same request
        $guardKey = $triggerEvent . ':' . $taskId;
        if (isset(self::$inFlightGuard[$guardKey])) {
            return 0;
        }
        self::$inFlightGuard[$guardKey] = true;

        try {
            $db = Database::connect();
            $rules = $db->table('tm_automation_rules')
                ->where('tenant_id', $tenantId)
                ->where('trigger_event', $triggerEvent)
                ->where('is_active', 1)
                ->get()
                ->getResultArray();

            $executed = 0;
            $now = date('Y-m-d H:i:s');
            $bucket = date('Y-m-d-H');

            foreach ($rules as $rule) {
                $conditions = json_decode((string) ($rule['conditions_json'] ?? '{}'), true) ?: [];
                if (! $this->matchesConditions($conditions, $task)) {
                    continue;
                }

                $dedupeKey = sprintf(
                    'rule-%d:task-%d:evt-%s:bkt-%s',
                    (int) $rule['id'],
                    $taskId,
                    $triggerEvent,
                    $bucket
                );

                $alreadyLogged = $db->table('tm_automation_logs')->where('dedupe_key', $dedupeKey)->get()->getRowArray();
                if ($alreadyLogged) {
                    continue;
                }

                $actions = json_decode((string) ($rule['actions_json'] ?? '{}'), true) ?: [];
                $results = $this->executeActions($actions, $tenantId, $task, $actorUserId);

                $db->table('tm_automation_logs')->insert([
                    'tenant_id'   => $tenantId,
                    'rule_id'     => (int) $rule['id'],
                    'task_id'     => $taskId,
                    'dedupe_key'  => $dedupeKey,
                    'status'      => 'Executed',
                    'result_json' => json_encode($results),
                    'created_at'  => $now,
                ]);
                $executed++;
            }

            return $executed;
        } finally {
            unset(self::$inFlightGuard[$guardKey]);
        }
    }

    private function matchesConditions(array $conditions, array $task): bool
    {
        foreach ($conditions as $field => $expected) {
            if ($expected === '' || $expected === null) {
                continue;
            }
            $actual = $task[$field] ?? null;
            if ((string) $actual !== (string) $expected) {
                return false;
            }
        }
        return true;
    }

    private function executeActions(array $actions, int $tenantId, array $task, ?int $actorUserId): array
    {
        $db = Database::connect();
        $results = [];
        $taskId = (int) $task['id'];

        if (! empty($actions['notify_manager'])) {
            $assigneeId = (int) ($task['primary_assignee_id'] ?? 0);
            $managerId = 0;
            if ($assigneeId > 0) {
                $profile = $db->table('tm_employee_profiles')->where('user_id', $assigneeId)->get()->getRowArray();
                $managerId = (int) ($profile['reporting_manager_id'] ?? 0);
            }
            if ($managerId <= 0) {
                $managerId = (int) ($task['owner_id'] ?? 0);
            }
            if ($managerId > 0) {
                $this->notifications->notifyUser(
                    $managerId,
                    'Task Automation Alert: ' . ($task['task_code'] ?? ''),
                    'Automated rule triggered for "' . ($task['title'] ?? 'Task') . '" (' . ($task['status'] ?? '') . ').',
                    '/tasks/' . $taskId,
                    'warning'
                );
                $results[] = 'notified_manager:' . $managerId;
            }
        }

        if (! empty($actions['notify_assignee']) && ! empty($task['primary_assignee_id'])) {
            $this->notifications->notifyUser(
                (int) $task['primary_assignee_id'],
                'Task Alert: ' . ($task['task_code'] ?? ''),
                'Action required on "' . ($task['title'] ?? 'Task') . '".',
                '/tasks/' . $taskId,
                'info'
            );
            $results[] = 'notified_assignee:' . (int) $task['primary_assignee_id'];
        }

        if (! empty($actions['set_priority']) && in_array($actions['set_priority'], ['Low', 'Medium', 'High', 'Critical'], true)) {
            $db->table('tm_tasks')->where('id', $taskId)->update([
                'priority'   => $actions['set_priority'],
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $results[] = 'set_priority:' . $actions['set_priority'];
        }

        if (! empty($actions['require_approval'])) {
            $db->table('tm_tasks')->where('id', $taskId)->update([
                'approval_required' => 1,
                'updated_at'        => date('Y-m-d H:i:s'),
            ]);
            $results[] = 'require_approval:1';
        }

        return $results;
    }
}
