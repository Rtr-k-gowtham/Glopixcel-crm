<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use App\Models\TaskManagement\TaskApprovalModel;
use Config\Database;

class ApprovalService
{
    public function __construct(
        private readonly TaskApprovalModel $approvals = new TaskApprovalModel(),
        private readonly AuditService $audit = new AuditService(),
        private readonly NotificationService $notifications = new NotificationService(),
        private readonly MilestoneService $milestoneService = new MilestoneService(),
        private readonly ProjectService $projectService = new ProjectService()
    ) {
    }

    public function submitForApproval(int $tenantId, int $taskId, int $userId, array $data): array
    {
        $db = Database::connect();
        $task = $db->table('tm_tasks')->where('id', $taskId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        // Check dependencies before submission
        $depService = new DependencyService();
        $blockers = $depService->checkBlockingDependencies($tenantId, $taskId, 'Submitted for Review');
        if ($blockers !== []) {
            return ['ok' => false, 'message' => 'Blocked by predecessor task(s): ' . implode(', ', array_column($blockers, 'pred_code'))];
        }

        $now = date('Y-m-d H:i:s');
        $reviewers = array_values(array_unique(array_filter(array_map('intval', (array) ($data['reviewer_ids'] ?? [($task['reviewer_id'] ?? $task['owner_id'] ?? $task['assigned_by'] ?? $userId)])))));
        if ($reviewers === []) {
            $reviewers = [$userId];
        }

        $db->transStart();

        $this->approvals->insert([
            'tenant_id'        => $tenantId,
            'task_id'          => $taskId,
            'submitted_by'     => $userId,
            'current_level'    => 1,
            'status'           => 'Pending',
            'completion_notes' => $data['completion_notes'] ?? '',
            'actual_hours'     => (float) ($data['actual_hours'] ?? $task['actual_hours'] ?? 0),
            'submitted_at'     => $now,
        ]);
        $approvalId = (int) $this->approvals->getInsertID();

        foreach ($reviewers as $idx => $rid) {
            $db->table('tm_task_approval_steps')->insert([
                'tenant_id'   => $tenantId,
                'approval_id' => $approvalId,
                'step_order'  => $idx + 1,
                'reviewer_id' => $rid,
                'status'      => $idx === 0 ? 'Pending' : 'Queued',
                'created_at'  => $now,
            ]);
        }

        $db->table('tm_tasks')->where('id', $taskId)->update([
            'status'           => 'Submitted for Review',
            'progress_percent' => max(90, (int) $task['progress_percent']),
            'updated_by'       => $userId,
            'updated_at'       => $now,
        ]);

        $this->audit->logStatusTransition($tenantId, $taskId, $task['status'], 'Submitted for Review', $userId, 'Submitted for approval', $data['completion_notes'] ?? null);
        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            ! empty($task['project_id']) ? (int) $task['project_id'] : null,
            ! empty($task['milestone_id']) ? (int) $task['milestone_id'] : null,
            $userId,
            'task_submitted',
            "Task {$task['task_code']} submitted for review",
            ['approval_id' => $approvalId],
            $task['crm_entity_type'] ?? null,
            ! empty($task['crm_entity_id']) ? (int) $task['crm_entity_id'] : null
        );

        $db->transComplete();

        $this->notifications->notifyUser(
            $reviewers[0],
            'Approval Requested: ' . $task['task_code'],
            'Task "' . $task['title'] . '" was submitted for your approval.',
            '/tasks/' . $taskId,
            'warning',
            null,
            $tenantId,
            $taskId,
            'approval_request'
        );

        return ['ok' => true, 'approval_id' => $approvalId];
    }

