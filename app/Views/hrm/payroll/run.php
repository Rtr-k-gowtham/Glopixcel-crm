<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title"><?= esc($run['run_code']) ?> — Payroll Review <span class="glx-badge glx-badge-primary ms-1"><?= esc($run['status']) ?></span></h1>
        <p class="glx-page-subtitle">Period: <?= sprintf('%02d/%04d', $run['payroll_month'], $run['payroll_year']) ?> &middot; Gross: <?= esc(crm_format_inr($run['total_gross'])) ?> &middot; Net Payout: <?= esc(crm_format_inr($run['total_net'])) ?></p>
    </div>
    <div class="d-flex gap-2">
        <?php if ($run['status'] === 'Pending Approval' && crm_current_user()?->can('hr.approve')): ?>
            <button type="button" class="btn btn-outline-success btn-sm" onclick="hrPayrollAct('approve')">Approve</button>
        <?php endif; ?>
        <?php if (in_array($run['status'], ['Pending Approval', 'Approved'], true) && crm_current_user()?->can('hr.payroll_finalize')): ?>
            <button type="button" class="btn btn-primary btn-sm" onclick="hrPayrollAct('finalize')">Finalize &amp; Generate Payslips</button>
        <?php endif; ?>
        <?php if ($run['status'] === 'Finalized' && crm_current_user()?->can('hr.payroll_finalize')): ?>
            <button type="button" class="btn btn-success btn-sm" onclick="hrPayrollAct('pay')">Record Salary Payment</button>
        <?php endif; ?>
    </div>
</div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Code</th><th>Employee</th><th>Payable / Days</th><th>LOP</th><th>OT Pay</th><th>Adj</th><th>Gross</th><th>Deductions</th><th>Employer</th><th>Net Salary</th><th class="text-end">Action</th></tr></thead>
<tbody>
<?php foreach ($items as $it): ?>
<tr>
    <td><?= esc($it['employee_code']) ?></td>
    <td><?= esc($it['full_name']) ?><div class="glx-helper-text"><?= esc($it['department_name'] ?: '-') ?></div></td>
    <td><?= esc($it['payable_days'] . ' / ' . $it['month_days']) ?></td>
    <td><?= esc((string) $it['lop_days']) ?></td>
    <td><?= esc(crm_format_inr($it['overtime_pay'])) ?></td>
    <td><?= esc(crm_format_inr($it['adjustment_amount'])) ?></td>
    <td><?= esc(crm_format_inr($it['gross_earnings'])) ?></td>
    <td><?= esc(crm_format_inr($it['total_deductions'])) ?></td>
    <td><?= esc(crm_format_inr($it['employer_contrib'])) ?></td>
    <td class="fw-bold"><?= esc(crm_format_inr($it['net_salary'])) ?></td>
    <td class="text-end text-nowrap">
        <?php if (! empty($it['payslip_id'])): ?>
            <a href="/hr/payroll/payslips/<?= (int) $it['payslip_id'] ?>/pdf" target="_blank" class="btn btn-xs btn-outline-primary">Payslip PDF</a>
        <?php elseif (! in_array($run['status'], ['Finalized', 'Paid'], true)): ?>
            <button type="button" class="btn btn-xs btn-outline-secondary" onclick="hrAdjItem(<?= (int) $it['id'] ?>)">Adjust</button>
        <?php endif; ?>
    </td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
const runId = <?= (int) $run['id'] ?>;
async function hrPayrollAct(act) {
    const res = await Glopixcel.callJson(`/hr/payroll/runs/${runId}/${act}`, { method: 'POST', body: {} });
    if (res.success) { Glopixcel.toast(res.message, 'success'); window.location.reload(); }
    else Glopixcel.toast(res.message || 'Action failed', 'error');
}
async function hrAdjItem(itemId) {
    const { value: amt } = await Swal.fire({ title: 'Adjustment Amount (+/-)', input: 'number', showCancelButton: true });
    if (amt === undefined || amt === '') return;
    const { value: reason } = await Swal.fire({ title: 'Adjustment Reason (Mandatory)', input: 'text', showCancelButton: true });
    if (!reason) return;
    const res = await Glopixcel.callJson(`/hr/payroll/items/${itemId}/adjust`, { method: 'POST', body: { adjustment_amount: amt, reason } });
    if (res.success) window.location.reload();
}
</script>
<?= $this->endSection() ?>
