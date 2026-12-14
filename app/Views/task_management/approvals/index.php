<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Approvals &amp; Extension Requests</h1>
        <p class="glx-page-subtitle">Review completed deliverables and employee deadline extension requests</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Pending Task Approvals (<?= count($approvals) ?>)</h2></div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Task</th><th>Submitted By</th><th>Notes</th><th>Actual Hrs</th><th class="text-end">Decision</th></tr></thead>
                    <tbody>
                        <?php if ($approvals === []): ?>
                        <tr><td colspan="5" class="text-center py-4 glx-helper-text">No pending task approvals.</td></tr>
                        <?php else: foreach ($approvals as $a): ?>
                        <tr>
                            <td>
                                <a href="/tasks/<?= (int) $a['task_id'] ?>" class="fw-semibold"><?= esc($a['task_code']) ?></a>
                                <div style="font-size:12px;"><?= esc($a['task_title']) ?></div>
                            </td>
                            <td><?= esc($a['submitted_by_name'] ?? 'User') ?></td>
                            <td style="max-width:200px;"><?= esc($a['completion_notes'] ?: '-') ?></td>
                            <td><?= esc((string) $a['actual_hours']) ?>h</td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-xs btn-success" onclick="tmDecideApproval(<?= (int) $a['task_id'] ?>, 'approve')">Approve</button>
                                <button type="button" class="btn btn-xs btn-outline-warning" onclick="tmDecideApproval(<?= (int) $a['task_id'] ?>, 'request-changes')">Changes</button>
                                <button type="button" class="btn btn-xs btn-outline-danger" onclick="tmDecideApproval(<?= (int) $a['task_id'] ?>, 'reject')">Reject</button>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Deadline Extension Requests (<?= count($extensions) ?>)</h2></div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Task</th><th>Requested Date</th><th>Reason</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php if ($extensions === []): ?>
                        <tr><td colspan="4" class="text-center py-4 glx-helper-text">No pending extension requests.</td></tr>
                        <?php else: foreach ($extensions as $ex): ?>
                        <tr>
                            <td><a href="/tasks/<?= (int) $ex['task_id'] ?>" class="fw-semibold"><?= esc($ex['task_code']) ?></a><div class="glx-helper-text"><?= esc($ex['requester_name'] ?? '') ?></div></td>
                            <td class="text-nowrap"><?= esc($ex['current_due_date'] ?: '-') ?> &rarr; <strong><?= esc($ex['requested_due_date']) ?></strong></td>
                            <td><?= esc($ex['reason']) ?></td>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-xs btn-success" onclick="tmDecideExt(<?= (int) $ex['id'] ?>, 'approve')">Approve</button>
                                <button type="button" class="btn btn-xs btn-outline-danger" onclick="tmDecideExt(<?= (int) $ex['id'] ?>, 'reject')">Reject</button>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
async function tmDecideApproval(taskId, action) {
    let comments = 'Approved';
    if (action !== 'approve') {
        const { value } = await Swal.fire({ title: 'Reviewer Feedback', input: 'text', showCancelButton: true });
        if (!value) return;
        comments = value;
    }
    const res = await Glopixcel.apiFetch(`/tasks/${taskId}/${action}`, { method: 'POST', body: { comments } });
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Error', 'error');
}

async function tmDecideExt(id, decision) {
    const res = await Glopixcel.apiFetch(`/tm/extensions/${id}/decide`, { method: 'POST', body: { decision } });
    if (res.success) window.location.reload();
}
</script>
<?= $this->endSection() ?>
