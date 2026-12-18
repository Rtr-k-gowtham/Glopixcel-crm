<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Monthly Attendance Matrix</h1><p class="glx-page-subtitle">Codes: P (Present), A (Absent), HD (Half Day), L (Leave), WO (Week Off), H (Holiday), OD (On Duty), MP (Missing Punch), WFH</p></div>
    <form method="get" class="d-flex gap-2">
        <select name="month" class="form-select form-select-sm"><?php for ($m = 1; $m <= 12; $m++): ?><option value="<?= $m ?>" <?= $month === $m ? 'selected' : '' ?>><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option><?php endfor; ?></select>
        <input type="number" name="year" class="form-control form-control-sm" style="width:90px;" value="<?= (int) $year ?>">
        <button type="submit" class="btn btn-primary btn-sm">Load</button>
    </form>
</div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-bordered align-middle mb-0" style="font-size:11px;">
<thead><tr>
    <th style="min-width:160px;position:sticky;left:0;background:#fff;">Employee</th>
    <?php for ($d = 1; $d <= $matrix['days_in_month']; $d++): ?><th class="text-center" style="min-width:26px;"><?= $d ?></th><?php endfor; ?>
    <th>Work</th><th>Pres</th><th>Abs</th><th>Paid L</th><th>LOP</th><th>Payable</th>
</tr></thead>
<tbody>
<?php foreach ($matrix['rows'] as $row): $s = $row['summary']; ?>
<tr>
    <td style="position:sticky;left:0;background:#fff;" class="fw-medium text-nowrap"><?= esc($row['employee']['employee_code'] . ' · ' . $row['employee']['full_name']) ?></td>
    <?php for ($d = 1; $d <= $matrix['days_in_month']; $d++): $c = $row['cells'][$d] ?? ''; ?>
    <td class="text-center fw-semibold <?= $c === 'A' ? 'text-danger' : ($c === 'P' || $c === 'WFH' ? 'text-success' : ($c === 'L' ? 'text-warning' : 'text-muted')) ?>"><?= esc($c) ?></td>
    <?php endfor; ?>
    <td><?= $s['working_days'] ?></td><td><?= $s['present'] ?></td><td><?= $s['absent'] ?></td><td><?= $s['paid_leave'] ?></td><td><?= $s['lop_days'] ?></td><td class="fw-bold"><?= $s['payable_days'] ?></td>
</tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