    public function decide(int $tenantId, int $taskId, int $reviewerId, string $decision, ?string $comments = null): array
    {
        $db = Database::connect();
        $task = $db->table('tm_tasks')->where('id', $taskId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        $approval = $this->approvals
            ->where('tenant_id', $tenantId)
            ->where('task_id', $taskId)
            ->where('status', 'Pending')
            ->orderBy('id', 'DESC')
            ->first();

        if (! $approval) {
            return ['ok' => false, 'message' => 'No pending approval request for this task.'];
        }

        $decision = strtolower(trim($decision));
        if (in_array($decision, ['reject', 'rejected', 'changes', 'request_changes'], true) && trim((string) $comments) === '') {
            return ['ok' => false, 'message' => 'Feedback reason is mandatory when rejecting or requesting changes.'];
        }

        $now = date('Y-m-d H:i:s');
        $approvalId = (int) $approval['id'];
        $currentLevel = (int) $approval['current_level'];

        $step = $db->table('tm_task_approval_steps')
            ->where('approval_id', $approvalId)
            ->where('step_order', $currentLevel)
            ->get()
            ->getRowArray();

        $db->transStart();

        if ($decision === 'approve' || $decision === 'approved') {
            if ($step) {
                $db->table('tm_task_approval_steps')->where('id', (int) $step['id'])->update([
                    'status'      => 'Approved',
                    'reviewer_id' => $reviewerId,
                    'comments'    => $comments,
                    'decided_at'  => $now,
                ]);
            }

            // Check next step in multi-level workflow
            $nextStep = $db->table('tm_task_approval_steps')
                ->where('approval_id', $approvalId)
                ->where('step_order', $currentLevel + 1)
                ->get()
                ->getRowArray();

            if ($nextStep) {
                $db->table('tm_task_approval_steps')->where('id', (int) $nextStep['id'])->update(['status' => 'Pending']);
                $this->approvals->update($approvalId, ['current_level' => $currentLevel + 1]);
                $this->notifications->notifyUser(
                    (int) $nextStep['reviewer_id'],
                    'Level ' . ($currentLevel + 1) . ' Approval Needed: ' . $task['task_code'],
                    'Previous approval step cleared for "' . $task['title'] . '".',
                    '/tasks/' . $taskId,
                    'warning'
                );
            } else {
                $this->approvals->update($approvalId, ['status' => 'Approved', 'decided_at' => $now]);
                $db->table('tm_tasks')->where('id', $taskId)->update([
                    'status'           => 'Completed',
                    'progress_percent' => 100,
                    'completed_at'     => $now,
                    'updated_by'       => $reviewerId,
                    'updated_at'       => $now,
                ]);
                $this->audit->logStatusTransition($tenantId, $taskId, 'Submitted for Review', 'Completed', $reviewerId, 'Approved', $comments);
            }
        } else {
            $targetStatus = ($decision === 'changes' || $decision === 'request_changes') ? 'In Progress' : 'Rejected';
            if ($step) {
                $db->table('tm_task_approval_steps')->where('id', (int) $step['id'])->update([
                    'status'      => 'Rejected',
                    'reviewer_id' => $reviewerId,
                    'comments'    => $comments,
                    'decided_at'  => $now,
                ]);
            }
            $this->approvals->update($approvalId, ['status' => 'Rejected', 'decided_at' => $now]);
            $db->table('tm_tasks')->where('id', $taskId)->update([
                'status'     => $targetStatus,
                'updated_by' => $reviewerId,
                'updated_at' => $now,
            ]);
            $this->audit->logStatusTransition($tenantId, $taskId, 'Submitted for Review', $targetStatus, $reviewerId, $comments, $comments);
        }

        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            ! empty($task['project_id']) ? (int) $task['project_id'] : null,
            ! empty($task['milestone_id']) ? (int) $task['milestone_id'] : null,
            $reviewerId,
            'task_approval_' . $decision,
            "Task {$task['task_code']} approval decision: {$decision}",
            ['comments' => $comments],
            $task['crm_entity_type'] ?? null,
            ! empty($task['crm_entity_id']) ? (int) $task['crm_entity_id'] : null
        );

        $db->transComplete();

        if (! empty($task['milestone_id'])) {
            $this->milestoneService->recalculateProgress($tenantId, (int) $task['milestone_id'], $reviewerId);
        }
        if (! empty($task['project_id'])) {
            $this->projectService->recalculateProgress($tenantId, (int) $task['project_id']);
        }

        $this->notifications->notifyUser(
            (int) $approval['submitted_by'],
            'Approval Decision (' . ucfirst($decision) . '): ' . $task['task_code'],
            $comments ? $comments : 'Your task submission has been reviewed.',
            '/tasks/' . $taskId,
            ($decision === 'approve' || $decision === 'approved') ? 'success' : 'error'
        );

        return ['ok' => true, 'task' => $db->table('tm_tasks')->where('id', $taskId)->get()->getRowArray()];
    }

    public function listPendingApprovals(int $tenantId, ?int $reviewerId = null): array
    {
        $db = Database::connect();
        $builder = $db->table('tm_task_approvals a')
            ->select('a.*, t.task_code, t.title as task_title, t.priority, t.due_date, u.full_name as submitted_by_name, s.reviewer_id as current_reviewer_id, ru.full_name as reviewer_name')
            ->join('tm_tasks t', 't.id = a.task_id AND t.deleted_at IS NULL', 'inner')
            ->join('users u', 'u.id = a.submitted_by', 'left')
            ->join('tm_task_approval_steps s', 's.approval_id = a.id AND s.step_order = a.current_level', 'left')
            ->join('users ru', 'ru.id = s.reviewer_id', 'left')
            ->where('a.tenant_id', $tenantId)
            ->where('a.status', 'Pending');

        if ($reviewerId !== null) {
            $builder->where('s.reviewer_id', $reviewerId);
        }

        return $builder->orderBy('a.submitted_at', 'DESC')->get()->getResultArray();
    }

    public function requestExtension(int $tenantId, int $taskId, int $userId, string $requestedDueDate, string $reason): array
    {
        $db = Database::connect();
        $task = $db->table('tm_tasks')->where('id', $taskId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }
        $now = date('Y-m-d H:i:s');
        $db->table('tm_extension_requests')->insert([
            'tenant_id'          => $tenantId,
            'task_id'            => $taskId,
            'requested_by'       => $userId,
            'current_due_date'   => $task['due_date'],
            'requested_due_date' => $requestedDueDate,
            'reason'             => $reason,
            'status'             => 'Pending',
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);

        $targetManager = (int) ($task['owner_id'] ?? $task['assigned_by'] ?? 0);
        if ($targetManager > 0) {
            $this->notifications->notifyUser(
                $targetManager,
                'Deadline Extension Request: ' . $task['task_code'],
                "Requested due date {$requestedDueDate}: {$reason}",
                '/tasks/' . $taskId,
                'warning'
            );
        }

        return ['ok' => true, 'id' => (int) $db->insertID()];
    }
}
