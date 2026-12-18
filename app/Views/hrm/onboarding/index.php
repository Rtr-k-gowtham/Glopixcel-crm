<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Onboarding Dashboard</h1><p class="glx-page-subtitle">New joiner progress, task completion &amp; verification tracking</p></div>
    <div class="d-flex gap-2">
        <a href="/hr/onboarding/tasks" class="btn btn-outline-secondary btn-sm">Tasks</a>
        <a href="/hr/onboarding/templates" class="btn btn-outline-secondary btn-sm">Templates</a>
        <a href="/hr/probation" class="btn btn-outline-secondary btn-sm">Probation</a>
    </div>
</div>
<?php $k = $dash['kpis']; ?>
<div class="row g-2 mb-3">
    <?php foreach ([['New Joiners', $k['total_new_joiners']], ['In Progress', $k['in_progress']], ['Completed', $k['completed']], ['Overdue Tasks', $k['overdue_tasks']], ['Pending Docs', $k['pending_docs']]] as $c): ?>
    <div class="col"><div class="glx-card p-2"><div class="glx-helper-text"><?= esc($c[0]) ?></div><div class="fw-semibold" style="font-size:20px;"><?= (int) $c[1] ?></div></div></div>
    <?php endforeach; ?>
</div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Employee</th><th>Department</th><th>Joined</th><th>Status</th><th>Progress</th></tr></thead>
<tbody>
<?php if ($dash['records'] === []): ?><tr><td colspan="5" class="text-center py-4 glx-helper-text">No active onboarding workflows. Start from Add Employee wizard.</td></tr>
<?php else: foreach ($dash['records'] as $r): ?>
<tr>
    <td><a href="/hr/employees/<?= (int) $r['employee_id'] ?>"><?= esc($r['employee_code'] . ' — ' . $r['full_name']) ?></a></td>
    <td><?= esc($r['department_name'] ?: '-') ?></td>
    <td><?= esc($r['date_of_joining']) ?></td>
    <td><span class="glx-badge glx-badge-<?= $r['status'] === 'Completed' ? 'success' : 'primary' ?>"><?= esc($r['status']) ?></span></td>
    <td style="width:140px;"><div class="progress" style="height:6px;"><div class="progress-bar" style="width:<?= (int) $r['progress_percent'] ?>%;background:var(--glx-primary);"></div></div></td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
