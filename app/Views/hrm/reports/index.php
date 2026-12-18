<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title"><?= esc($reportList[$reportKey] ?? 'HR Reports') ?></h1><p class="glx-page-subtitle">Comprehensive real-time HR, Attendance, Leave, Onboarding &amp; Payroll reports</p></div>
    <div class="d-flex gap-2">
        <?php $qs = http_build_query(array_merge(['report' => $reportKey], $filters)); ?>
        <a href="/hr/reports/export?<?= $qs ?>&format=csv" class="btn btn-outline-secondary btn-sm">CSV</a>
        <a href="/hr/reports/export?<?= $qs ?>&format=xlsx" class="btn btn-outline-secondary btn-sm">Excel</a>
        <a href="/hr/reports/export?<?= $qs ?>&format=pdf" class="btn btn-outline-secondary btn-sm">PDF</a>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">Print</button>
    </div>
</div>
<form method="get" class="glx-card mb-3"><div class="glx-card-body py-2 px-3 row g-2 align-items-end">
    <div class="col-md-4"><label class="form-label mb-1">Report Type</label><select name="report" class="form-select form-select-sm" onchange="this.form.submit()"><?php foreach ($reportList as $k => $lbl): ?><option value="<?= esc($k) ?>" <?= $reportKey === $k ? 'selected' : '' ?>><?= esc($lbl) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label mb-1">From</label><input type="date" name="date_from" class="form-control form-control-sm" value="<?= esc((string) $filters['date_from']) ?>"></div>
    <div class="col-md-2"><label class="form-label mb-1">To</label><input type="date" name="date_to" class="form-control form-control-sm" value="<?= esc((string) $filters['date_to']) ?>"></div>
    <div class="col-md-1"><label class="form-label mb-1">Month</label><input type="number" min="1" max="12" name="month" class="form-control form-control-sm" value="<?= esc((string) $filters['month']) ?>"></div>
    <div class="col-md-2"><label class="form-label mb-1">Year</label><input type="number" name="year" class="form-control form-control-sm" value="<?= esc((string) $filters['year']) ?>"></div>
    <div class="col-md-1"><button type="submit" class="btn btn-primary btn-sm w-100">Run</button></div>
</div></form>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><?php foreach ($reportData['columns'] as $c): ?><th><?= esc($c) ?></th><?php endforeach; ?></tr></thead>
<tbody><?php if ($reportData['rows'] === []): ?><tr><td colspan="<?= count($reportData['columns']) ?>" class="text-center py-4 glx-helper-text">No data found.</td></tr><?php else: foreach ($reportData['rows'] as $row): ?><tr><?php foreach ($row as $cell): ?><td><?= esc((string) $cell) ?></td><?php endforeach; ?></tr><?php endforeach; endif; ?></tbody>
</table></div></div>
<?= $this->endSection() ?>
