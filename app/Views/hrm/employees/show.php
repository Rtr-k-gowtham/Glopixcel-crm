<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php $e = $detail['employee']; ?>
<div class="glx-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="glx-page-title"><?= esc($e['full_name']) ?></h1>
            <span class="glx-badge glx-badge-neutral"><?= esc($e['employee_code']) ?></span>
            <span class="glx-badge glx-badge-<?= $e['status'] === 'Active' ? 'success' : 'warning' ?>"><?= esc($e['status']) ?></span>
        </div>
        <p class="glx-page-subtitle"><?= esc(($e['designation_name'] ?: 'Staff') . ' · ' . ($e['department_name'] ?: 'Unassigned') . ' · ' . ($e['branch_name'] ?: '-')) ?></p>
    </div>
    <div class="d-flex gap-2">
        <a href="/hr/employees" class="btn btn-outline-secondary btn-sm">Directory</a>
        <?php if (crm_current_user()?->can('hr.archive')): ?>
        <button type="button" class="btn btn-outline-danger btn-sm" onclick="hrArchiveEmp(<?= (int) $e['id'] ?>)">Archive / Deactivate</button>
        <?php endif; ?>
    </div>
</div>

<div class="glx-card">
    <ul class="nav glx-tabs px-3 pt-1 overflow-auto flex-nowrap">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#epOverview" type="button">Overview &amp; Edit</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#epDocs" type="button">Documents (<?= count($detail['documents']) ?>)</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#epAtt" type="button">Attendance</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#epLeave" type="button">Leave</button></li>
        <?php if ($canSalary): ?>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#epSalary" type="button">Salary &amp; Payslips</button></li>
        <?php endif; ?>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#epWork" type="button">Projects &amp; Tasks</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#epHistory" type="button">History</button></li>
    </ul>

    <div class="tab-content p-3">
        <div class="tab-pane fade show active" id="epOverview">
            <form id="hrEmpUpdateForm" class="row g-2 mb-3">
                <div class="col-md-3"><label class="form-label">First Name</label><input type="text" name="first_name" class="form-control form-control-sm" value="<?= esc($e['first_name']) ?>"></div>
                <div class="col-md-3"><label class="form-label">Last Name</label><input type="text" name="last_name" class="form-control form-control-sm" value="<?= esc($e['last_name'] ?? '') ?>"></div>
                <div class="col-md-3"><label class="form-label">Phone</label><input type="text" name="phone_number" class="form-control form-control-sm" value="<?= esc($e['phone_number']) ?>"></div>
                <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select form-select-sm"><?php foreach (config('Hrm')->employeeStatuses as $st): ?><option value="<?= esc($st) ?>" <?= $e['status'] === $st ? 'selected' : '' ?>><?= esc($st) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Department</label><select name="department_id" class="form-select form-select-sm"><option value="">None</option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (int) ($e['department_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= esc($d['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Designation</label><select name="designation_id" class="form-select form-select-sm"><option value="">None</option><?php foreach ($designations as $g): ?><option value="<?= (int) $g['id'] ?>" <?= (int) ($e['designation_id'] ?? 0) === (int) $g['id'] ? 'selected' : '' ?>><?= esc($g['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Reporting Manager</label><select name="reporting_manager_id" class="form-select form-select-sm"><option value="">None</option><?php foreach ($employees as $em): if ((int) $em['id'] === (int) $e['id']) continue; ?><option value="<?= (int) $em['id'] ?>" <?= (int) ($e['reporting_manager_id'] ?? 0) === (int) $em['id'] ? 'selected' : '' ?>><?= esc($em['full_name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><label class="form-label">Work Mode</label><select name="work_mode" class="form-select form-select-sm"><option <?= $e['work_mode'] === 'Office' ? 'selected' : '' ?>>Office</option><option <?= $e['work_mode'] === 'Hybrid' ? 'selected' : '' ?>>Hybrid</option><option <?= $e['work_mode'] === 'Remote' ? 'selected' : '' ?>>Remote</option></select></div>
                <div class="col-12 mt-2"><button type="submit" class="btn btn-primary btn-sm">Update Employee</button></div>
            </form>
            <div class="row g-3" style="font-size:12.5px;">
                <div class="col-md-6"><div class="p-2 border rounded bg-light-subtle"><strong>Reporting Hierarchy:</strong> Reports to <?= esc($e['manager_name'] ?: 'Executive Board') ?> &middot; Direct Reports: <?= count($detail['subordinates']) ?></div></div>
                <div class="col-md-6"><div class="p-2 border rounded bg-light-subtle"><strong>Shift &amp; Policy:</strong> <?= esc($e['shift_name'] ?: 'Default') ?> &middot; Holiday Group: <?= esc($e['holiday_group_name'] ?: 'Standard') ?></div></div>
            </div>
        </div>

        <div class="tab-pane fade" id="epDocs">
            <form id="hrDocUploadForm" class="row g-2 mb-3">
                <div class="col-md-3"><select name="document_type" class="form-select form-select-sm"><?php foreach (config('Hrm')->documentTypes as $dt): ?><option><?= esc($dt) ?></option><?php endforeach; ?></select></div>
                <div class="col-md-3"><input type="text" name="document_title" class="form-control form-control-sm" placeholder="Document Title" required></div>
                <div class="col-md-4"><input type="file" name="file" class="form-control form-control-sm" required></div>
                <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm w-100">Upload</button></div>
            </form>
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Type</th><th>Title</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                    <?php foreach ($detail['documents'] as $doc): ?>
                    <tr>
                        <td><?= esc($doc['document_type']) ?></td>
                        <td><?= esc($doc['document_title']) ?></td>
                        <td><span class="glx-badge glx-badge-<?= $doc['verified_status'] === 'Verified' ? 'success' : 'warning' ?>"><?= esc($doc['verified_status']) ?></span></td>
                        <td class="text-end">
                            <a href="/hr/documents/<?= (int) $doc['id'] ?>/download" class="btn btn-xs btn-outline-primary">Download</a>
                            <?php if ($doc['verified_status'] === 'Pending' && crm_current_user()?->can('hr.approve')): ?>
                            <button type="button" class="btn btn-xs btn-success" onclick="hrVerifyDoc(<?= (int) $doc['id'] ?>)">Verify</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="tab-pane fade" id="epAtt">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Date</th><th>In</th><th>Out</th><th>Net Hrs</th><th>Late</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($detail['attendance'] as $a): ?>
                    <tr><td><?= esc($a['attendance_date']) ?></td><td><?= esc($a['check_in_at'] ?: '-') ?></td><td><?= esc($a['check_out_at'] ?: '-') ?></td><td><?= round(((int) $a['net_minutes']) / 60, 1) ?>h</td><td><?= (int) $a['late_minutes'] ?>m</td><td><span class="glx-badge glx-badge-neutral"><?= esc($a['status_code']) ?></span></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="tab-pane fade" id="epLeave">
            <div class="row g-2 mb-3">
                <?php foreach ($detail['leave_balances'] as $lb): ?>
                <div class="col-md-3"><div class="p-2 border rounded"><strong><?= esc($lb['leave_name']) ?> (<?= esc($lb['code']) ?>)</strong><div>Balance: <strong><?= esc((string) $lb['balance']) ?>d</strong> (Used: <?= esc((string) $lb['used']) ?>d)</div></div></div>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($canSalary): ?>
        <div class="tab-pane fade" id="epSalary">
            <?php if ($detail['salary']): ?>
            <div class="p-2 border rounded bg-light-subtle mb-3">
                <strong>Monthly Gross:</strong> <?= esc(crm_format_inr($detail['salary']['monthly_gross'])) ?> &middot;
                <strong>Net Salary:</strong> <?= esc(crm_format_inr($detail['salary']['net_salary'])) ?> &middot;
                <strong>Annual CTC:</strong> <?= esc(crm_format_inr($detail['salary']['annual_ctc'])) ?> &middot;
                <strong>Bank:</strong> <?= esc($detail['bank']['masked_account'] ?? 'Not configured') ?>
            </div>
            <?php endif; ?>
            <h6>Payslips</h6>
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Payslip #</th><th>Period</th><th>Net Salary</th><th class="text-end">PDF</th></tr></thead>
                <tbody>
                    <?php foreach ($detail['payslips'] as $ps): ?>
                    <tr><td><?= esc($ps['payslip_number']) ?></td><td><?= sprintf('%02d/%04d', $ps['payroll_month'], $ps['payroll_year']) ?></td><td><?= esc(crm_format_inr($ps['net_salary'])) ?></td><td class="text-end"><a href="/hr/payroll/payslips/<?= (int) $ps['id'] ?>/pdf" target="_blank" class="btn btn-xs btn-outline-primary">PDF</a></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <div class="tab-pane fade" id="epWork">
            <h6>Assigned CRM Projects (<?= count($detail['projects']) ?>)</h6>
            <ul><?php foreach ($detail['projects'] as $p): ?><li><a href="/projects/<?= (int) $p['id'] ?>"><?= esc($p['project_code'] . ' — ' . $p['name']) ?></a></li><?php endforeach; ?></ul>
            <h6>Assigned Tasks (<?= count($detail['tasks']) ?>)</h6>
            <ul><?php foreach ($detail['tasks'] as $t): ?><li><a href="/tasks/<?= (int) $t['id'] ?>"><?= esc($t['task_code'] . ' — ' . $t['title']) ?></a> (<?= esc($t['status']) ?>)</li><?php endforeach; ?></ul>
        </div>

        <div class="tab-pane fade" id="epHistory">
            <?php foreach ($detail['history'] as $h): ?>
            <div class="py-1 border-bottom" style="font-size:12px;"><strong><?= esc($h['event_type']) ?></strong>: <?= esc($h['summary']) ?> <span class="glx-helper-text ms-1"><?= esc((string) $h['effective_on']) ?></span></div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const empId = <?= (int) $e['id'] ?>;
$('#hrEmpUpdateForm').on('submit', async function (ev) {
    ev.preventDefault();
    const res = await Glopixcel.apiFetch(`/hr/employees/${empId}`, { method: 'PATCH', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) Glopixcel.toast('Employee updated', 'success');
});
$('#hrDocUploadForm').on('submit', async function (ev) {
    ev.preventDefault();
    const fd = new FormData(this);
    fd.append($('meta[name="csrf-token-name"]').attr('content'), $('meta[name="csrf-token-value"]').attr('content'));
    const r = await fetch(`/hr/employees/${empId}/documents`, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const res = await r.json();
    if (res.success) window.location.reload();
});
async function hrVerifyDoc(docId) {
    const res = await Glopixcel.apiFetch(`/hr/documents/${docId}/verify`, { method: 'POST', body: { status: 'Verified' } });
    if (res.success) window.location.reload();
}
async function hrArchiveEmp(id) {
    const res = await Glopixcel.apiFetch(`/hr/employees/${id}/archive`, { method: 'POST', body: {} });
    if (res.success) { Glopixcel.toast(res.message, 'success'); window.location.reload(); }
}
</script>
<?= $this->endSection() ?>
