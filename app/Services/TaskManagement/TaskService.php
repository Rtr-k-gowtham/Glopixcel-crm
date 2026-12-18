<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use App\Models\TaskManagement\TaskModel;
use Config\Database;
use Config\TaskManagement as TmConfig;

class TaskService
{
    public function __construct(
        private readonly TaskModel $tasks = new TaskModel(),
        private readonly SequenceService $sequences = new SequenceService(),
        private readonly AuditService $audit = new AuditService(),
        private readonly NotificationService $notifications = new NotificationService(),
        private readonly AutomationService $automation = new AutomationService(),
        private readonly DependencyService $dependencies = new DependencyService(),
        private readonly MilestoneService $milestoneService = new MilestoneService(),
        private readonly ProjectService $projectService = new ProjectService()
    ) {
    }

    public function canUserAccessTask(int $tenantId, array $task, int $userId, bool $canViewAll = false): bool
    {
        if ((int) ($task['tenant_id'] ?? 0) !== $tenantId) {
            return false;
        }
        if ($canViewAll) {
            return true;
        }
        if (
            (int) ($task['primary_assignee_id'] ?? 0) === $userId
            || (int) ($task['owner_id'] ?? 0) === $userId
            || (int) ($task['assigned_by'] ?? 0) === $userId
            || (int) ($task['reviewer_id'] ?? 0) === $userId
            || (int) ($task['created_by'] ?? 0) === $userId
        ) {
            return true;
        }

        $db = Database::connect();
        $isAssignee = $db->table('tm_task_assignees')->where('task_id', (int) $task['id'])->where('user_id', $userId)->countAllResults() > 0;
        if ($isAssignee) {
            return true;
        }

        $isWatcher = $db->table('tm_task_watchers')->where('task_id', (int) $task['id'])->where('user_id', $userId)->countAllResults() > 0;
        if ($isWatcher) {
            return true;
        }

        if (! empty($task['project_id'])) {
            $isMember = $db->table('tm_project_members')->where('project_id', (int) $task['project_id'])->where('user_id', $userId)->countAllResults() > 0;
            if ($isMember) {
                return true;
            }
        }

        return ($task['visibility'] ?? 'Team') === 'Public';
    }

