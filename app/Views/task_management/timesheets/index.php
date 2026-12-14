<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title"><?= $scope === 'team' ? 'Team Timesheets' : 'My Timesheet' ?></h1>
        <p class="glx-page-subtitle">Server-persisted timers, manual work logs &amp; weekly timesheet approvals</p>
    </div>
    <div class="d-flex gap-2">
        <a href="/tm/timesheets?scope=mine" class="btn btn-sm <?= $scope === 'mine' ? 'btn-primary' : 'btn-outline-secondary' ?>">My Timesheet</a>
        <?php if ($canApproveTs): ?>
        <a href="/tm/timesheets?scope=team" class="btn btn-sm <?= $scope === 'team' ? 'btn-primary' : 'btn-outline-secondary' ?>">Team Timesheets</a>
        <?php endif; ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#tmLogTimeModal"><i data-lucide="plus"></i> Log Time</button>
    </div>
</div>

<?php if ($activeTimer): ?>
<div class="alert alert-primary py-2 px-3 mb-3 d-flex justify-content-between align-items-center" style="font-size:12.5px;">
    <span><strong>Active Timer Running:</strong> <a href="/tasks/<?= (int) $activeTimer['task_id'] ?>"><?= esc($activeTimer['task_code'] . ' — ' . $activeTimer['task_title']) ?></a> (Started: <?= esc($activeTimer['started_at']) ?>)</span>
    <div class="d-flex gap-2">
        <?php if (empty($activeTimer['paused_at'])): ?>
            <button type="button" class="btn btn-xs btn-warning" onclick="GlopixcelTM.timerAction(<?= (int) $activeTimer['task_id'] ?>, 'pause')">Pause</button>
        <?php else: ?>
            <button type="button" class="btn btn-xs btn-info" onclick="GlopixcelTM.timerAction(<?= (int) $activeTimer['task_id'] ?>, 'resume')">Resume</button>
        <?php endif; ?>
        <button type="button" class="btn btn-xs btn-danger" onclick="GlopixcelTM.timerAction(<?= (int) $activeTimer['task_id'] ?>, 'stop')">Stop &amp; Save</button>
    </div>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Weekly Timesheets</h2></div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Employee</th><th>Period</th><th>Total / Billable</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php if ($timesheets === []): ?>
                        <tr><td colspan="5" class="text-center py-3 glx-helper-text">No weekly timesheets yet.</td></tr>
                        <?php else: foreach ($timesheets as $ts): ?>
                        <tr>
                            <td><?= esc($ts['user_name'] ?? 'User') ?></td>
                            <td class="text-nowrap"><?= esc($ts['period_start']) ?> &rarr; <?= esc($ts['period_end']) ?></td>
                            <td><?= round(((int) $ts['total_minutes']) / 60, 1) ?>h / <?= round(((int) $ts['billable_minutes']) / 60, 1) ?>h</td>
                            <td><span class="glx-badge glx-badge-<?= $ts['status'] === 'Approved' ? 'success' : ($ts['status'] === 'Rejected' ? 'error' : 'info') ?>"><?= esc($ts['status']) ?></span></td>
                            <td class="text-end text-nowrap">
                                <?php if ($ts['status'] === 'Open' && (int) $ts['user_id'] === (int) auth()->id()): ?>
                                    <button type="button" class="btn btn-xs btn-primary" onclick="tmSubmitSheet(<?= (int) $ts['id'] ?>)">Submit</button>
                                <?php elseif ($ts['status'] === 'Submitted' && $canApproveTs): ?>
                                    <button type="button" class="btn btn-xs btn-success" onclick="tmDecideSheet(<?= (int) $ts['id'] ?>, 'Approved')">Approve</button>
                                    <button type="button" class="btn btn-xs btn-outline-danger" onclick="tmDecideSheet(<?= (int) $ts['id'] ?>, 'Rejected')">Reject</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Time Log Entries</h2></div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Date</th><th>Task</th><th>Employee</th><th>Source</th><th>Duration</th><th>Billable</th></tr></thead>
                    <tbody>
                        <?php if ($entries === []): ?>
                        <tr><td colspan="6" class="text-center py-3 glx-helper-text">No time logs recorded.</td></tr>
                        <?php else: foreach ($entries as $e): ?>
                        <tr>
                            <td><?= esc($e['work_date']) ?></td>
                            <td><a href="/tasks/<?= (int) $e['task_id'] ?>"><?= esc($e['task_code'] . ' · ' . $e['task_title']) ?></a></td>
                            <td><?= esc($e['user_name'] ?? '-') ?></td>
                            <td><span class="glx-badge glx-badge-neutral"><?= esc($e['source']) ?></span></td>
                            <td class="fw-medium"><?= (int) $e['duration_minutes'] ?>m</td>
                            <td><?= (int) $e['is_billable'] === 1 ? 'Yes' : 'No' ?></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="tmLogTimeModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="tmLogTimeForm">
            <div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Manual Time Entry</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-3">
                <div class="mb-2">
                    <label class="form-label">Task</label>
                    <select name="task_id" class="form-select" required>
                        <?php foreach ($myTasks as $mt): ?><option value="<?= (int) $mt['id'] ?>"><?= esc($mt['task_code'] . ' — ' . $mt['title']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-4"><label class="form-label">Date</label><input type="date" name="work_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="col-4"><label class="form-label">Minutes</label><input type="number" min="1" name="duration_minutes" class="form-control" value="60" required></div>
                    <div class="col-4"><label class="form-label">Billable</label><select name="is_billable" class="form-select"><option value="1">Yes</option><option value="0">No</option></select></div>
                </div>
                <div class="mb-2"><label class="form-label">Reason / Work Summary <span class="text-danger">*</span></label><input type="text" name="edit_reason" class="form-control" required></div>
            </div>
            <div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Log Time</button></div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$('#tmLogTimeForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch('/tm/timesheets/manual', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Error', 'error');
});
async function tmSubmitSheet(id) {
    const res = await Glopixcel.apiFetch(`/tm/timesheets/${id}/submit`, { method: 'POST', body: {} });
    if (res.success) window.location.reload();
}
async function tmDecideSheet(id, decision) {
    let comments = 'Approved';
    if (decision === 'Rejected') {
        const { value } = await Swal.fire({ title: 'Rejection Reason', input: 'text', showCancelButton: true });
        if (!value) return;
        comments = value;
    }
    const res = await Glopixcel.apiFetch(`/tm/timesheets/${id}/decide`, { method: 'POST', body: { decision, comments } });
    if (res.success) window.location.reload();
}
</script>
<?= $this->endSection() ?>
