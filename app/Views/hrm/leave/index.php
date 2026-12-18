<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Leave Management</h1><p class="glx-page-subtitle">Leave applications, balance validation &amp; transactional ledger updates</p></div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#applyLeaveModal">Apply Leave</button>
</div>
<?php if ($myBalances !== []): ?>
<div class="row g-2 mb-3">
    <?php foreach ($myBalances as $b): ?>
    <div class="col-6 col-md-3"><div class="glx-card p-2"><div class="glx-helper-text"><?= esc($b['name']) ?> (<?= esc($b['code']) ?>)</div><div class="fw-semibold" style="font-size:18px;"><?= esc((string) $b['balance']) ?>d <span class="glx-helper-text fw-normal">/ <?= esc((string) $b['allocated']) ?>d</span></div></div></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Employee</th><th>Type</th><th>Dates</th><th>Days</th><th>Reason</th><th>Status</th><th class="text-end">Action</th></tr></thead>
<tbody>
<?php if ($requests === []): ?><tr><td colspan="7" class="text-center py-4 glx-helper-text">No leave requests yet.</td></tr>
<?php else: foreach ($requests as $r): ?>
<tr>
    <td><?= esc($r['employee_code'] . ' — ' . $r['full_name']) ?></td>
    <td><span class="glx-badge glx-badge-neutral"><?= esc($r['leave_code']) ?></span></td>
    <td><?= esc($r['start_date'] . ' -> ' . $r['end_date']) ?></td>
    <td><?= esc((string) $r['total_days']) ?>d</td>
    <td><?= esc($r['reason']) ?></td>
    <td><span class="glx-badge glx-badge-<?= $r['status'] === 'Approved' ? 'success' : ($r['status'] === 'Rejected' ? 'error' : 'warning') ?>"><?= esc($r['status']) ?></span></td>
    <td class="text-end text-nowrap">
        <?php if ($r['status'] === 'Pending' && crm_current_user()?->can('hr.approve')): ?>
            <button type="button" class="btn btn-xs btn-success" onclick="hrDecideLeave(<?= (int) $r['id'] ?>, 'approve')">Approve</button>
            <button type="button" class="btn btn-xs btn-outline-danger" onclick="hrDecideLeave(<?= (int) $r['id'] ?>, 'reject')">Reject</button>
        <?php elseif ($r['status'] === 'Approved'): ?>
            <button type="button" class="btn btn-xs btn-outline-secondary" onclick="hrDecideLeave(<?= (int) $r['id'] ?>, 'cancel')">Cancel</button>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
<div class="modal fade" id="applyLeaveModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" id="applyLeaveForm">
<div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Apply for Leave</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
<div class="modal-body p-3">
    <div class="mb-2"><label class="form-label">Employee</label><select name="employee_id" class="form-select"><?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>" <?= (int) ($currentEmp['id'] ?? 0) === (int) $e['id'] ? 'selected' : '' ?>><?= esc($e['employee_code'] . ' — ' . $e['full_name']) ?></option><?php endforeach; ?></select></div>
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Leave Type</label><select name="leave_type_id" class="form-select"><?php foreach ($leaveTypes as $lt): ?><option value="<?= (int) $lt['id'] ?>"><?= esc($lt['code'] . ' — ' . $lt['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-6"><label class="form-label">Portion</label><select name="day_portion" class="form-select"><option>Full Day</option><option>Half Day</option></select></div>
    </div>
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Start Date</label><input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-6"><label class="form-label">End Date</label><input type="date" name="end_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
    </div>
    <div class="mb-2"><label class="form-label">Reason</label><textarea name="reason" class="form-control" rows="2" required></textarea></div>
</div>
<div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Submit Leave</button></div>
</form></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('#applyLeaveForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.callJson('/hr/leave/apply', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Leave error', 'error');
});
async function hrDecideLeave(id, decision) {
    const res = await Glopixcel.callJson(`/hr/leave/${id}/decide`, { method: 'POST', body: { decision } });
    if (res.success) window.location.reload();
    else Glopixcel.toast(res.message || 'Error', 'error');
}
</script>
<?= $this->endSection() ?>
