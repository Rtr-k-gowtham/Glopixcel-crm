<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Payroll Runs &amp; Finance Postings</h1><p class="glx-page-subtitle">Monthly payroll wizard with exact decimal calculations, duplicate prevention &amp; immutable finalization</p></div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#runPayrollModal"><i data-lucide="play"></i> Process Monthly Payroll</button>
</div>
<div class="row g-3">
    <div class="col-lg-8"><div class="glx-card"><div class="glx-card-header"><h2 class="glx-section-title">Payroll Runs</h2></div><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Run Code</th><th>Period</th><th>Employees</th><th>Gross</th><th>Deductions</th><th>Net Salary</th><th>Status</th><th class="text-end">Open</th></tr></thead>
    <tbody>
    <?php if ($runs === []): ?><tr><td colspan="8" class="text-center py-4 glx-helper-text">No payroll runs yet. Click "Process Monthly Payroll" to start.</td></tr>
    <?php else: foreach ($runs as $r): ?>
    <tr>
        <td class="fw-semibold"><a href="/hr/payroll/runs/<?= (int) $r['id'] ?>"><?= esc($r['run_code']) ?></a></td>
        <td><?= sprintf('%02d/%04d', $r['payroll_month'], $r['payroll_year']) ?></td>
        <td><?= (int) $r['employee_count'] ?></td>
        <td><?= esc(crm_format_inr($r['total_gross'])) ?></td>
        <td><?= esc(crm_format_inr($r['total_deductions'])) ?></td>
        <td class="fw-semibold"><?= esc(crm_format_inr($r['total_net'])) ?></td>
        <td><span class="glx-badge glx-badge-<?= $r['status'] === 'Paid' || $r['status'] === 'Finalized' ? 'success' : 'warning' ?>"><?= esc($r['status']) ?></span></td>
        <td class="text-end"><a href="/hr/payroll/runs/<?= (int) $r['id'] ?>" class="btn btn-xs btn-outline-primary">Review</a></td>
    </tr>
    <?php endforeach; endif; ?>
    </tbody></table></div></div></div>
    <div class="col-lg-4"><div class="glx-card"><div class="glx-card-header"><h2 class="glx-section-title">Finance Expense Postings</h2></div><div class="glx-card-body p-2">
        <?php if ($postings === []): ?><div class="p-3 text-center glx-helper-text">Posted automatically on payroll finalization.</div>
        <?php else: foreach ($postings as $p): ?>
        <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><strong><?= esc($p['posting_ref']) ?></strong><div class="glx-helper-text"><?= esc($p['department_name'] ?: 'Company-wide') ?></div></span><span class="fw-semibold"><?= esc(crm_format_inr($p['amount'])) ?></span></div>
        <?php endforeach; endif; ?>
    </div></div></div>
</div>
<div class="modal fade" id="runPayrollModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" id="runPayrollForm">
<div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Process Monthly Payroll</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
<div class="modal-body p-3">
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Month</label><select name="month" class="form-select"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= (int) date('n') === $m ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option><?php endfor; ?></select></div>
        <div class="col-6"><label class="form-label">Year</label><input type="number" name="year" class="form-control" value="<?= date('Y') ?>"></div>
    </div>
    <div class="mb-2"><label class="form-label">Department (Optional)</label><select name="department_id" class="form-select"><option value="">All Departments</option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= esc($d['name']) ?></option><?php endforeach; ?></select></div>
</div>
<div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Validate &amp; Calculate</button></div>
</form></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('#runPayrollForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.callJson('/hr/payroll/process', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success && res.data && res.data.run_id) window.location.href = `/hr/payroll/runs/${res.data.run_id}`;
    else Glopixcel.toast(res.message || 'Payroll validation error', 'error');
});
</script>
<?= $this->endSection() ?>
