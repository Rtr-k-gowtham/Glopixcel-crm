<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php $t = $detail['task']; ?>
<div class="glx-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="glx-page-title"><?= esc($t['title']) ?></h1>
            <span class="glx-badge glx-badge-neutral"><?= esc($t['task_code']) ?></span>
            <span class="glx-badge glx-badge-<?= $t['priority'] === 'Critical' ? 'error' : ($t['priority'] === 'High' ? 'warning' : 'neutral') ?>"><?= esc($t['priority']) ?></span>
            <?php if ($t['is_overdue']): ?><span class="glx-badge glx-badge-error">OVERDUE</span><?php endif; ?>
        </div>
        <p class="glx-page-subtitle">
            <?= esc($t['task_type']) ?>
            <?php if (! empty($t['project_name'])): ?> &middot; Project: <a href="/projects/<?= (int) $t['project_id'] ?>"><?= esc($t['project_name']) ?></a><?php endif; ?>
            <?php if (! empty($t['milestone_name'])): ?> &middot; Milestone: <?= esc($t['milestone_name']) ?><?php endif; ?>
        </p>
    </div>

    <div class="d-flex gap-2 flex-wrap align-items-center">
        <select id="tmDetailStatus" class="form-select form-select-sm" style="width:165px;">
            <?php foreach (config('TaskManagement')->statuses as $st): ?>
                <option value="<?= esc($st) ?>" <?= $t['status'] === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
            <?php endforeach; ?>
        </select>

        <?php if ($t['status'] === 'Assigned'): ?>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="tmAckTask(<?= (int) $t['id'] ?>)">Acknowledge</button>
        <?php endif; ?>

        <?php if ($activeTimer && (int) $activeTimer['task_id'] === (int) $t['id']): ?>
            <?php if (empty($activeTimer['paused_at'])): ?>
                <button type="button" class="btn btn-outline-warning btn-sm" onclick="GlopixcelTM.timerAction(<?= (int) $t['id'] ?>, 'pause')"><i data-lucide="pause"></i> Pause</button>
            <?php else: ?>
                <button type="button" class="btn btn-outline-info btn-sm" onclick="GlopixcelTM.timerAction(<?= (int) $t['id'] ?>, 'resume')"><i data-lucide="play"></i> Resume</button>
            <?php endif; ?>
            <button type="button" class="btn btn-danger btn-sm" onclick="GlopixcelTM.timerAction(<?= (int) $t['id'] ?>, 'stop')"><i data-lucide="square"></i> Stop Timer</button>
        <?php else: ?>
            <button type="button" class="btn btn-outline-primary btn-sm" onclick="GlopixcelTM.timerAction(<?= (int) $t['id'] ?>, 'start')"><i data-lucide="play"></i> Start Timer</button>
        <?php endif; ?>

        <?php if (! in_array($t['status'], ['Submitted for Review', 'Completed', 'Cancelled'], true)): ?>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#tmSubmitReviewModal"><i data-lucide="send"></i> Submit Review</button>
        <?php endif; ?>

        <?php if ($t['status'] === 'Submitted for Review' && (crm_current_user()?->can('tm.approve') ?? false)): ?>
            <button type="button" class="btn btn-success btn-sm" onclick="tmReviewDecision(<?= (int) $t['id'] ?>, 'approve')">Approve</button>
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="tmReviewDecision(<?= (int) $t['id'] ?>, 'reject')">Reject</button>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <!-- Left 65% Main Workspace -->
    <div class="col-lg-8">
        <div class="glx-card mb-3">
            <div class="glx-card-header"><h2 class="glx-section-title">Description</h2></div>
            <div class="glx-card-body">
                <p class="mb-0" style="font-size:13px;"><?= nl2br(esc($t['description'] ?: 'No description provided.')) ?></p>
            </div>
        </div>

        <div class="glx-card">
            <ul class="nav glx-tabs px-3 pt-1">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tdChecklist" type="button">Checklist (<?= count($detail['checklists']) ?>)</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tdSubtasks" type="button">Subtasks (<?= count($detail['subtasks']) ?>)</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tdDeps" type="button">Dependencies</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tdComments" type="button">Comments (<?= count($detail['comments']) ?>)</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tdFiles" type="button">Files (<?= count($detail['attachments']) ?>)</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tdTime" type="button">Work Logs (<?= count($detail['time_entries']) ?>)</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tdActivity" type="button">Activity &amp; Approvals</button></li>
            </ul>

            <div class="tab-content p-3">
                <!-- Checklist -->
                <div class="tab-pane fade show active" id="tdChecklist">
                    <form id="tmAddChecklistForm" class="d-flex gap-2 mb-3">
                        <input type="text" name="title" class="form-control form-control-sm" placeholder="Add checklist verification item..." required>
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap">Add Item</button>
                    </form>
                    <?php foreach ($detail['checklists'] as $ci): ?>
                    <div class="form-check py-1 border-bottom">
                        <input class="form-check-input tm-chk-toggle" type="checkbox" data-id="<?= (int) $ci['id'] ?>" <?= (int) $ci['is_completed'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label <?= (int) $ci['is_completed'] === 1 ? 'text-decoration-line-through text-muted' : '' ?>" style="font-size:13px;"><?= esc($ci['title']) ?></label>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Subtasks -->
                <div class="tab-pane fade" id="tdSubtasks">
                    <form id="tmAddSubtaskForm" class="row g-2 mb-3">
                        <div class="col-md-6"><input type="text" name="title" class="form-control form-control-sm" placeholder="Subtask title..." required></div>
                        <div class="col-md-4">
                            <select name="primary_assignee_id" class="form-select form-select-sm">
                                <option value="">Assignee...</option>
                                <?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['full_name'] ?: $e['username']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100">Add</button></div>
                    </form>
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Code</th><th>Subtask</th><th>Assignee</th><th>Status</th><th>Due</th></tr></thead>
                        <tbody>
                            <?php foreach ($detail['subtasks'] as $st): ?>
                            <tr>
                                <td><a href="/tasks/<?= (int) $st['id'] ?>"><?= esc($st['task_code']) ?></a></td>
                                <td><?= esc($st['title']) ?></td>
                                <td><?= esc($st['assignee_name'] ?: '-') ?></td>
                                <td><span class="glx-badge glx-badge-neutral"><?= esc($st['status']) ?></span></td>
                                <td><?= esc($st['due_date'] ?: '-') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Dependencies -->
                <div class="tab-pane fade" id="tdDeps">
                    <form id="tmAddDepForm" class="row g-2 mb-3">
                        <div class="col-md-6">
                            <select name="depends_on_task_id" class="form-select form-select-sm" required>
                                <option value="">Depends on Predecessor Task...</option>
                                <?php foreach ($otherTasks as $ot): if ((int) $ot['id'] === (int) $t['id']) continue; ?>
                                    <option value="<?= (int) $ot['id'] ?>"><?= esc($ot['task_code'] . ' — ' . $ot['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select name="dependency_type" class="form-select form-select-sm">
                                <option value="FS">Finish to Start (FS)</option>
                                <option value="SS">Start to Start (SS)</option>
                                <option value="FF">Finish to Finish (FF)</option>
                                <option value="SF">Start to Finish (SF)</option>
                            </select>
                        </div>
                        <div class="col-md-3"><button type="submit" class="btn btn-primary btn-sm w-100">Link Dependency</button></div>
                    </form>
                    <h6 class="glx-section-title">Predecessors (Blocks this task)</h6>
                    <?php foreach ($detail['dependencies']['predecessors'] as $dp): ?>
                    <div class="d-flex justify-content-between align-items-center p-2 border rounded mb-1" style="font-size:12px;">
                        <span><strong><?= esc($dp['dependency_type']) ?></strong> &larr; <a href="/tasks/<?= (int) $dp['depends_on_task_id'] ?>"><?= esc($dp['task_code']) ?></a> · <?= esc($dp['title']) ?> <span class="glx-badge glx-badge-neutral ms-1"><?= esc($dp['status']) ?></span></span>
                        <button type="button" class="btn btn-xs btn-outline-danger" onclick="tmRemoveDep(<?= (int) $dp['id'] ?>)">Remove</button>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Comments -->
                <div class="tab-pane fade" id="tdComments">
                    <form id="tmCommentForm" class="mb-3">
                        <textarea name="body" class="form-control form-control-sm mb-2" rows="2" placeholder="Write a comment or progress update..." required></textarea>
                        <button type="submit" class="btn btn-primary btn-sm">Post Comment</button>
                    </form>
                    <?php foreach ($detail['comments'] as $c): ?>
                    <div class="p-2 border rounded mb-2">
                        <div class="fw-semibold" style="font-size:12px;"><?= esc($c['user_name'] ?? 'User') ?> <span class="glx-helper-text fw-normal ms-1"><?= esc((string) $c['created_at']) ?></span></div>
                        <div style="font-size:12.5px;"><?= nl2br(esc($c['body'])) ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Files -->
                <div class="tab-pane fade" id="tdFiles">
                    <form id="tmUploadForm" class="d-flex gap-2 mb-3">
                        <input type="file" name="file" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap">Upload</button>
                    </form>
                    <?php foreach ($detail['attachments'] as $att): ?>
                    <div class="d-flex justify-content-between align-items-center p-2 border rounded mb-1" style="font-size:12px;">
                        <span><?= esc($att['file_name']) ?> <span class="glx-helper-text">(<?= esc($att['uploaded_by_name'] ?? 'User') ?>)</span></span>
                        <a href="/tasks/<?= (int) $t['id'] ?>/attachments/<?= (int) $att['id'] ?>/download" class="btn btn-xs btn-outline-primary">Download</a>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Time Entries -->
                <div class="tab-pane fade" id="tdTime">
                    <form id="tmManualTimeForm" class="row g-2 mb-3">
                        <div class="col-md-3"><input type="date" name="work_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required></div>
                        <div class="col-md-2"><input type="number" min="1" name="duration_minutes" class="form-control form-control-sm" placeholder="Mins" required></div>
                        <div class="col-md-5"><input type="text" name="edit_reason" class="form-control form-control-sm" placeholder="Work note / reason..." required></div>
                        <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100">Log Time</button></div>
                    </form>
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Date</th><th>Employee</th><th>Source</th><th>Minutes</th><th>Notes</th></tr></thead>
                        <tbody>
                            <?php foreach ($detail['time_entries'] as $te): ?>
                            <tr>
                                <td><?= esc($te['work_date']) ?></td>
                                <td><?= esc($te['user_name'] ?? '-') ?></td>
                                <td><span class="glx-badge glx-badge-neutral"><?= esc($te['source']) ?></span></td>
                                <td><?= (int) $te['duration_minutes'] ?>m</td>
                                <td><?= esc($te['notes'] ?? '-') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Activity & Approvals -->
                <div class="tab-pane fade" id="tdActivity">
                    <?php foreach ($detail['activities'] as $a): ?>
                    <div class="py-1 border-bottom" style="font-size:12px;">
                        <strong><?= esc($a['user_name'] ?? 'System') ?></strong> — <?= esc($a['description']) ?>
                        <span class="glx-helper-text ms-2"><?= esc((string) $a['created_at']) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Right 35% Property Panel -->
    <div class="col-lg-4">
        <div class="glx-card mb-3">
            <div class="glx-card-header"><h2 class="glx-section-title">Properties</h2></div>
            <div class="glx-card-body">
                <form id="tmPropsForm">
                    <div class="mb-2">
                        <label class="form-label mb-1">Primary Assignee</label>
                        <select name="primary_assignee_id" id="tmPropAssignee" class="form-select form-select-sm">
                            <option value="">Unassigned</option>
                            <?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>" <?= (int) ($t['primary_assignee_id'] ?? 0) === (int) $e['id'] ? 'selected' : '' ?>><?= esc($e['full_name'] ?: $e['username']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label mb-1">Priority</label>
                            <select name="priority" class="form-select form-select-sm">
                                <?php foreach (config('TaskManagement')->priorities as $pr): ?><option value="<?= esc($pr) ?>" <?= $t['priority'] === $pr ? 'selected' : '' ?>><?= esc($pr) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Progress (%)</label>
                            <input type="number" min="0" max="100" name="progress_percent" class="form-control form-control-sm" value="<?= (int) $t['progress_percent'] ?>">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><label class="form-label mb-1">Start Date</label><input type="date" name="planned_start_date" class="form-control form-control-sm" value="<?= esc((string) ($t['planned_start_date'] ?? '')) ?>"></div>
                        <div class="col-6"><label class="form-label mb-1">Due Date</label><input type="date" name="due_date" class="form-control form-control-sm" value="<?= esc((string) ($t['due_date'] ?? '')) ?>"></div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><label class="form-label mb-1">Est. Hours</label><input type="number" step="0.5" name="estimated_hours" class="form-control form-control-sm" value="<?= esc((string) $t['estimated_hours']) ?>"></div>
                        <div class="col-6"><label class="form-label mb-1">Actual Hours</label><input type="text" class="form-control form-control-sm" value="<?= esc((string) $t['actual_hours']) ?>h" readonly></div>
                    </div>
                    <div class="d-grid gap-2 mt-2">
                        <button type="submit" class="btn btn-primary btn-sm">Save Properties</button>
                    </div>
                </form>

                <hr class="my-3">
                <div class="d-flex justify-content-between gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-grow-1" data-bs-toggle="modal" data-bs-target="#tmExtModal">Request Extension</button>
                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="tmDupTask(<?= (int) $t['id'] ?>)">Duplicate</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Submit for Review Modal -->
<div class="modal fade" id="tmSubmitReviewModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="tmSubmitReviewForm">
            <div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Submit Task for Approval</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-3">
                <div class="mb-2"><label class="form-label">Completion Notes</label><textarea name="completion_notes" class="form-control" rows="3" required></textarea></div>
                <div class="mb-2">
                    <label class="form-label">Reviewer</label>
                    <select name="reviewer_ids[]" class="form-select">
                        <?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>" <?= (int) ($t['reviewer_id'] ?? 0) === (int) $e['id'] ? 'selected' : '' ?>><?= esc($e['full_name'] ?: $e['username']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Submit for Review</button></div>
        </form>
    </div>
</div>

<!-- Extension Modal -->
<div class="modal fade" id="tmExtModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="tmExtForm">
            <div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Request Deadline Extension</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-3">
                <div class="mb-2"><label class="form-label">Requested New Due Date</label><input type="date" name="requested_due_date" class="form-control" required></div>
                <div class="mb-2"><label class="form-label">Reason</label><textarea name="reason" class="form-control" rows="2" required></textarea></div>
            </div>
            <div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Submit Request</button></div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const taskId = <?= (int) $t['id'] ?>;

$('#tmDetailStatus').on('change', async function () {
    const st = $(this).val();
    let reason = '';
    if (['Rejected', 'Cancelled', 'Reopened'].includes(st)) {
        const { value } = await Swal.fire({ title: `Reason for ${st}`, input: 'text', showCancelButton: true });
        if (!value) { window.location.reload(); return; }
        reason = value;
    }
    await GlopixcelTM.changeStatus(taskId, st, reason);
});

$('#tmPropsForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch(`/tasks/${taskId}`, { method: 'PATCH', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) Glopixcel.toast('Properties updated', 'success');
    else Glopixcel.toast(res.message || 'Update failed', 'error');
});

$('#tmAddChecklistForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch(`/tasks/${taskId}/checklists`, { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) window.location.reload();
});

$('.tm-chk-toggle').on('change', async function () {
    await Glopixcel.apiFetch(`/tasks/${taskId}/checklists/${$(this).data('id')}`, { method: 'PATCH', body: { is_completed: $(this).is(':checked') ? 1 : 0 } });
});

$('#tmAddSubtaskForm').on('submit', async function (e) {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(this).entries());
    data.parent_task_id = taskId;
    const res = await Glopixcel.apiFetch('/tasks', { method: 'POST', body: data });
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Failed', 'error');
});

