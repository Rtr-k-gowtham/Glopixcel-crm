<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header"><div><h1 class="glx-page-title">Payslips Vault</h1><p class="glx-page-subtitle">Secure on-demand PDF payslips generated strictly from approved/finalized payroll runs</p></div></div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Payslip #</th><th>Employee</th><th>Period</th><th>Gross</th><th>Deductions</th><th>Net Salary</th><th class="text-end">PDF</th></tr></thead>
<tbody>
<?php if ($payslips === []): ?><tr><td colspan="7" class="text-center py-4 glx-helper-text">No finalized payslips generated yet.</td></tr>
<?php else: foreach ($payslips as $p): ?>
<tr>
    <td class="fw-semibold"><?= esc($p['payslip_number']) ?></td>
    <td><?= esc($p['employee_code'] . ' — ' . $p['full_name']) ?></td>
    <td><?= sprintf('%02d/%04d', $p['payroll_month'], $p['payroll_year']) ?></td>
    <td><?= esc(crm_format_inr($p['gross_earnings'])) ?></td>
    <td><?= esc(crm_format_inr($p['total_deductions'])) ?></td>
    <td class="fw-bold"><?= esc(crm_format_inr($p['net_salary'])) ?></td>
    <td class="text-end"><a href="/hr/payroll/payslips/<?= (int) $p['id'] ?>/pdf" target="_blank" class="btn btn-xs btn-primary">Download PDF</a></td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
