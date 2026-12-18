<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Employee Exit &amp; Offboarding</h1><p class="glx-page-subtitle">Notice periods, manager/HR approvals, clearance &amp; effective-date access deactivation</p></div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newExitModal">Initiate Exit</button>
</div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Employee</th><th>Type</th><th>Resignation</th><th>Last Working Day</th><th>Status</th><th class="text-end">Action</th></tr></thead>
<tbody>
<?php if ($exitRecords === []): ?><tr><td colspan="6" class="text-center py-4 glx-helper-text">No active exit records.</td></tr>
<?php else: foreach ($exitRecords as $r): ?>
<tr>
    <td><a href="/hr/employees/<?= (int) $r['employee_id'] ?>"><?= esc($r['employee_code'] . ' — ' . $r['full_name']) ?></a></td>
    <td><?= esc($r['exit_type']) ?></td>
    <td><?= esc($r['resignation_date']) ?></td>
    <td><?= esc($r['last_working_date']) ?></td>
    <td><span class="glx-badge glx-badge-neutral"><?= esc($r['status']) ?></span></td>
    <td class="text-end">
        <?php if ($r['status'] === 'Pending Manager'): ?>
            <button type="button" class="btn btn-xs btn-primary" onclick="hrApproveExit(<?= (int) $r['id'] ?>, 'manager')">Manager Approve</button>
        <?php elseif ($r['status'] === 'Pending HR'): ?>
            <button type="button" class="btn btn-xs btn-success" onclick="hrApproveExit(<?= (int) $r['id'] ?>, 'hr')">HR Approve</button>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>

<div class="modal fade" id="newExitModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" id="newExitForm">
<div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Initiate Employee Exit</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
<div class="modal-body p-3">
    <div class="mb-2"><label class="form-label">Employee</label><select name="employee_id" class="form-select" required><?php foreach ($employees as $em): ?><option value="<?= (int) $em['id'] ?>"><?= esc($em['employee_code'] . ' — ' . $em['full_name']) ?></option><?php endforeach; ?></select></div>
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Exit Type</label><select name="exit_type" class="form-select"><option>Resignation</option><option>Termination</option><option>Contract End</option></select></div>
        <div class="col-6"><label class="form-label">Notice Days</label><input type="number" name="notice_period_days" class="form-control" value="30"></div>
    </div>
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Resignation Date</label><input type="date" name="resignation_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-6"><label class="form-label">Last Working Date</label><input type="date" name="last_working_date" class="form-control" value="<?= date('Y-m-d', strtotime('+30 days')) ?>"></div>
    </div>
    <div class="mb-2"><label class="form-label">Reason</label><textarea name="reason" class="form-control" rows="2"></textarea></div>
</div>
<div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Submit Exit</button></div>
</form></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('#newExitForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch('/hr/exit', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) window.location.reload();
});
async function hrApproveExit(id, stage) {
    const res = await Glopixcel.apiFetch(`/hr/exit/${id}/approve`, { method: 'POST', body: { stage } });
    if (res.success) window.location.reload();
}
</script>
<?= $this->endSection() ?>
