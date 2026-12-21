<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Attendance Regularization</h1><p class="glx-page-subtitle">Missing check-in/out corrections with original snapshot audit trail</p></div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#regModal">New Request</button>
</div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Employee</th><th>Date</th><th>Type</th><th>Punch Times</th><th>Reason</th><th>Status</th><th class="text-end">Action</th></tr></thead>
<tbody>
<?php if ($requests === []): ?><tr><td colspan="7" class="text-center py-4 glx-helper-text">No regularization requests.</td></tr>
<?php else: foreach ($requests as $r): ?>
<tr>
    <td><?= esc($r['employee_code'] . ' — ' . $r['full_name']) ?></td>
    <td><?= esc($r['attendance_date']) ?></td>
    <td><?= esc($r['request_type']) ?></td>
    <td class="text-nowrap" style="font-size:12px;">
        <?= ! empty($r['requested_check_in']) ? esc(date('h:i A', strtotime((string) $r['requested_check_in']))) : '-' ?>
        &rarr;
        <?= ! empty($r['requested_check_out']) ? esc(date('h:i A', strtotime((string) $r['requested_check_out']))) : '-' ?>
    </td>
    <td><?= esc($r['reason']) ?></td>
    <td><span class="glx-badge glx-badge-<?= $r['status'] === 'Approved' ? 'success' : ($r['status'] === 'Rejected' ? 'error' : 'warning') ?>"><?= esc($r['status']) ?></span></td>
    <td class="text-end">
        <?php if ($r['status'] === 'Pending' && crm_current_user()?->can('hr.approve')): ?>
        <button type="button" class="btn btn-xs btn-success" onclick="hrDecideReg(<?= (int) $r['id'] ?>, 'approve')">Approve</button>
        <button type="button" class="btn btn-xs btn-outline-danger" onclick="hrDecideReg(<?= (int) $r['id'] ?>, 'reject')">Reject</button>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
<div class="modal fade" id="regModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" id="regForm">
<div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Request Attendance Correction</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
<div class="modal-body p-3">
    <div class="mb-2"><label class="form-label">Date</label><input type="date" name="attendance_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
    <div class="mb-2"><label class="form-label">Correction Type</label><select name="request_type" class="form-select"><option>Early Checkout Permission</option><option>Missing Check-Out</option><option>Missing Check-In</option><option>Incorrect Attendance</option><option>On Duty</option></select></div>
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Check In</label><input type="datetime-local" name="requested_check_in" class="form-control"></div>
        <div class="col-6"><label class="form-label">Check Out</label><input type="datetime-local" name="requested_check_out" class="form-control"></div>
    </div>
    <div class="mb-2"><label class="form-label">Reason</label><textarea name="reason" class="form-control" rows="2" required></textarea></div>
</div>
<div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Submit</button></div>
</form></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('#regForm').on('submit', async function (e) {
    e.preventDefault();
    const d = Object.fromEntries(new FormData(this).entries());
    if (d.requested_check_in) d.requested_check_in = d.requested_check_in.replace('T', ' ') + ':00';
    if (d.requested_check_out) d.requested_check_out = d.requested_check_out.replace('T', ' ') + ':00';
    const res = await Glopixcel.callJson('/hr/attendance/regularization', { method: 'POST', body: d });
    if (res.success) window.location.reload();
});
async function hrDecideReg(id, decision) {
    const res = await Glopixcel.callJson(`/hr/attendance/regularization/${id}/decide`, { method: 'POST', body: { decision } });
    if (res.success) window.location.reload();
}
</script>
<?= $this->endSection() ?>