    public function createTask(int $tenantId, array $data, int $userId): array
    {
        $db = Database::connect();
        $projectId   = ! empty($data['project_id']) ? (int) $data['project_id'] : null;
        $milestoneId = ! empty($data['milestone_id']) ? (int) $data['milestone_id'] : null;
        $parentId    = ! empty($data['parent_task_id']) ? (int) $data['parent_task_id'] : null;

        if ($projectId !== null) {
            $proj = $db->table('tm_projects')->where('id', $projectId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
            if (! $proj) {
                return ['ok' => false, 'message' => 'Selected project does not exist in your company.'];
            }
        }

        if ($milestoneId !== null) {
            $mls = $db->table('tm_milestones')->where('id', $milestoneId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
            if (! $mls) {
                return ['ok' => false, 'message' => 'Selected milestone does not exist.'];
            }
            if ($projectId !== null && (int) $mls['project_id'] !== $projectId) {
                return ['ok' => false, 'message' => 'Selected milestone does not belong to the chosen project.'];
            }
            $projectId ??= (int) $mls['project_id'];
        }

        if ($parentId !== null) {
            $parent = $db->table('tm_tasks')->where('id', $parentId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
            if (! $parent) {
                return ['ok' => false, 'message' => 'Parent task not found.'];
            }
            $projectId ??= ! empty($parent['project_id']) ? (int) $parent['project_id'] : null;
        }

        // Validate linked CRM entity if specified
        $crmType = ! empty($data['crm_entity_type']) ? strtolower(trim((string) $data['crm_entity_type'])) : null;
        $crmId   = ! empty($data['crm_entity_id']) ? (int) $data['crm_entity_id'] : null;
        if ($crmType === 'lead' && $crmId !== null) {
            $lead = $db->table('leads')->where('id', $crmId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
            if (! $lead) {
                return ['ok' => false, 'message' => 'Referenced CRM lead was not found.'];
            }
        } elseif ($crmType === 'deal' && $crmId !== null) {
            $deal = $db->table('deals')->where('id', $crmId)->where('deleted_at', null)->get()->getRowArray();
            if (! $deal) {
                return ['ok' => false, 'message' => 'Referenced CRM deal was not found.'];
            }
        } elseif ($crmType === 'client' && $crmId !== null) {
            $client = $db->table('clients')->where('id', $crmId)->where('tenant_id', $tenantId)->where('deleted_at', null)->get()->getRowArray();
            if (! $client) {
                return ['ok' => false, 'message' => 'Referenced CRM client was not found.'];
            }
        }

        $primaryAssignee = ! empty($data['primary_assignee_id']) ? (int) $data['primary_assignee_id'] : null;
        $rawPublishAt    = ! empty($data['scheduled_publish_at']) ? strtotime((string) $data['scheduled_publish_at']) : false;
        $publishAt       = $rawPublishAt !== false ? date('Y-m-d H:i:s', $rawPublishAt) : null;
        $isFuture        = $publishAt !== null && strtotime($publishAt) > time();

        $defaultStatus = $isFuture ? 'Scheduled' : ($primaryAssignee !== null ? 'Assigned' : 'Draft');
        $status        = ! empty($data['status']) ? (string) $data['status'] : $defaultStatus;
        if ($isFuture && $status === 'Assigned') {
            $status = 'Scheduled';
        }

        $now = date('Y-m-d H:i:s');
        $db->transStart();

        $code = $this->sequences->nextCode('TSK', $tenantId);
        $insert = [
            'tenant_id'            => $tenantId,
            'task_code'            => $code,
            'title'                => trim((string) ($data['title'] ?? '')),
            'description'          => $data['description'] ?? null,
            'task_type'            => $data['task_type'] ?? ($milestoneId ? 'Milestone Task' : ($projectId ? 'Project Task' : 'Independent Task')),
            'company_id'           => ! empty($data['company_id']) ? (int) $data['company_id'] : null,
            'branch_id'            => ! empty($data['branch_id']) ? (int) $data['branch_id'] : null,
            'department_id'        => ! empty($data['department_id']) ? (int) $data['department_id'] : null,
            'project_id'           => $projectId,
            'milestone_id'         => $milestoneId,
            'parent_task_id'       => $parentId,
            'crm_entity_type'      => $crmType,
            'crm_entity_id'        => $crmId,
            'primary_assignee_id'  => $primaryAssignee,
            'owner_id'             => ! empty($data['owner_id']) ? (int) $data['owner_id'] : $userId,
            'assigned_by'          => $primaryAssignee !== null ? $userId : null,
            'reviewer_id'          => ! empty($data['reviewer_id']) ? (int) $data['reviewer_id'] : $userId,
            'priority'             => $data['priority'] ?? 'Medium',
            'status'               => $status,
            'schedule_state'       => $isFuture ? 'Future Scheduled' : 'Immediate',
            'planned_start_date'   => ! empty($data['planned_start_date']) ? $data['planned_start_date'] : date('Y-m-d'),
            'planned_start_time'   => ! empty($data['planned_start_time']) ? $data['planned_start_time'] : '09:30',
            'due_date'             => ! empty($data['due_date']) ? $data['due_date'] : null,
            'due_time'             => ! empty($data['due_time']) ? $data['due_time'] : '18:30',
            'scheduled_publish_at' => $publishAt,
            'activated_at'         => $isFuture ? null : $now,
            'estimated_hours'      => (float) ($data['estimated_hours'] ?? 0),
            'actual_hours'         => 0.0,
            'progress_percent'     => (int) ($data['progress_percent'] ?? 0),
            'approval_required'    => ! empty($data['approval_required']) ? 1 : 0,
            'is_billable'          => isset($data['is_billable']) ? ((int) (bool) $data['is_billable']) : 1,
            'visibility'           => $data['visibility'] ?? 'Team',
            'is_template'          => ! empty($data['is_template']) ? 1 : 0,
            'recurrence_rule_id'   => ! empty($data['recurrence_rule_id']) ? (int) $data['recurrence_rule_id'] : null,
            'reminder_config_json' => ! empty($data['reminder_config']) ? json_encode($data['reminder_config']) : null,
            'created_by'           => $userId,
        ];

        $this->tasks->insert($insert);
        $taskId = (int) $this->tasks->getInsertID();

        // Assignees
        $allAssignees = array_values(array_unique(array_filter(array_map('intval', array_merge(
            $primaryAssignee !== null ? [$primaryAssignee] : [],
            (array) ($data['assignee_ids'] ?? [])
        )))));
        foreach ($allAssignees as $uid) {
            $db->table('tm_task_assignees')->insert([
                'tenant_id'   => $tenantId,
                'task_id'     => $taskId,
                'user_id'     => $uid,
                'role'        => $uid === $primaryAssignee ? 'Primary' : 'Assignee',
                'assigned_by' => $userId,
                'created_at'  => $now,
            ]);
        }

        // Watchers
        foreach (array_unique(array_filter(array_map('intval', (array) ($data['watcher_ids'] ?? [])))) as $wid) {
            $db->table('tm_task_watchers')->insert([
                'tenant_id'  => $tenantId,
                'task_id'    => $taskId,
                'user_id'    => $wid,
                'created_at' => $now,
            ]);
        }

        // Checklists
        foreach ((array) ($data['checklist'] ?? []) as $idx => $cItem) {
            $title = is_array($cItem) ? trim((string) ($cItem['title'] ?? '')) : trim((string) $cItem);
            if ($title === '') {
                continue;
            }
            $db->table('tm_task_checklists')->insert([
                'tenant_id'  => $tenantId,
                'task_id'    => $taskId,
                'title'      => $title,
                'sort_order' => $idx + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Tags
        if (! empty($data['tags'])) {
            $this->syncTags($tenantId, $taskId, (array) $data['tags']);
        }

        $this->audit->logStatusTransition($tenantId, $taskId, null, $status, $userId, 'Task created');
        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            $projectId,
            $milestoneId,
            $userId,
            'task_created',
            "Created task {$code}: {$insert['title']}",
            ['status' => $status],
            $crmType,
            $crmId
        );

        $db->transComplete();

        if (! $isFuture) {
            foreach ($allAssignees as $uid) {
                $this->notifications->notifyUser(
                    $uid,
                    'New Task Assigned: ' . $code,
                    $insert['title'],
                    '/tasks/' . $taskId,
                    'info',
                    null,
                    $tenantId,
                    $taskId,
                    'assignment'
                );
            }
        }

        if ($milestoneId !== null) {
            $this->milestoneService->recalculateProgress($tenantId, $milestoneId, $userId);
        }
        if ($projectId !== null) {
            $this->projectService->recalculateProgress($tenantId, $projectId);
        }

        $task = $this->tasks->find($taskId);
        if ($task) {
            $this->automation->dispatch('task_created', $tenantId, $task, $userId);
        }

        return ['ok' => true, 'id' => $taskId, 'task' => $task];
    }

    public function updateTask(int $tenantId, int $taskId, array $data, int $userId): array
    {
        $task = $this->tasks->where('tenant_id', $tenantId)->find($taskId);
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        $db = Database::connect();
        $projectId = array_key_exists('project_id', $data) ? (! empty($data['project_id']) ? (int) $data['project_id'] : null) : ($task['project_id'] !== null ? (int) $task['project_id'] : null);
        $milestoneId = array_key_exists('milestone_id', $data) ? (! empty($data['milestone_id']) ? (int) $data['milestone_id'] : null) : ($task['milestone_id'] !== null ? (int) $task['milestone_id'] : null);

        if ($milestoneId !== null && $projectId !== null) {
            $mls = $db->table('tm_milestones')->where('id', $milestoneId)->where('tenant_id', $tenantId)->get()->getRowArray();
            if (! $mls || (int) $mls['project_id'] !== $projectId) {
                return ['ok' => false, 'message' => 'Milestone does not belong to selected project.'];
            }
        }

        if (isset($data['parent_task_id']) && ! empty($data['parent_task_id'])) {
            $newParent = (int) $data['parent_task_id'];
            if ($newParent === $taskId || $this->isDescendant($tenantId, $taskId, $newParent)) {
                return ['ok' => false, 'message' => 'Invalid parent task: circular hierarchy detected.'];
            }
        }

        $allowed = [
            'title', 'description', 'task_type', 'company_id', 'branch_id', 'department_id',
            'project_id', 'milestone_id', 'parent_task_id', 'primary_assignee_id', 'owner_id',
            'reviewer_id', 'priority', 'planned_start_date', 'planned_start_time',
            'due_date', 'due_time', 'estimated_hours', 'progress_percent',
            'approval_required', 'is_billable', 'visibility', 'is_archived',
        ];
        $update = ['updated_by' => $userId];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $update[$f] = $data[$f] === '' ? null : $data[$f];
            }
        }

        $this->tasks->update($taskId, $update);

        if (isset($data['tags']) && is_array($data['tags'])) {
            $this->syncTags($tenantId, $taskId, $data['tags']);
        }

        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            $projectId,
            $milestoneId,
            $userId,
            'task_updated',
            "Updated task {$task['task_code']}",
            [],
            $task['crm_entity_type'] ?? null,
            ! empty($task['crm_entity_id']) ? (int) $task['crm_entity_id'] : null
        );

        if ($milestoneId !== null) {
            $this->milestoneService->recalculateProgress($tenantId, $milestoneId, $userId);
        }
        if ($projectId !== null) {
            $this->projectService->recalculateProgress($tenantId, $projectId);
        }

        return ['ok' => true, 'task' => $this->tasks->find($taskId)];
    }

    public function changeStatus(
        int $tenantId,
        int $taskId,
        string $targetStatus,
        int $userId,
        ?string $reason = null,
        ?string $comments = null,
        bool $canApprove = false
    ): array {
        $task = $this->tasks->where('tenant_id', $tenantId)->find($taskId);
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        $cfg = config(TmConfig::class);
        if (! in_array($targetStatus, $cfg->statuses, true)) {
            return ['ok' => false, 'message' => 'Unsupported task status: ' . $targetStatus];
        }

        $currentStatus = (string) $task['status'];
        if ($currentStatus === $targetStatus) {
            return ['ok' => true, 'task' => $task];
        }

        $allowedNext = $cfg->allowedTransitions[$currentStatus] ?? $cfg->statuses;
        if (! in_array($targetStatus, $allowedNext, true)) {
            return ['ok' => false, 'message' => "Transition from '{$currentStatus}' to '{$targetStatus}' is not allowed."];
        }

        if (in_array($targetStatus, $cfg->reasonRequiredStatuses, true) && trim((string) $reason) === '') {
            return ['ok' => false, 'message' => "A reason is mandatory when moving a task to '{$targetStatus}'."];
        }

        if ((int) $task['approval_required'] === 1 && $targetStatus === 'Completed' && ! $canApprove && $currentStatus !== 'Approved') {
            return ['ok' => false, 'message' => 'This task requires manager approval. Please submit for review instead.'];
        }

        // Dependency blocking check
        $blockers = $this->dependencies->checkBlockingDependencies($tenantId, $taskId, $targetStatus);
        if ($blockers !== []) {
            return [
                'ok'      => false,
                'message' => 'Transition blocked by incomplete dependency: ' . implode(', ', array_column($blockers, 'pred_code')),
            ];
        }

        $now = date('Y-m-d H:i:s');
        $update = [
            'status'     => $targetStatus,
            'updated_by' => $userId,
        ];
        if ($targetStatus === 'Completed' || $targetStatus === 'Approved') {
            $update['progress_percent'] = 100;
            $update['completed_at']     = $now;
        } elseif ($targetStatus === 'Reopened') {
            $update['completed_at'] = null;
        }

        $this->tasks->update($taskId, $update);
        $this->audit->logStatusTransition($tenantId, $taskId, $currentStatus, $targetStatus, $userId, $reason, $comments);
        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            ! empty($task['project_id']) ? (int) $task['project_id'] : null,
            ! empty($task['milestone_id']) ? (int) $task['milestone_id'] : null,
            $userId,
            'status_changed',
            "Task {$task['task_code']} changed from {$currentStatus} to {$targetStatus}",
            ['reason' => $reason],
            $task['crm_entity_type'] ?? null,
            ! empty($task['crm_entity_id']) ? (int) $task['crm_entity_id'] : null
        );

        if (! empty($task['milestone_id'])) {
            $this->milestoneService->recalculateProgress($tenantId, (int) $task['milestone_id'], $userId);
        }
        if (! empty($task['project_id'])) {
            $this->projectService->recalculateProgress($tenantId, (int) $task['project_id']);
        }
        if (! empty($task['parent_task_id'])) {
            $this->recalculateParentTaskProgress($tenantId, (int) $task['parent_task_id']);
        }

        $updatedTask = $this->tasks->find($taskId);
        if ($updatedTask) {
            $this->automation->dispatch('status_changed', $tenantId, $updatedTask, $userId);
            if ($targetStatus === 'Completed') {
                $this->automation->dispatch('task_completed', $tenantId, $updatedTask, $userId);
            }
        }

        return ['ok' => true, 'task' => $updatedTask];
    }

    public function softDelete(int $tenantId, int $taskId, int $userId): bool
    {
        $task = $this->tasks->where('tenant_id', $tenantId)->find($taskId);
        if (! $task) {
            return false;
        }
        $this->tasks->delete($taskId);
        $this->audit->logTaskActivity($tenantId, $taskId, ! empty($task['project_id']) ? (int) $task['project_id'] : null, null, $userId, 'task_deleted', "Archived/deleted task {$task['task_code']}");
        return true;
    }

    public function duplicateTask(int $tenantId, int $sourceTaskId, int $userId): array
    {
        $src = $this->tasks->where('tenant_id', $tenantId)->find($sourceTaskId);
        if (! $src) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }
        $payload = $src;
        unset($payload['id'], $payload['task_code'], $payload['created_at'], $payload['updated_at'], $payload['deleted_at'], $payload['completed_at']);
        $payload['title'] = $src['title'] . ' (Copy)';
        $payload['status'] = ! empty($src['primary_assignee_id']) ? 'Assigned' : 'Draft';
        $payload['progress_percent'] = 0;

        $checklists = Database::connect()->table('tm_task_checklists')->where('task_id', $sourceTaskId)->orderBy('sort_order', 'ASC')->get()->getResultArray();
        $payload['checklist'] = array_column($checklists, 'title');

        return $this->createTask($tenantId, $payload, $userId);
    }

    public function addChecklistItem(int $tenantId, int $taskId, string $title, ?int $responsibleId = null): array
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');
        $max = $db->table('tm_task_checklists')->selectMax('sort_order', 'm')->where('task_id', $taskId)->get()->getRowArray();
        $db->table('tm_task_checklists')->insert([
            'tenant_id'           => $tenantId,
            'task_id'             => $taskId,
            'title'               => trim($title),
            'is_completed'        => 0,
            'responsible_user_id' => $responsibleId,
            'sort_order'          => ((int) ($max['m'] ?? 0)) + 1,
            'created_at'          => $now,
            'updated_at'          => $now,
        ]);
        return ['ok' => true, 'id' => (int) $db->insertID()];
    }

