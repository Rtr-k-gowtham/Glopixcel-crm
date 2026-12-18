<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Daily Attendance</h1><p class="glx-page-subtitle">Web check-in/out, HR manual logs, break/overtime tracking &amp; status codes</p></div>
    <div class="d-flex gap-2 flex-wrap">
        <button type="button" class="btn btn-success btn-sm" onclick="hrWebPunch('check-in')"><i data-lucide="log-in"></i> Check In</button>
        <button type="button" class="btn btn-outline-danger btn-sm" onclick="hrWebPunch('check-out')"><i data-lucide="log-out"></i> Check Out</button>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#manualAttModal"><i data-lucide="edit-3"></i> Manual Entry</button>
    </div>
</div>
<form method="get" class="glx-card mb-3"><div class="glx-card-body py-2 px-3 row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label mb-1">Date</label><input type="date" name="date" class="form-control form-control-sm" value="<?= esc($date) ?>"></div>
    <div class="col-md-3"><label class="form-label mb-1">Department</label><select name="department_id" class="form-select form-select-sm"><option value="">All</option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (string) ($deptId ?? '') === (string) $d['id'] ? 'selected' : '' ?>><?= esc($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm">View</button></div>
</div></form>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Employee</th><th>Shift</th><th>Check In</th><th>Check Out</th><th>Net Hrs</th><th>Late</th><th>OT</th><th>Status</th><th>Source</th></tr></thead>
<tbody>
<?php foreach ($rows as $r): ?>
<tr>
    <td><a href="/hr/employees/<?= (int) $r['employee_id'] ?>" class="fw-medium"><?= esc($r['employee_code'] . ' · ' . $r['full_name']) ?></a></td>
    <td><?= esc($r['shift_name'] ?: '-') ?></td>
    <td><?= esc($r['check_in_at'] ?: '-') ?></td>
    <td><?= esc($r['check_out_at'] ?: '-') ?></td>
    <td><?= round(((int) ($r['net_minutes'] ?? 0)) / 60, 1) ?>h</td>
    <td><?= (int) ($r['late_minutes'] ?? 0) ?>m</td>
    <td><?= (int) ($r['overtime_minutes'] ?? 0) ?>m</td>
    <td><span class="glx-badge glx-badge-<?= ($r['status_code'] ?? '') === 'P' ? 'success' : (($r['status_code'] ?? '') === 'MP' ? 'warning' : 'neutral') ?>"><?= esc($r['status_code'] ?: 'A') ?></span></td>
    <td><?= esc($r['source'] ?: '-') ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<div class="modal fade" id="manualAttModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" id="manualAttForm">
<div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">HR Manual Attendance Entry</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
<div class="modal-body p-3">
    <div class="mb-2"><label class="form-label">Employee</label><select name="employee_id" class="form-select" required><?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['employee_code'] . ' — ' . $e['full_name']) ?></option><?php endforeach; ?></select></div>
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Date</label><input type="date" name="attendance_date" class="form-control" value="<?= esc($date) ?>" required></div>
        <div class="col-6"><label class="form-label">Status Code</label><select name="status_code" class="form-select"><?php foreach (config('Hrm')->attendanceCodes as $c): ?><option value="<?= esc($c) ?>"><?= esc($c) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Check In (Optional)</label><input type="datetime-local" name="check_in_at" class="form-control"></div>
        <div class="col-6"><label class="form-label">Check Out (Optional)</label><input type="datetime-local" name="check_out_at" class="form-control"></div>
    </div>
</div>
<div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Save Attendance</button></div>
</form></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
async function hrWebPunch(action) {
    const res = await Glopixcel.apiFetch(`/hr/attendance/${action}`, { method: 'POST', body: {} });
    if (res.success) { Glopixcel.toast(res.message, 'success'); window.location.reload(); }
    else Glopixcel.toast(res.message || 'Punch failed', 'error');
}
$('#manualAttForm').on('submit', async function (e) {
    e.preventDefault();
    const d = Object.fromEntries(new FormData(this).entries());
    if (d.check_in_at) d.check_in_at = d.check_in_at.replace('T', ' ') + ':00';
    if (d.check_out_at) d.check_out_at = d.check_out_at.replace('T', ' ') + ':00';
    const res = await Glopixcel.apiFetch('/hr/attendance/manual', { method: 'POST', body: d });
    if (res.success) window.location.reload();
});
</script>
<?= $this->endSection() ?>