$('#tmAddDepForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch(`/tasks/${taskId}/dependencies`, { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Failed', 'error');
});

async function tmRemoveDep(depId) {
    const res = await Glopixcel.apiFetch(`/tasks/${taskId}/dependencies/${depId}`, { method: 'DELETE', body: {} });
    if (res.success) window.location.reload();
}

$('#tmCommentForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch(`/tasks/${taskId}/comments`, { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) window.location.reload();
});

$('#tmUploadForm').on('submit', async function (e) {
    e.preventDefault();
    const fd = new FormData(this);
    fd.append($('meta[name="csrf-token-name"]').attr('content'), $('meta[name="csrf-token-value"]').attr('content'));
    const r = await fetch(`/tasks/${taskId}/attachments`, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const res = await r.json();
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Upload failed', 'error');
});

$('#tmManualTimeForm').on('submit', async function (e) {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(this).entries());
    data.task_id = taskId;
    const res = await Glopixcel.apiFetch('/tm/timesheets/manual', { method: 'POST', body: data });
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Error', 'error');
});

$('#tmSubmitReviewForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch(`/tasks/${taskId}/submit`, { method: 'POST', body: { completion_notes: $(this).find('[name="completion_notes"]').val(), reviewer_ids: [$(this).find('select').val()] } });
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Error', 'error');
});

$('#tmExtForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch(`/tasks/${taskId}/extension-request`, { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) { Glopixcel.toast('Extension requested', 'success'); window.location.reload(); }
});

async function tmAckTask(id) {
    const res = await Glopixcel.apiFetch(`/tasks/${id}/acknowledge`, { method: 'POST', body: {} });
    if (res.success) window.location.reload();
}

async function tmReviewDecision(id, action) {
    let comments = 'Approved';
    if (action === 'reject') {
        const { value } = await Swal.fire({ title: 'Rejection Reason', input: 'text', showCancelButton: true });
        if (!value) return;
        comments = value;
    }
    const res = await Glopixcel.apiFetch(`/tasks/${id}/${action}`, { method: 'POST', body: { comments } });
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Error', 'error');
}

async function tmDupTask(id) {
    const res = await Glopixcel.apiFetch(`/tasks/${id}/duplicate`, { method: 'POST', body: {} });
    if (res.success) window.location.href = `/tasks/${res.data.id}`;
}
</script>
<?= $this->endSection() ?>
