<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use App\Models\TaskManagement\MilestoneModel;
use Config\Database;

class MilestoneService
{
    public function __construct(
        private readonly MilestoneModel $milestones = new MilestoneModel(),
        private readonly SequenceService $sequences = new SequenceService(),
        private readonly AuditService $audit = new AuditService(),
        private readonly NotificationService $notifications = new NotificationService(),
        private readonly AutomationService $automation = new AutomationService()
    ) {
    }

    public function listByProject(int $tenantId, int $projectId): array
    {
        return Database::connect()->table('tm_milestones m')
            ->select('m.*, u.full_name as owner_name')
            ->join('users u', 'u.id = m.owner_id', 'left')
            ->where('m.tenant_id', $tenantId)
            ->where('m.project_id', $projectId)
            ->where('m.deleted_at', null)
            ->orderBy('m.sort_order', 'ASC')
            ->orderBy('m.due_date', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function create(int $tenantId, int $projectId, array $data, int $userId): array
    {
        $db = Database::connect();
        $project = $db->table('tm_projects')->where('id', $projectId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
        if (! $project) {
            return ['ok' => false, 'message' => 'Project not found.'];
        }

        $code = $this->sequences->nextCode('MLS', $tenantId);
        $insert = [
            'tenant_id'           => $tenantId,
            'milestone_code'      => $code,
            'project_id'          => $projectId,
            'name'                => trim((string) ($data['name'] ?? '')),
            'description'         => $data['description'] ?? null,
            'owner_id'            => ! empty($data['owner_id']) ? (int) $data['owner_id'] : ($project['manager_id'] ?? $userId),
            'start_date'          => ! empty($data['start_date']) ? $data['start_date'] : null,
            'due_date'            => ! empty($data['due_date']) ? $data['due_date'] : null,
            'estimated_hours'     => (float) ($data['estimated_hours'] ?? 0),
            'weight'              => max(0.1, (float) ($data['weight'] ?? 1)),
            'progress_percent'    => 0,
            'status'              => $data['status'] ?? 'Not Started',
            'completion_criteria' => $data['completion_criteria'] ?? 'all_tasks_completed',
            'depends_on_id'       => ! empty($data['depends_on_id']) ? (int) $data['depends_on_id'] : null,
            'deliverables'        => $data['deliverables'] ?? null,
            'sort_order'          => (int) ($data['sort_order'] ?? 0),
            'created_by'          => $userId,
        ];

        $this->milestones->insert($insert);
        $id = (int) $this->milestones->getInsertID();

        $this->audit->logTaskActivity(
            $tenantId,
            null,
            $projectId,
            $id,
            $userId,
            'milestone_created',
            "Created milestone {$code}: {$insert['name']}"
        );

        return ['ok' => true, 'id' => $id, 'milestone' => $this->milestones->find($id)];
    }

    public function update(int $tenantId, int $milestoneId, array $data, int $userId): array
    {
        $row = $this->milestones->where('tenant_id', $tenantId)->find($milestoneId);
        if (! $row) {
            return ['ok' => false, 'message' => 'Milestone not found.'];
        }

        $allowed = [
            'name', 'description', 'owner_id', 'start_date', 'due_date',
            'estimated_hours', 'weight', 'status', 'completion_criteria',
            'depends_on_id', 'deliverables', 'sort_order',
        ];
        $update = ['updated_by' => $userId];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $update[$f] = $data[$f] === '' ? null : $data[$f];
            }
        }
        if (($update['status'] ?? $row['status']) === 'Completed' && empty($row['completion_date'])) {
            $update['completion_date'] = date('Y-m-d');
            $update['progress_percent'] = 100;
        }

        $this->milestones->update($milestoneId, $update);
        $this->recalculateProgress($tenantId, $milestoneId, $userId);

        return ['ok' => true, 'milestone' => $this->milestones->find($milestoneId)];
    }

    public function recalculateProgress(int $tenantId, int $milestoneId, ?int $actorUserId = null): int
    {
        $db = Database::connect();
        $milestone = $this->milestones->where('tenant_id', $tenantId)->find($milestoneId);
        if (! $milestone) {
            return 0;
        }

        $tasks = $db->table('tm_tasks')
            ->select('status, progress_percent, estimated_hours, completed_at')
            ->where('tenant_id', $tenantId)
            ->where('milestone_id', $milestoneId)
            ->where('deleted_at', null)
            ->where('is_template', 0)
            ->where('parent_task_id', null)
            ->get()
            ->getResultArray();

        $pct = (int) $milestone['progress_percent'];
        $newStatus = $milestone['status'];
        $wasCompleted = $milestone['status'] === 'Completed';

        if ($tasks !== []) {
            $total = count($tasks);
            $done  = 0;
            $sumPct = 0.0;
            foreach ($tasks as $t) {
                $isDone = in_array($t['status'], ['Completed', 'Approved'], true);
                if ($isDone) {
                    $done++;
                }
                $sumPct += $isDone ? 100.0 : (float) $t['progress_percent'];
            }
            $pct = (int) round($sumPct / $total);

            if ($done === $total) {
                $newStatus = 'Completed';
                $pct = 100;
            } elseif ($done > 0 || $pct > 0) {
                $newStatus = (! empty($milestone['due_date']) && $milestone['due_date'] < date('Y-m-d')) ? 'Delayed' : 'In Progress';
            }
        }

        $update = [
            'progress_percent' => $pct,
            'status'           => $newStatus,
        ];
        if ($newStatus === 'Completed' && ! $wasCompleted) {
            $update['completion_date'] = date('Y-m-d');
        }
        $this->milestones->update($milestoneId, $update);

        if ($newStatus === 'Completed' && ! $wasCompleted) {
            $project = $db->table('tm_projects')->where('id', (int) $milestone['project_id'])->get()->getRowArray();
            if ($project && ! empty($project['manager_id'])) {
                $this->notifications->notifyUser(
                    (int) $project['manager_id'],
                    'Milestone Completed: ' . $milestone['milestone_code'],
                    'Milestone "' . $milestone['name'] . '" reached 100% completion.',
                    '/projects/' . (int) $milestone['project_id'],
                    'success',
                    'mls-done-' . $milestoneId
                );
            }
            $this->automation->dispatch('milestone_completed', $tenantId, [
                'id'           => 0,
                'project_id'   => (int) $milestone['project_id'],
                'milestone_id' => $milestoneId,
                'status'       => 'Completed',
            ], $actorUserId);
        }

        return $pct;
    }
}
