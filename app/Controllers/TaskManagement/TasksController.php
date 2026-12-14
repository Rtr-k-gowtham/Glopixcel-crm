<?php

declare(strict_types=1);

namespace App\Controllers\TaskManagement;

use App\Services\TaskManagement\ApprovalService;
use App\Services\TaskManagement\AssignmentService;
use App\Services\TaskManagement\AuditService;
use App\Services\TaskManagement\DependencyService;
use App\Services\TaskManagement\RecurrenceService;
use App\Services\TaskManagement\SchedulingService;
use App\Services\TaskManagement\TaskImportService;
use App\Services\TaskManagement\TaskService;
use App\Services\TaskManagement\TimeTrackingService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class TasksController extends BaseTmController
{
    public function __construct(
        private readonly TaskService $tasks = new TaskService(),
        private readonly AssignmentService $assignments = new AssignmentService(),
        private readonly SchedulingService $scheduling = new SchedulingService(),
        private readonly DependencyService $dependencies = new DependencyService(),
        private readonly ApprovalService $approvals = new ApprovalService(),
        private readonly TimeTrackingService $timeTracking = new TimeTrackingService(),
        private readonly RecurrenceService $recurrence = new RecurrenceService(),
        private readonly TaskImportService $importer = new TaskImportService()
    ) {
    }

    public function index(): string|ResponseInterface
    {
        $filters = [
            'project_id'      => $this->request->getGet('project_id'),
            'milestone_id'    => $this->request->getGet('milestone_id'),
            'department_id'   => $this->request->getGet('department_id'),
            'task_type'       => $this->request->getGet('task_type'),
            'status'          => $this->request->getGet('status'),
            'priority'        => $this->request->getGet('priority'),
            'assignee_id'     => $this->request->getGet('assignee_id'),
            'overdue_only'    => $this->request->getGet('overdue'),
            'unassigned_only' => $this->request->getGet('unassigned'),
            'independent_only'=> $this->request->getGet('independent'),
            'crm_entity_type' => $this->request->getGet('crm_entity_type'),
            'crm_entity_id'   => $this->request->getGet('crm_entity_id'),
            'search'          => $this->request->getGet('search') ?: ($this->request->getGet('search')['value'] ?? null),
            'include_archived'=> $this->request->getGet('archived'),
        ];

        $limit = max(10, min(200, (int) ($this->request->getGet('length') ?: 50)));
        $offset = max(0, (int) ($this->request->getGet('start') ?: 0));

        $res = $this->tasks->queryTasks($this->tenantId(), $this->userId(), $this->canViewAll(), $filters, $limit, $offset);

        if ($this->wantsJson()) {
            return $this->response->setJSON([
                'success'         => true,
                'draw'            => (int) ($this->request->getGet('draw') ?: 1),
                'recordsTotal'    => $res['total'],
                'recordsFiltered' => $res['total'],
                'data'            => $res['rows'],
                'csrf_token'      => csrf_hash(),
            ]);
        }

        $viewMode = (string) ($this->request->getGet('view') ?: 'list');
        $savedViews = Database::connect()->table('tm_saved_views')
            ->where('tenant_id', $this->tenantId())
            ->groupStart()->where('user_id', $this->userId())->orWhere('is_shared', 1)->groupEnd()
            ->get()
            ->getResultArray();

        $viewFile = $viewMode === 'kanban' ? 'task_management/tasks/kanban' : 'task_management/tasks/index';

        return view($viewFile, array_merge($this->sharedLookups(), [
            'title'      => $viewMode === 'kanban' ? 'Task Board (Kanban)' : 'Task Management',
            'breadcrumbs'=> [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => $viewMode === 'kanban' ? 'Kanban' : 'Tasks']],
            'taskList'   => $res['rows'],
            'totalTasks' => $res['total'],
            'filters'    => $filters,
            'savedViews' => $savedViews,
            'viewMode'   => $viewMode,
        ]));
    }

    public function create(): ResponseInterface
    {
        $payload = $this->getPayload();
        if (empty(trim((string) ($payload['title'] ?? '')))) {
            return crm_json_error('Task title is required.', ['title' => 'Task title is required.'], 422);
        }

        $res = $this->tasks->createTask($this->tenantId(), $payload, $this->userId());
        if (! $res['ok']) {
            return crm_json_error($res['message'] ?? 'Could not create task.', [], 422);
        }

        return crm_json_success('Task created successfully.', $res['task'], 201);
    }

    public function show(int $id): string|ResponseInterface|RedirectResponse
    {
        $detail = $this->tasks->getTaskDetail($this->tenantId(), $id);
        if ($detail === null || ! $this->tasks->canUserAccessTask($this->tenantId(), $detail['task'], $this->userId(), $this->canViewAll())) {
            if ($this->wantsJson()) {
                return crm_json_error('Task not found or access denied.', [], 404);
            }
            return redirect()->to('/tasks')->with('error', 'Task not found or access denied.');
        }

        if ($this->wantsJson()) {
            return crm_json_success('Task loaded', $detail);
        }

        $activeTimer = $this->timeTracking->getActiveTimer($this->tenantId(), $this->userId());
        $allTasks = $this->tasks->queryTasks($this->tenantId(), $this->userId(), $this->canViewAll(), [], 100, 0)['rows'];

        return view('task_management/tasks/show', array_merge($this->sharedLookups(), [
            'title'       => $detail['task']['task_code'] . ' — ' . $detail['task']['title'],
            'breadcrumbs' => [
                ['label' => 'Task Management', 'url' => '/tm/dashboard'],
                ['label' => 'Tasks', 'url' => '/tasks'],
                ['label' => $detail['task']['task_code']],
            ],
            'detail'      => $detail,
            'activeTimer' => $activeTimer,
            'otherTasks'  => $allTasks,
        ]));
    }

    public function update(int $id): ResponseInterface
    {
        $detail = $this->tasks->getTaskDetail($this->tenantId(), $id);
        if ($detail === null || ! $this->tasks->canUserAccessTask($this->tenantId(), $detail['task'], $this->userId(), $this->canViewAll())) {
            return crm_json_error('Task not found or access denied.', [], 404);
        }

        $res = $this->tasks->updateTask($this->tenantId(), $id, $this->getPayload(), $this->userId());
        return $res['ok']
            ? crm_json_success('Task updated.', $res['task'])
            : crm_json_error($res['message'] ?? 'Failed to update task.', [], 422);
    }

    public function delete(int $id): ResponseInterface
    {
        $detail = $this->tasks->getTaskDetail($this->tenantId(), $id);
        if ($detail === null || ! $this->tasks->canUserAccessTask($this->tenantId(), $detail['task'], $this->userId(), $this->canViewAll())) {
            return crm_json_error('Task not found or access denied.', [], 404);
        }
        $this->tasks->softDelete($this->tenantId(), $id, $this->userId());
        return crm_json_success('Task deleted.');
    }

    public function duplicate(int $id): ResponseInterface
    {
        $res = $this->tasks->duplicateTask($this->tenantId(), $id, $this->userId());
        return $res['ok']
            ? crm_json_success('Task duplicated.', $res['task'], 201)
            : crm_json_error($res['message'] ?? 'Could not duplicate task.', [], 422);
    }

    public function assign(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $assigneeId = (int) ($payload['primary_assignee_id'] ?? $payload['user_id'] ?? 0);
        if ($assigneeId <= 0) {
            return crm_json_error('Assignee user ID is required.', [], 422);
        }
        $additional = (array) ($payload['additional_user_ids'] ?? []);
        $res = $this->assignments->assign($this->tenantId(), $id, $assigneeId, $additional, $this->userId(), $payload['reason'] ?? null, false);
        return $res['ok']
            ? crm_json_success('Task assigned.', $res['task'])
            : crm_json_error($res['message'] ?? 'Assignment failed.', [], 422);
    }

    public function reassign(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $assigneeId = (int) ($payload['primary_assignee_id'] ?? $payload['user_id'] ?? 0);
        if ($assigneeId <= 0) {
            return crm_json_error('Target assignee ID is required.', [], 422);
        }
        $res = $this->assignments->assign($this->tenantId(), $id, $assigneeId, (array) ($payload['additional_user_ids'] ?? []), $this->userId(), $payload['reason'] ?? 'Reassigned', ! empty($payload['is_delegation']));
        return $res['ok']
            ? crm_json_success('Task reassigned.', $res['task'])
            : crm_json_error($res['message'] ?? 'Reassignment failed.', [], 422);
    }

    public function acknowledge(int $id): ResponseInterface
    {
        $res = $this->assignments->acknowledge($this->tenantId(), $id, $this->userId());
        return $res['ok'] ? crm_json_success('Task acknowledged.', $res['task']) : crm_json_error($res['message'], [], 422);
    }

    public function changeStatus(int $id): ResponseInterface
    {
        $detail = $this->tasks->getTaskDetail($this->tenantId(), $id);
        if ($detail === null || ! $this->tasks->canUserAccessTask($this->tenantId(), $detail['task'], $this->userId(), $this->canViewAll())) {
            return crm_json_error('Task not found or access denied.', [], 404);
        }

        $payload = $this->getPayload();
        $status = trim((string) ($payload['status'] ?? ''));
        $res = $this->tasks->changeStatus(
            $this->tenantId(),
            $id,
            $status,
            $this->userId(),
            $payload['reason'] ?? null,
            $payload['comments'] ?? null,
            $this->canApprove()
        );
        return $res['ok']
            ? crm_json_success('Status updated.', $res['task'])
            : crm_json_error($res['message'] ?? 'Transition rejected.', [], 422);
    }

    public function schedule(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $user = crm_current_user();
        $allowOverride = $user !== null && ($user->can('tm.schedule') || $this->canViewAll());
        $res = $this->scheduling->scheduleTask($this->tenantId(), $id, $payload, $this->userId(), $allowOverride);
        if (! $res['ok']) {
            return crm_json_error($res['message'], ['conflicts' => $res['conflicts'] ?? []], 422);
        }
        return crm_json_success('Task scheduled.', ['task' => $res['task'], 'warnings' => $res['warnings']]);
    }

    public function addComment(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $body = trim((string) ($payload['body'] ?? ''));
        if ($body === '') {
            return crm_json_error('Comment cannot be empty.', [], 422);
        }
        $res = $this->tasks->addComment(
            $this->tenantId(),
            $id,
            $this->userId(),
            $body,
            ! empty($payload['parent_comment_id']) ? (int) $payload['parent_comment_id'] : null,
            (array) ($payload['mentions'] ?? [])
        );
        return $res['ok'] ? crm_json_success('Comment posted.', $res, 201) : crm_json_error($res['message'], [], 422);
    }

    public function uploadAttachment(int $id): ResponseInterface
    {
        $detail = $this->tasks->getTaskDetail($this->tenantId(), $id);
        if ($detail === null || ! $this->tasks->canUserAccessTask($this->tenantId(), $detail['task'], $this->userId(), $this->canViewAll())) {
            return crm_json_error('Task not found or access denied.', [], 404);
        }

        $file = $this->request->getFile('file');
        if (! $file || ! $file->isValid()) {
            return crm_json_error('Valid file is required.', [], 422);
        }

        $allowedExt = ['pdf', 'png', 'jpg', 'jpeg', 'docx', 'xlsx', 'csv', 'txt', 'zip'];
        $ext = strtolower($file->getClientExtension());
        if (! in_array($ext, $allowedExt, true)) {
            return crm_json_error('Unsupported file type: .' . $ext, [], 422);
        }
        if ($file->getSizeByUnit('mb') > 15) {
            return crm_json_error('File exceeds 15 MB limit.', [], 422);
        }

        $targetDir = WRITEPATH . 'uploads/tm/' . $this->tenantId() . '/' . $id;
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0775, true);
        }
        $newName = $file->getRandomName();
        $file->move($targetDir, $newName);

        $db = Database::connect();
        $db->table('tm_task_attachments')->insert([
            'tenant_id'       => $this->tenantId(),
            'task_id'         => $id,
            'project_id'      => $detail['task']['project_id'],
            'file_name'       => $file->getClientName(),
            'stored_path'     => 'uploads/tm/' . $this->tenantId() . '/' . $id . '/' . $newName,
            'mime_type'       => $file->getClientMimeType(),
            'file_size'       => $file->getSize(),
            'attachment_type' => $this->request->getPost('attachment_type') ?: 'General',
            'uploaded_by'     => $this->userId(),
            'created_at'      => date('Y-m-d H:i:s'),
        ]);

        (new AuditService())->logTaskActivity($this->tenantId(), $id, ! empty($detail['task']['project_id']) ? (int) $detail['task']['project_id'] : null, null, $this->userId(), 'attachment_uploaded', 'Uploaded ' . $file->getClientName());

        return crm_json_success('File uploaded.', ['id' => (int) $db->insertID(), 'file_name' => $file->getClientName()], 201);
    }

    public function downloadAttachment(int $taskId, int $attId): ResponseInterface
    {
        $detail = $this->tasks->getTaskDetail($this->tenantId(), $taskId);
        if ($detail === null || ! $this->tasks->canUserAccessTask($this->tenantId(), $detail['task'], $this->userId(), $this->canViewAll())) {
            return $this->response->setStatusCode(403)->setBody('Forbidden');
        }
        $att = Database::connect()->table('tm_task_attachments')
            ->where('id', $attId)
            ->where('task_id', $taskId)
            ->where('tenant_id', $this->tenantId())
            ->get()
            ->getRowArray();

        if (! $att) {
            return $this->response->setStatusCode(404)->setBody('Not found');
        }

        $fullPath = WRITEPATH . $att['stored_path'];
        if (! is_file($fullPath)) {
            return $this->response->setStatusCode(404)->setBody('File missing');
        }

        return $this->response->download($fullPath, null)->setFileName($att['file_name']);
    }

    public function addChecklist(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        if (empty(trim((string) ($payload['title'] ?? '')))) {
            return crm_json_error('Checklist item title required.', [], 422);
        }
        $res = $this->tasks->addChecklistItem($this->tenantId(), $id, (string) $payload['title']);
        return crm_json_success('Checklist item added.', $res, 201);
    }

    public function toggleChecklist(int $id, int $itemId): ResponseInterface
    {
        $payload = $this->getPayload();
        $this->tasks->toggleChecklistItem($this->tenantId(), $id, $itemId, ! empty($payload['is_completed']), $this->userId());
        return crm_json_success('Checklist updated.');
    }

    public function addDependency(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $predId = (int) ($payload['depends_on_task_id'] ?? 0);
        $res = $this->dependencies->addDependency(
            $this->tenantId(),
            $id,
            $predId,
            (string) ($payload['dependency_type'] ?? 'FS'),
            (int) ($payload['lag_hours'] ?? 0),
            $this->userId()
        );
        return $res['ok'] ? crm_json_success($res['message'], $res, 201) : crm_json_error($res['message'], [], 422);
    }

    public function removeDependency(int $id, int $depId): ResponseInterface
    {
        $ok = $this->dependencies->removeDependency($this->tenantId(), $id, $depId);
        return $ok ? crm_json_success('Dependency removed.') : crm_json_error('Dependency not found.', [], 404);
    }

    public function submit(int $id): ResponseInterface
    {
        $res = $this->approvals->submitForApproval($this->tenantId(), $id, $this->userId(), $this->getPayload());
        return $res['ok'] ? crm_json_success('Task submitted for approval.', $res) : crm_json_error($res['message'], [], 422);
    }

    public function approve(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->approvals->decide($this->tenantId(), $id, $this->userId(), 'approve', $payload['comments'] ?? 'Approved');
        return $res['ok'] ? crm_json_success('Task approved.', $res['task']) : crm_json_error($res['message'], [], 422);
    }

    public function reject(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->approvals->decide($this->tenantId(), $id, $this->userId(), 'reject', $payload['comments'] ?? $payload['reason'] ?? '');
        return $res['ok'] ? crm_json_success('Task rejected.', $res['task']) : crm_json_error($res['message'], [], 422);
    }

    public function requestChanges(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->approvals->decide($this->tenantId(), $id, $this->userId(), 'request_changes', $payload['comments'] ?? $payload['reason'] ?? '');
        return $res['ok'] ? crm_json_success('Changes requested.', $res['task']) : crm_json_error($res['message'], [], 422);
    }

    public function requestExtension(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $due = trim((string) ($payload['requested_due_date'] ?? ''));
        $reason = trim((string) ($payload['reason'] ?? ''));
        if ($due === '' || $reason === '') {
            return crm_json_error('Requested due date and reason are required.', [], 422);
        }
        $res = $this->approvals->requestExtension($this->tenantId(), $id, $this->userId(), $due, $reason);
        return $res['ok'] ? crm_json_success('Extension request submitted.', $res, 201) : crm_json_error($res['message'], [], 422);
    }

    public function startTimer(int $id): ResponseInterface
    {
        $res = $this->timeTracking->startTimer($this->tenantId(), $id, $this->userId());
        return $res['ok'] ? crm_json_success('Timer started.', $res['entry']) : crm_json_error($res['message'], [], 422);
    }

    public function pauseTimer(int $id): ResponseInterface
    {
        $res = $this->timeTracking->pauseTimer($this->tenantId(), $id, $this->userId());
        return $res['ok'] ? crm_json_success('Timer paused.', $res['entry']) : crm_json_error($res['message'], [], 422);
    }

    public function resumeTimer(int $id): ResponseInterface
    {
        $res = $this->timeTracking->resumeTimer($this->tenantId(), $id, $this->userId());
        return $res['ok'] ? crm_json_success('Timer resumed.', $res['entry']) : crm_json_error($res['message'], [], 422);
    }

    public function stopTimer(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->timeTracking->stopTimer($this->tenantId(), $id, $this->userId(), $payload['notes'] ?? null);
        return $res['ok'] ? crm_json_success('Timer stopped.', $res) : crm_json_error($res['message'], [], 422);
    }

    public function bulk(): ResponseInterface
    {
        $payload = $this->getPayload();
        $ids = (array) ($payload['task_ids'] ?? []);
        $action = (string) ($payload['action'] ?? '');
        if ($ids === [] || $action === '') {
            return crm_json_error('Select tasks and a bulk action.', [], 422);
        }
        $res = $this->tasks->bulkAction($this->tenantId(), $ids, $action, $payload, $this->userId(), $this->canViewAll(), $this->canApprove());
        return crm_json_success("Updated {$res['processed']} task(s).", $res);
    }

    public function recommendations(): ResponseInterface
    {
        $deptId = $this->request->getGet('department_id') ? (int) $this->request->getGet('department_id') : null;
        $dueDate = $this->request->getGet('due_date') ? (string) $this->request->getGet('due_date') : null;
        return crm_json_success('Employee recommendations', [
            'employees' => $this->assignments->recommendAssignees($this->tenantId(), $deptId, $dueDate),
        ]);
    }

    public function recurrenceIndex(): string|ResponseInterface
    {
        $rules = $this->recurrence->listRules($this->tenantId());
        if ($this->wantsJson()) {
            return crm_json_success('Recurrence rules loaded', ['rules' => $rules]);
        }
        return view('task_management/tasks/recurrence', array_merge($this->sharedLookups(), [
            'title'       => 'Recurring Tasks',
            'breadcrumbs' => [['label' => 'Task Management', 'url' => '/tm/dashboard'], ['label' => 'Recurring Tasks']],
            'rules'       => $rules,
        ]));
    }

    public function createRecurrence(): ResponseInterface
    {
        $payload = $this->getPayload();
        if (empty(trim((string) ($payload['title'] ?? '')))) {
            return crm_json_error('Rule title is required.', [], 422);
        }
        $res = $this->recurrence->createRule($this->tenantId(), $payload, $this->userId());
        return $res['ok'] ? crm_json_success('Recurrence rule created.', $res['rule'], 201) : crm_json_error('Failed.', [], 422);
    }

    public function toggleRecurrence(int $ruleId): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->recurrence->updateStatus($this->tenantId(), $ruleId, (string) ($payload['status'] ?? 'Paused'));
        return $res['ok'] ? crm_json_success('Rule updated.', $res['rule']) : crm_json_error($res['message'], [], 422);
    }

    public function saveView(): ResponseInterface
    {
        $payload = $this->getPayload();
        $name = trim((string) ($payload['name'] ?? ''));
        if ($name === '') {
            return crm_json_error('View name is required.', [], 422);
        }
        $db = Database::connect();
        $db->table('tm_saved_views')->insert([
            'tenant_id'    => $this->tenantId(),
            'user_id'      => $this->userId(),
            'name'         => $name,
            'module'       => $payload['module'] ?? 'tasks',
            'filters_json' => json_encode($payload['filters'] ?? []),
            'is_shared'    => ! empty($payload['is_shared']) ? 1 : 0,
            'created_at'   => date('Y-m-d H:i:s'),
        ]);
        return crm_json_success('View saved.', ['id' => (int) $db->insertID()], 201);
    }

    public function importPreview(): ResponseInterface
    {
        $file = $this->request->getFile('file');
        if (! $file || ! $file->isValid()) {
            return crm_json_error('Please select a CSV or Excel file.', [], 422);
        }
        $tmpDir = WRITEPATH . 'uploads/tm/imports';
        if (! is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }
        $name = $file->getRandomName();
        $file->move($tmpDir, $name);
        $path = $tmpDir . DIRECTORY_SEPARATOR . $name;

        $res = $this->importer->parsePreview($path);
        if (! $res['ok']) {
            return crm_json_error($res['message'], [], 422);
        }
        $res['token'] = $name;
        return crm_json_success('Preview parsed.', $res);
    }

    public function importConfirm(): ResponseInterface
    {
        $payload = $this->getPayload();
        $token = basename((string) ($payload['token'] ?? ''));
        $path = WRITEPATH . 'uploads/tm/imports' . DIRECTORY_SEPARATOR . $token;
        if ($token === '' || ! is_file($path)) {
            return crm_json_error('Uploaded file session expired. Please re-upload.', [], 422);
        }
        $res = $this->importer->executeImport($this->tenantId(), $path, (array) ($payload['column_map'] ?? []), $this->userId());
        @unlink($path);
        return crm_json_success("Imported {$res['inserted']} tasks.", $res);
    }
}
