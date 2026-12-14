<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;

class DependencyService
{
    public const VALID_TYPES = ['FS', 'SS', 'FF', 'SF'];

    public function addDependency(
        int $tenantId,
        int $taskId,
        int $dependsOnTaskId,
        string $type = 'FS',
        int $lagHours = 0,
        ?int $userId = null
    ): array {
        if ($taskId === $dependsOnTaskId) {
            return ['ok' => false, 'message' => 'A task cannot depend on itself.'];
        }

        $type = strtoupper(trim($type));
        if (! in_array($type, self::VALID_TYPES, true)) {
            return ['ok' => false, 'message' => 'Dependency type must be FS, SS, FF, or SF.'];
        }

        $db = Database::connect();
        $t1 = $db->table('tm_tasks')->where('id', $taskId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
        $t2 = $db->table('tm_tasks')->where('id', $dependsOnTaskId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
        if (! $t1 || ! $t2) {
            return ['ok' => false, 'message' => 'Referenced task not found in current company workspace.'];
        }

        // Prevent circular dependency graph: check if $dependsOnTaskId already transitively depends on $taskId
        if ($this->createsCycle($tenantId, $taskId, $dependsOnTaskId)) {
            return ['ok' => false, 'message' => 'Circular dependency detected. Cannot link these tasks.'];
        }

        $exists = $db->table('tm_task_dependencies')
            ->where('task_id', $taskId)
            ->where('depends_on_task_id', $dependsOnTaskId)
            ->get()
            ->getRowArray();

        if ($exists) {
            $db->table('tm_task_dependencies')->where('id', (int) $exists['id'])->update([
                'dependency_type' => $type,
                'lag_hours'       => $lagHours,
            ]);
            return ['ok' => true, 'id' => (int) $exists['id'], 'message' => 'Dependency updated.'];
        }

        $db->table('tm_task_dependencies')->insert([
            'tenant_id'          => $tenantId,
            'task_id'            => $taskId,
            'depends_on_task_id' => $dependsOnTaskId,
            'dependency_type'    => $type,
            'lag_hours'          => $lagHours,
            'created_by'         => $userId,
            'created_at'         => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'id' => (int) $db->insertID(), 'message' => 'Dependency added.'];
    }

    public function removeDependency(int $tenantId, int $taskId, int $depId): bool
    {
        $db = Database::connect();
        $db->table('tm_task_dependencies')
            ->where('id', $depId)
            ->where('task_id', $taskId)
            ->where('tenant_id', $tenantId)
            ->delete();
        return $db->affectedRows() > 0;
    }

    /**
     * Checks if transitioning $taskId to $targetStatus violates any active dependency constraint.
     */
    public function checkBlockingDependencies(int $tenantId, int $taskId, string $targetStatus): array
    {
        $db = Database::connect();
        $deps = $db->table('tm_task_dependencies d')
            ->select('d.*, p.task_code as pred_code, p.title as pred_title, p.status as pred_status')
            ->join('tm_tasks p', 'p.id = d.depends_on_task_id AND p.deleted_at IS NULL', 'inner')
            ->where('d.tenant_id', $tenantId)
            ->where('d.task_id', $taskId)
            ->get()
            ->getResultArray();

        $blockers = [];
        $startStates = ['Acknowledged', 'In Progress', 'Submitted for Review', 'Approved', 'Completed'];
        $finishStates = ['Submitted for Review', 'Approved', 'Completed'];
        $predDone = ['Approved', 'Completed'];
        $predStarted = ['In Progress', 'Submitted for Review', 'Approved', 'Completed'];

        foreach ($deps as $dep) {
            $type = $dep['dependency_type'];
            $pStatus = $dep['pred_status'];

            if ($type === 'FS' && in_array($targetStatus, $startStates, true) && ! in_array($pStatus, $predDone, true)) {
                $blockers[] = $dep;
            } elseif ($type === 'SS' && in_array($targetStatus, $startStates, true) && ! in_array($pStatus, $predStarted, true)) {
                $blockers[] = $dep;
            } elseif ($type === 'FF' && in_array($targetStatus, $finishStates, true) && ! in_array($pStatus, $predDone, true)) {
                $blockers[] = $dep;
            } elseif ($type === 'SF' && in_array($targetStatus, $finishStates, true) && ! in_array($pStatus, $predStarted, true)) {
                $blockers[] = $dep;
            }
        }

        return $blockers;
    }

    /**
     * Calculates non-destructive schedule adjustment suggestions for downstream tasks when a predecessor moves.
     */
    public function suggestScheduleAdjustments(int $tenantId, int $predecessorTaskId, string $newDueDate): array
    {
        $db = Database::connect();
        $dependents = $db->table('tm_task_dependencies d')
            ->select('t.id, t.task_code, t.title, t.planned_start_date, t.due_date, d.dependency_type, d.lag_hours')
            ->join('tm_tasks t', 't.id = d.task_id AND t.deleted_at IS NULL', 'inner')
            ->where('d.tenant_id', $tenantId)
            ->where('d.depends_on_task_id', $predecessorTaskId)
            ->get()
            ->getResultArray();

        $suggestions = [];
        foreach ($dependents as $dep) {
            $lagDays = (int) ceil(((int) $dep['lag_hours']) / 8);
            $suggestedStart = date('Y-m-d', strtotime($newDueDate . ' +' . max(0, $lagDays) . ' days'));
            if (empty($dep['planned_start_date']) || $dep['planned_start_date'] < $suggestedStart) {
                $durationDays = 1;
                if (! empty($dep['planned_start_date']) && ! empty($dep['due_date'])) {
                    $durationDays = max(1, (int) ((strtotime($dep['due_date']) - strtotime($dep['planned_start_date'])) / 86400));
                }
                $suggestions[] = [
                    'task_id'                => (int) $dep['id'],
                    'task_code'              => $dep['task_code'],
                    'title'                  => $dep['title'],
                    'current_start_date'     => $dep['planned_start_date'],
                    'current_due_date'       => $dep['due_date'],
                    'suggested_start_date'   => $suggestedStart,
                    'suggested_due_date'     => date('Y-m-d', strtotime($suggestedStart . ' +' . $durationDays . ' days')),
                ];
            }
        }

        return $suggestions;
    }

    public function getTaskDependencies(int $tenantId, int $taskId): array
    {
        $db = Database::connect();
        $predecessors = $db->table('tm_task_dependencies d')
            ->select('d.*, t.task_code, t.title, t.status, t.due_date')
            ->join('tm_tasks t', 't.id = d.depends_on_task_id AND t.deleted_at IS NULL', 'inner')
            ->where('d.tenant_id', $tenantId)
            ->where('d.task_id', $taskId)
            ->get()
            ->getResultArray();

        $successors = $db->table('tm_task_dependencies d')
            ->select('d.*, t.task_code, t.title, t.status, t.due_date')
            ->join('tm_tasks t', 't.id = d.task_id AND t.deleted_at IS NULL', 'inner')
            ->where('d.tenant_id', $tenantId)
            ->where('d.depends_on_task_id', $taskId)
            ->get()
            ->getResultArray();

        return ['predecessors' => $predecessors, 'successors' => $successors];
    }

    private function createsCycle(int $tenantId, int $taskId, int $candidatePredId): bool
    {
        $db = Database::connect();
        $visited = [];
        $stack = [$candidatePredId];

        while ($stack !== []) {
            $curr = array_pop($stack);
            if ($curr === $taskId) {
                return true;
            }
            if (isset($visited[$curr])) {
                continue;
            }
            $visited[$curr] = true;

            $rows = $db->table('tm_task_dependencies')
                ->select('depends_on_task_id')
                ->where('tenant_id', $tenantId)
                ->where('task_id', $curr)
                ->get()
                ->getResultArray();
            foreach ($rows as $r) {
                $stack[] = (int) $r['depends_on_task_id'];
            }
        }

        return false;
    }
}