    public function toggleChecklistItem(int $tenantId, int $taskId, int $itemId, bool $completed, int $userId): array
    {
        $db = Database::connect();
        $now = date('Y-m-d H:i:s');
        $db->table('tm_task_checklists')
            ->where('id', $itemId)
            ->where('task_id', $taskId)
            ->where('tenant_id', $tenantId)
            ->update([
                'is_completed' => $completed ? 1 : 0,
                'completed_by' => $completed ? $userId : null,
                'completed_at' => $completed ? $now : null,
                'updated_at'   => $now,
            ]);

        // Optionally reflect checklist ratio if task progress wasn't 100
        $items = $db->table('tm_task_checklists')->where('task_id', $taskId)->get()->getResultArray();
        if ($items !== []) {
            $done = count(array_filter($items, static fn (array $r): bool => (int) $r['is_completed'] === 1));
            $pct = (int) round(($done / count($items)) * 100);
            $this->tasks->update($taskId, ['progress_percent' => $pct, 'updated_by' => $userId]);
        }

        return ['ok' => true];
    }

    public function addComment(int $tenantId, int $taskId, int $userId, string $body, ?int $parentCommentId = null, array $mentionUserIds = []): array
    {
        $db = Database::connect();
        $task = $this->tasks->where('tenant_id', $tenantId)->find($taskId);
        if (! $task) {
            return ['ok' => false, 'message' => 'Task not found.'];
        }

        $now = date('Y-m-d H:i:s');
        $db->table('tm_task_comments')->insert([
            'tenant_id'         => $tenantId,
            'task_id'           => $taskId,
            'parent_comment_id' => $parentCommentId,
            'user_id'           => $userId,
            'body'              => trim($body),
            'mentions_json'     => $mentionUserIds !== [] ? json_encode(array_values(array_unique(array_map('intval', $mentionUserIds)))) : null,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
        $id = (int) $db->insertID();

        foreach (array_unique(array_filter(array_map('intval', $mentionUserIds))) as $uid) {
            if ($uid !== $userId) {
                $this->notifications->notifyUser(
                    $uid,
                    'Mentioned on ' . $task['task_code'],
                    mb_substr(trim($body), 0, 140),
                    '/tasks/' . $taskId,
                    'info',
                    null,
                    $tenantId,
                    $taskId,
                    'mention'
                );
            }
        }

        $this->audit->logTaskActivity(
            $tenantId,
            $taskId,
            ! empty($task['project_id']) ? (int) $task['project_id'] : null,
            null,
            $userId,
            'comment_added',
            "Commented on {$task['task_code']}",
            [],
            $task['crm_entity_type'] ?? null,
            ! empty($task['crm_entity_id']) ? (int) $task['crm_entity_id'] : null
        );

        return ['ok' => true, 'id' => $id];
    }

    public function bulkAction(int $tenantId, array $taskIds, string $action, array $payload, int $userId, bool $canViewAll = false, bool $canApprove = false): array
    {
        $processed = 0;
        $errors = [];

        foreach (array_unique(array_map('intval', $taskIds)) as $tid) {
            if ($tid <= 0) {
                continue;
            }
            $task = $this->tasks->where('tenant_id', $tenantId)->find($tid);
            if (! $task || ! $this->canUserAccessTask($tenantId, $task, $userId, $canViewAll)) {
                $errors[] = "Task #{$tid}: Access denied or not found.";
                continue;
            }

            if ($action === 'status' && ! empty($payload['status'])) {
                $res = $this->changeStatus($tenantId, $tid, (string) $payload['status'], $userId, $payload['reason'] ?? 'Bulk update', null, $canApprove);
                if (! $res['ok']) {
                    $errors[] = "{$task['task_code']}: {$res['message']}";
                } else {
                    $processed++;
                }
            } elseif ($action === 'priority' && ! empty($payload['priority'])) {
                $this->tasks->update($tid, ['priority' => (string) $payload['priority'], 'updated_by' => $userId]);
                $processed++;
            } elseif ($action === 'archive') {
                $this->tasks->update($tid, ['is_archived' => 1, 'updated_by' => $userId]);
                $processed++;
            } elseif ($action === 'assign' && ! empty($payload['assignee_id'])) {
                $assigner = new AssignmentService();
                $res = $assigner->assign($tenantId, $tid, (int) $payload['assignee_id'], [], $userId, $payload['reason'] ?? 'Bulk assignment');
                if ($res['ok']) {
                    $processed++;
                } else {
                    $errors[] = "{$task['task_code']}: {$res['message']}";
                }
            } elseif ($action === 'project') {
                $this->tasks->update($tid, ['project_id' => ! empty($payload['project_id']) ? (int) $payload['project_id'] : null, 'updated_by' => $userId]);
                $processed++;
            }
        }

        return ['ok' => true, 'processed' => $processed, 'errors' => $errors];
    }

    public function queryTasks(int $tenantId, int $userId, bool $canViewAll, array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $db = Database::connect();
        $today = date('Y-m-d');

        $builder = $db->table('tm_tasks t')
            ->select('t.*, p.name as project_name, p.project_code, m.name as milestone_name, d.name as department_name, u.full_name as assignee_name, ob.full_name as owner_name')
            ->join('tm_projects p', 'p.id = t.project_id', 'left')
            ->join('tm_milestones m', 'm.id = t.milestone_id', 'left')
            ->join('tm_departments d', 'd.id = t.department_id', 'left')
            ->join('users u', 'u.id = t.primary_assignee_id', 'left')
            ->join('users ob', 'ob.id = t.owner_id', 'left')
            ->where('t.tenant_id', $tenantId)
            ->where('t.deleted_at', null)
            ->where('t.is_template', 0);

        if (empty($filters['include_archived'])) {
            $builder->where('t.is_archived', 0);
        } else {
            $builder->where('t.is_archived', 1);
        }

        if (! $canViewAll) {
            $assigneeTbl = $db->prefixTable('tm_task_assignees');
            $watcherTbl  = $db->prefixTable('tm_task_watchers');
            $builder->groupStart()
                ->where('t.primary_assignee_id', $userId)
                ->orWhere('t.owner_id', $userId)
                ->orWhere('t.assigned_by', $userId)
                ->orWhere('t.reviewer_id', $userId)
                ->orWhere('t.created_by', $userId)
                ->orWhere("t.id IN (SELECT task_id FROM {$assigneeTbl} WHERE user_id = " . (int) $userId . ')')
                ->orWhere("t.id IN (SELECT task_id FROM {$watcherTbl} WHERE user_id = " . (int) $userId . ')')
                ->groupEnd();
        }

        if (! empty($filters['project_id'])) {
            $builder->where('t.project_id', (int) $filters['project_id']);
        }
        if (! empty($filters['milestone_id'])) {
            $builder->where('t.milestone_id', (int) $filters['milestone_id']);
        }
        if (! empty($filters['department_id'])) {
            $builder->where('t.department_id', (int) $filters['department_id']);
        }
        if (! empty($filters['task_type'])) {
            $builder->where('t.task_type', $filters['task_type']);
        }
        if (! empty($filters['independent_only'])) {
            $builder->where('t.project_id', null);
        }
        if (! empty($filters['unassigned_only'])) {
            $builder->where('t.primary_assignee_id', null);
        }
        if (! empty($filters['statuses']) && is_array($filters['statuses'])) {
            $builder->whereIn('t.status', $filters['statuses']);
        } elseif (! empty($filters['status'])) {
            $builder->where('t.status', $filters['status']);
        }
        if (! empty($filters['priorities']) && is_array($filters['priorities'])) {
            $builder->whereIn('t.priority', $filters['priorities']);
        } elseif (! empty($filters['priority'])) {
            $builder->where('t.priority', $filters['priority']);
        }
        if (! empty($filters['assignee_id'])) {
            $builder->where('t.primary_assignee_id', (int) $filters['assignee_id']);
        }
        if (! empty($filters['overdue_only'])) {
            $builder->where('t.due_date <', $today)->whereNotIn('t.status', ['Completed', 'Cancelled']);
        }
        if (! empty($filters['crm_entity_type']) && ! empty($filters['crm_entity_id'])) {
            $builder->where('t.crm_entity_type', $filters['crm_entity_type'])
                ->where('t.crm_entity_id', (int) $filters['crm_entity_id']);
        }
        if (! empty($filters['workspace_tab'])) {
            switch ($filters['workspace_tab']) {
                case 'today':
                    $builder->where('t.primary_assignee_id', $userId)->where('t.due_date', $today)->whereNotIn('t.status', ['Completed', 'Cancelled']);
                    break;
                case 'upcoming':
                    $builder->where('t.primary_assignee_id', $userId)->where('t.due_date >', $today)->whereNotIn('t.status', ['Completed', 'Cancelled']);
                    break;
                case 'overdue':
                    $builder->where('t.primary_assignee_id', $userId)->where('t.due_date <', $today)->whereNotIn('t.status', ['Completed', 'Cancelled']);
                    break;
                case 'assigned_by_me':
                    $builder->where('t.assigned_by', $userId);
                    break;
                case 'following':
                    $watcherTbl = $db->prefixTable('tm_task_watchers');
                    $builder->where("t.id IN (SELECT task_id FROM {$watcherTbl} WHERE user_id = " . (int) $userId . ')');
                    break;
                case 'pending_review':
                    $builder->where('t.status', 'Submitted for Review');
                    break;
                case 'personal':
                    $builder->where('t.task_type', 'Personal Task')->where('t.created_by', $userId);
                    break;
                default:
                    $builder->where('t.primary_assignee_id', $userId);
            }
        }
        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $builder->groupStart()
                ->like('t.task_code', $s)
                ->orLike('t.title', $s)
                ->orLike('p.name', $s)
                ->orLike('u.full_name', $s)
                ->groupEnd();
        }

        $total = $builder->countAllResults(false);
        $rows = $builder->orderBy('t.due_date', 'ASC')
            ->orderBy('t.id', 'DESC')
            ->limit($limit, $offset)
            ->get()
            ->getResultArray();

        foreach ($rows as &$r) {
            $r['is_overdue'] = ! empty($r['due_date']) && $r['due_date'] < $today && ! in_array($r['status'], ['Completed', 'Cancelled'], true);
        }

        return ['total' => $total, 'rows' => $rows];
    }

    public function getTaskDetail(int $tenantId, int $taskId): ?array
    {
        $db = Database::connect();
        $task = $db->table('tm_tasks t')
            ->select('t.*, p.name as project_name, p.project_code, m.name as milestone_name, d.name as department_name, u.full_name as assignee_name, ob.full_name as owner_name, ab.full_name as assigned_by_name, rv.full_name as reviewer_name')
            ->join('tm_projects p', 'p.id = t.project_id', 'left')
            ->join('tm_milestones m', 'm.id = t.milestone_id', 'left')
            ->join('tm_departments d', 'd.id = t.department_id', 'left')
            ->join('users u', 'u.id = t.primary_assignee_id', 'left')
            ->join('users ob', 'ob.id = t.owner_id', 'left')
            ->join('users ab', 'ab.id = t.assigned_by', 'left')
            ->join('users rv', 'rv.id = t.reviewer_id', 'left')
            ->where('t.tenant_id', $tenantId)
            ->where('t.id', $taskId)
            ->where('t.deleted_at', null)
            ->get()
            ->getRowArray();

        if (! $task) {
            return null;
        }

        $today = date('Y-m-d');
        $task['is_overdue'] = ! empty($task['due_date']) && $task['due_date'] < $today && ! in_array($task['status'], ['Completed', 'Cancelled'], true);

        return [
            'task'          => $task,
            'assignees'     => $db->table('tm_task_assignees a')->select('a.*, u.full_name, u.username')->join('users u', 'u.id = a.user_id')->where('a.task_id', $taskId)->get()->getResultArray(),
            'watchers'      => $db->table('tm_task_watchers w')->select('w.*, u.full_name, u.username')->join('users u', 'u.id = w.user_id')->where('w.task_id', $taskId)->get()->getResultArray(),
            'subtasks'      => $db->table('tm_tasks t')->select('t.*, u.full_name as assignee_name')->join('users u', 'u.id = t.primary_assignee_id', 'left')->where('t.parent_task_id', $taskId)->where('t.deleted_at', null)->get()->getResultArray(),
            'checklists'    => $db->table('tm_task_checklists')->where('task_id', $taskId)->orderBy('sort_order', 'ASC')->get()->getResultArray(),
            'dependencies'  => $this->dependencies->getTaskDependencies($tenantId, $taskId),
            'comments'      => $db->table('tm_task_comments c')->select('c.*, u.full_name as user_name')->join('users u', 'u.id = c.user_id', 'left')->where('c.task_id', $taskId)->orderBy('c.created_at', 'DESC')->get()->getResultArray(),
            'attachments'   => $db->table('tm_task_attachments a')->select('a.*, u.full_name as uploaded_by_name')->join('users u', 'u.id = a.uploaded_by', 'left')->where('a.task_id', $taskId)->orderBy('a.created_at', 'DESC')->get()->getResultArray(),
            'time_entries'  => $db->table('tm_time_entries te')->select('te.*, u.full_name as user_name')->join('users u', 'u.id = te.user_id', 'left')->where('te.task_id', $taskId)->orderBy('te.work_date', 'DESC')->get()->getResultArray(),
            'approvals'     => $db->table('tm_task_approvals a')->select('a.*, u.full_name as submitted_by_name')->join('users u', 'u.id = a.submitted_by', 'left')->where('a.task_id', $taskId)->orderBy('a.id', 'DESC')->get()->getResultArray(),
            'status_history'=> $db->table('tm_task_status_history sh')->select('sh.*, u.full_name as changed_by_name')->join('users u', 'u.id = sh.changed_by', 'left')->where('sh.task_id', $taskId)->orderBy('sh.created_at', 'DESC')->get()->getResultArray(),
            'activities'    => $db->table('tm_task_activity_logs al')->select('al.*, u.full_name as user_name')->join('users u', 'u.id = al.user_id', 'left')->where('al.task_id', $taskId)->orderBy('al.created_at', 'DESC')->get()->getResultArray(),
            'tags'          => $db->table('tm_task_tags tt')->select('tg.*')->join('tm_tags tg', 'tg.id = tt.tag_id')->where('tt.task_id', $taskId)->get()->getResultArray(),
        ];
    }

    private function recalculateParentTaskProgress(int $tenantId, int $parentTaskId): void
    {
        $subs = $this->tasks->where('tenant_id', $tenantId)->where('parent_task_id', $parentTaskId)->findAll();
        if ($subs === []) {
            return;
        }
        $sum = 0.0;
        foreach ($subs as $s) {
            $sum += in_array($s['status'], ['Completed', 'Approved'], true) ? 100.0 : (float) $s['progress_percent'];
        }
        $this->tasks->update($parentTaskId, ['progress_percent' => (int) round($sum / count($subs))]);
    }

    private function syncTags(int $tenantId, int $taskId, array $tagNames): void
    {
        $db = Database::connect();
        $db->table('tm_task_tags')->where('task_id', $taskId)->delete();
        foreach (array_unique(array_filter(array_map('trim', $tagNames))) as $name) {
            $tag = $db->table('tm_tags')->where('tenant_id', $tenantId)->where('name', $name)->get()->getRowArray();
            if (! $tag) {
                $db->table('tm_tags')->insert(['tenant_id' => $tenantId, 'name' => $name, 'color' => '#9224CC']);
                $tagId = (int) $db->insertID();
            } else {
                $tagId = (int) $tag['id'];
            }
            $db->table('tm_task_tags')->insert(['task_id' => $taskId, 'tag_id' => $tagId]);
        }
    }

    private function isDescendant(int $tenantId, int $ancestorId, int $candidateChildId): bool
    {
        $visited = [];
        $stack = [$candidateChildId];
        $db = Database::connect();
        while ($stack !== []) {
            $curr = array_pop($stack);
            if ($curr === $ancestorId) {
                return true;
            }
            if (isset($visited[$curr])) {
                continue;
            }
            $visited[$curr] = true;
            $row = $db->table('tm_tasks')->select('parent_task_id')->where('tenant_id', $tenantId)->where('id', $curr)->get()->getRowArray();
            if ($row && ! empty($row['parent_task_id'])) {
                $stack[] = (int) $row['parent_task_id'];
            }
        }
        return false;
    }
}
