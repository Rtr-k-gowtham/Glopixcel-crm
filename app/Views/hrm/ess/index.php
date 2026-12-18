<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Employee Self-Service Portal</h1>
        <p class="glx-page-subtitle"><?= $emp ? esc($emp['employee_code'] . ' — ' . $emp['full_name'] . ' (' . ($emp['work_mode'] ?? 'Office') . ')') : 'Personal attendance, leaves, payslips, onboarding & CRM tasks' ?></p>
    </div>
    <?php if ($emp): ?>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-success btn-sm" onclick="hrEssPunch('check-in')"><i data-lucide="log-in"></i> Check In</button>
        <button type="button" class="btn btn-outline-danger btn-sm" onclick="hrEssPunch('check-out')"><i data-lucide="log-out"></i> Check Out</button>
        <a href="/hr/leave" class="btn btn-primary btn-sm">Apply Leave</a>
    </div>
    <?php endif; ?>
</div>

<?php if (! $emp): ?>
<div class="alert alert-info" style="font-size:13px;">Your CRM login account is not yet linked to an Employee record. Ask HR to link your account in Employees &rarr; Add Employee.</div>
<?php else: ?>
<div class="row g-3 mb-3">
    <div class="col-md-4"><div class="glx-card p-3 h-100">
        <h3 class="glx-section-title mb-2">Today's Attendance</h3>
        <div>Status: <span class="glx-badge glx-badge-primary"><?= esc($todayAtt['status_code'] ?? 'Not Checked In') ?></span></div>
        <div class="glx-helper-text mt-1">In: <?= esc($todayAtt['check_in_at'] ?? '-') ?> &middot; Out: <?= esc($todayAtt['check_out_at'] ?? '-') ?></div>
    </div></div>
    <div class="col-md-4"><div class="glx-card p-3 h-100">
        <h3 class="glx-section-title mb-2">My Leave Balances</h3>
        <?php foreach ($detail['leave_balances'] as $lb): ?>
            <div class="d-flex justify-content-between" style="font-size:12px;"><span><?= esc($lb['leave_name']) ?></span><strong><?= esc((string) $lb['balance']) ?>d</strong></div>
        <?php endforeach; ?>
    </div></div>
    <div class="col-md-4"><div class="glx-card p-3 h-100">
        <h3 class="glx-section-title mb-2">Latest Payslip</h3>
        <?php if (! empty($detail['payslips'])): $topPs = $detail['payslips'][0]; ?>
            <div><strong><?= esc($topPs['payslip_number']) ?></strong> (<?= sprintf('%02d/%04d', $topPs['payroll_month'], $topPs['payroll_year']) ?>)</div>
            <div class="mb-2">Net: <strong><?= esc(crm_format_inr($topPs['net_salary'])) ?></strong></div>
            <a href="/hr/payroll/payslips/<?= (int) $topPs['id'] ?>/pdf" target="_blank" class="btn btn-xs btn-primary">Download PDF</a>
        <?php else: ?><div class="glx-helper-text">No finalized payslips yet.</div><?php endif; ?>
    </div></div>
</div>

<div class="row g-3">
    <div class="col-lg-6"><div class="glx-card"><div class="glx-card-header"><h2 class="glx-section-title">My Tasks &amp; Onboarding</h2></div><div class="glx-card-body p-2">
        <?php foreach ($detail['tasks'] as $t): ?><div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><a href="/tasks/<?= (int) $t['id'] ?>"><?= esc($t['task_code'] . ' · ' . $t['title']) ?></a><span class="glx-badge glx-badge-neutral"><?= esc($t['status']) ?></span></div><?php endforeach; ?>
        <?php foreach ($obTasks as $obt): ?><div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span>[Onboarding] <?= esc($obt['title']) ?></span><span class="glx-badge glx-badge-info"><?= esc($obt['status']) ?></span></div><?php endforeach; ?>
    </div></div></div>
    <div class="col-lg-6"><div class="glx-card"><div class="glx-card-header"><h2 class="glx-section-title">Request Personal Info Correction</h2></div><div class="glx-card-body">
        <form id="essCorrectionForm" class="row g-2 mb-3">
            <div class="col-4"><select name="field_group" class="form-select form-select-sm"><option>Contact Phone / Email</option><option>Home Address</option><option>Emergency Contact</option></select></div>
            <div class="col-4"><input type="text" name="new_value" class="form-control form-control-sm" placeholder="New value" required></div>
            <div class="col-4"><input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason" required></div>
            <div class="col-12"><button type="submit" class="btn btn-primary btn-sm">Submit Correction Request</button></div>
        </form>
        <?php foreach ($essReqs as $er): ?><div class="py-1 border-bottom" style="font-size:12px;"><?= esc($er['field_group'] . ' — ' . $er['reason']) ?> <span class="glx-badge glx-badge-neutral"><?= esc($er['status']) ?></span></div><?php endforeach; ?>
    </div></div></div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
async function hrEssPunch(act) {
    const res = await Glopixcel.apiFetch(`/hr/attendance/${act}`, { method: 'POST', body: {} });
    if (res.success) { Glopixcel.toast(res.message, 'success'); window.location.reload(); } else Glopixcel.toast(res.message, 'error');
}
$('#essCorrectionForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.apiFetch('/hr/ess/correction', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) { Glopixcel.toast(res.message, 'success'); window.location.reload(); } });
</script>
<?= $this->endSection() ?>
