<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header"><div><h1 class="glx-page-title">Salary Components, Templates &amp; Assignments</h1><p class="glx-page-subtitle">Configurable effective-dated earnings, deductions, statutory configs &amp; historical revisions</p></div></div>
<div class="row g-3 mb-3">
    <div class="col-lg-6"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">Salary Components (Safe Formula Whitelist)</h2></div><div class="glx-card-body">
        <form id="compForm" class="row g-2 mb-3">
            <div class="col-3"><input type="text" name="code" class="form-control form-control-sm" placeholder="Code" required></div>
            <div class="col-4"><input type="text" name="name" class="form-control form-control-sm" placeholder="Name" required></div>
            <div class="col-3"><select name="category" class="form-select form-select-sm"><option>Earning</option><option>Deduction</option><option>Employer</option></select></div>
            <div class="col-2"><button type="submit" class="btn btn-primary btn-sm w-100">Add</button></div>
        </form>
        <?php foreach ($components as $c): ?>
        <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><strong><?= esc($c['code']) ?></strong> · <?= esc($c['name']) ?></span><span class="glx-badge glx-badge-neutral"><?= esc($c['category']) ?></span></div>
        <?php endforeach; ?>
    </div></div></div>
    <div class="col-lg-6"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">Assign / Revise Employee Salary</h2></div><div class="glx-card-body">
        <form id="assignSalForm" class="row g-2 mb-3">
            <div class="col-6"><label class="form-label mb-1">Employee</label><select name="employee_id" class="form-select form-select-sm"><?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['employee_code'] . ' — ' . $e['full_name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-6"><label class="form-label mb-1">Template</label><select name="template_id" class="form-select form-select-sm"><?php foreach ($templates as $t): ?><option value="<?= (int) $t['id'] ?>"><?= esc($t['name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-4"><label class="form-label mb-1">Effective From</label><input type="date" name="effective_from" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></div>
            <div class="col-5"><label class="form-label mb-1">Revision Reason</label><input type="text" name="revision_reason" class="form-control form-control-sm" value="Annual revision"></div>
            <div class="col-3 d-flex align-items-end"><button type="submit" class="btn btn-primary btn-sm w-100">Assign</button></div>
        </form>
        <table class="table table-sm mb-0"><thead><tr><th>Employee</th><th>Gross</th><th>Net</th><th>Effective</th></tr></thead><tbody>
        <?php foreach ($salaries as $s): ?><tr><td><?= esc($s['employee_code'] . ' · ' . $s['full_name']) ?></td><td><?= esc(crm_format_inr($s['monthly_gross'])) ?></td><td><?= esc(crm_format_inr($s['net_salary'])) ?></td><td><?= esc($s['effective_from']) ?></td></tr><?php endforeach; ?>
        </tbody></table>
    </div></div></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('#compForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.callJson('/hr/payroll/components', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) window.location.reload(); else Glopixcel.toast(res.message, 'error'); });
$('#assignSalForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.callJson('/hr/payroll/assign-salary', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) window.location.reload(); else Glopixcel.toast(res.message, 'error'); });
</script>
<?= $this->endSection() ?>
