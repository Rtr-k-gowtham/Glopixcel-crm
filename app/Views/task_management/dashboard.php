<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Task Management Overview</h1>
        <p class="glx-page-subtitle">Real-time operational pulse across projects, tasks, capacity, and approvals</p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="/tasks?view=kanban" class="btn btn-outline-secondary btn-sm"><i data-lucide="kanban"></i> Kanban</a>
        <a href="/tm/reports" class="btn btn-outline-secondary btn-sm"><i data-lucide="pie-chart"></i> Reports</a>
        <button type="button" class="btn btn-primary btn-sm" onclick="GlopixcelTM.openQuickTask()"><i data-lucide="plus"></i> New Task</button>
    </div>
</div>

<!-- Filters -->
<form method="get" class="glx-card mb-3">
    <div class="glx-card-body py-2 px-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label mb-1">Department</label>
                <select name="department_id" class="form-select form-select-sm">
                    <option value="">All Departments</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= (int) $d['id'] ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $d['id'] ? 'selected' : '' ?>><?= esc($d['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label mb-1">Project</label>
                <select name="project_id" class="form-select form-select-sm">
                    <option value="">All Projects</option>
                    <?php foreach ($projects as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (string) ($filters['project_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= esc($p['project_code'] . ' — ' . $p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label mb-1">Employee</label>
                <select name="assignee_id" class="form-select form-select-sm">
                    <option value="">All Employees</option>
                    <?php foreach ($employees as $e): ?>
                        <option value="<?= (int) $e['id'] ?>" <?= (string) ($filters['assignee_id'] ?? '') === (string) $e['id'] ? 'selected' : '' ?>><?= esc($e['full_name'] ?: $e['username']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label mb-1">Due From</label>
                <input type="date" name="date_from" class="form-control form-control-sm" value="<?= esc((string) ($filters['date_from'] ?? '')) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label mb-1">Due To</label>
                <input type="date" name="date_to" class="form-control form-control-sm" value="<?= esc((string) ($filters['date_to'] ?? '')) ?>">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm w-100">Apply</button>
            </div>
        </div>
    </div>
</form>

<?php
$k = $dash['kpis'];
$kpiCards = [
    ['Total Tasks', $k['total_tasks'], 'check-square', '#9224CC'],
    ['Pending', $k['pending_tasks'], 'clock', '#64748B'],
    ['Scheduled', $k['scheduled_tasks'], 'calendar-clock', '#2563EB'],
    ['In Progress', $k['in_progress_tasks'], 'play-circle', '#9224CC'],
    ['Completed', $k['completed_tasks'], 'check-circle-2', '#16A34A'],
    ['Overdue', $k['overdue_tasks'], 'alert-triangle', '#DC2626'],
    ['Blocked', $k['blocked_tasks'], 'shield-alert', '#D97706'],
    ['Awaiting Review', $k['awaiting_approval'], 'stamp', '#9224CC'],
    ['Active Projects', $k['active_projects'], 'folder-kanban', '#2563EB'],
    ['Milestones Due', $k['upcoming_milestones'], 'flag', '#16A34A'],
    ['Est. Hours', $k['estimated_hours'] . 'h', 'hourglass', '#64748B'],
    ['Actual Hours', $k['actual_hours'] . 'h', 'timer', '#16A34A'],
];
?>
<div class="row g-2 mb-3">
    <?php foreach ($kpiCards as $c): ?>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="glx-card p-2" style="min-height:76px;">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="glx-helper-text fw-medium"><?= esc($c[0]) ?></span>
                <i data-lucide="<?= esc($c[2]) ?>" style="width:14px;height:14px;color:<?= esc($c[3]) ?>;"></i>
            </div>
            <div class="fw-semibold" style="font-size:20px;line-height:1.1;color:var(--glx-text);"><?= esc((string) $c[1]) ?></div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-3">
    <div class="col-md-3">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Status Distribution</h2></div>
            <div class="glx-card-body" style="height:210px;"><canvas id="tmStatusChart"></canvas></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Priority Mix</h2></div>
            <div class="glx-card-body" style="height:210px;"><canvas id="tmPriorityChart"></canvas></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Department Tasks</h2></div>
            <div class="glx-card-body" style="height:210px;"><canvas id="tmDeptChart"></canvas></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Weekly Completion Trend</h2></div>
            <div class="glx-card-body" style="height:210px;"><canvas id="tmTrendChart"></canvas></div>
        </div>
    </div>
</div>

<!-- Operational Widgets -->
<div class="row g-3 mb-3">
    <div class="col-lg-4">
        <div class="glx-card h-100">
            <div class="glx-card-header d-flex justify-content-between align-items-center">
                <h2 class="glx-section-title">Overdue &amp; Urgent Tasks</h2>
                <a href="/tasks?overdue=1" class="glx-helper-text text-decoration-none">View all</a>
            </div>
            <div class="glx-card-body p-0">
                <?php if ($dash['overdue_list'] === []): ?>
                    <div class="p-3 text-center glx-helper-text">No overdue tasks right now.</div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($dash['overdue_list'] as $t): ?>
                        <a href="/tasks/<?= (int) $t['id'] ?>" class="list-group-item list-group-item-action py-2 px-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-medium" style="font-size:12.5px;"><?= esc($t['task_code']) ?> · <?= esc($t['title']) ?></span>
                                <span class="glx-badge glx-badge-error"><?= esc($t['due_date']) ?></span>
                            </div>
                            <div class="glx-helper-text"><?= esc($t['assignee_name'] ?? 'Unassigned') ?> &middot; <?= esc($t['priority']) ?></div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="glx-card h-100">
            <div class="glx-card-header d-flex justify-content-between align-items-center">
                <h2 class="glx-section-title">Project Progress</h2>
                <a href="/projects" class="glx-helper-text text-decoration-none">All projects</a>
            </div>
            <div class="glx-card-body p-2">
                <?php if ($dash['projects'] === []): ?>
                    <div class="p-3 text-center glx-helper-text">No active projects.</div>
                <?php else: ?>
                    <?php foreach ($dash['projects'] as $p): ?>
                    <div class="mb-2 pb-2 border-bottom">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <a href="/projects/<?= (int) $p['id'] ?>" class="fw-medium text-decoration-none" style="font-size:12.5px;color:var(--glx-text);"><?= esc($p['project_code']) ?> · <?= esc($p['name']) ?></a>
                            <span class="glx-helper-text fw-semibold"><?= (int) $p['progress_percent'] ?>%</span>
                        </div>
                        <div class="progress" style="height:5px;">
                            <div class="progress-bar" style="width:<?= (int) $p['progress_percent'] ?>%;background:var(--glx-primary);"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="glx-card h-100">
            <div class="glx-card-header d-flex justify-content-between align-items-center">
                <h2 class="glx-section-title">Team Workload (This Week)</h2>
                <a href="/workload" class="glx-helper-text text-decoration-none">Capacity view</a>
            </div>
            <div class="glx-card-body p-2">
                <?php foreach ($dash['workload'] as $w): ?>
                <div class="d-flex justify-content-between align-items-center py-1 border-bottom" style="font-size:12px;">
                    <div>
                        <span class="fw-medium"><?= esc($w['name']) ?></span>
                        <span class="glx-helper-text d-block"><?= (int) $w['active_tasks'] ?> tasks · <?= esc((string) $w['remaining_effort']) ?>h / <?= esc((string) $w['available_hours']) ?>h</span>
                    </div>
                    <span class="glx-badge <?= $w['workload_pct'] > 100 ? 'glx-badge-error' : ($w['workload_pct'] >= 80 ? 'glx-badge-warning' : 'glx-badge-success') ?>">
                        <?= esc((string) $w['workload_pct']) ?>%
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header d-flex justify-content-between align-items-center">
                <h2 class="glx-section-title">Upcoming Milestones &amp; Pending Approvals</h2>
                <a href="/tm/approvals" class="glx-helper-text text-decoration-none">Approvals</a>
            </div>
            <div class="glx-card-body p-0">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Milestone / Approval</th><th>Context</th><th>Due</th><th>Progress</th></tr></thead>
                    <tbody>
                        <?php foreach ($dash['milestones'] as $m): ?>
                        <tr>
                            <td class="fw-medium"><a href="/projects/<?= (int) $m['project_id'] ?>"><?= esc($m['milestone_code']) ?> · <?= esc($m['name']) ?></a></td>
                            <td><?= esc($m['project_name']) ?></td>
                            <td><?= esc($m['due_date'] ?: '-') ?></td>
                            <td><span class="glx-badge glx-badge-info"><?= (int) $m['progress_percent'] ?>%</span></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php foreach ($dash['pending_approvals'] as $pa): ?>
                        <tr>
                            <td class="fw-medium"><a href="/tasks/<?= (int) $pa['task_id'] ?>">Review: <?= esc($pa['task_code']) ?></a></td>
                            <td>Submitted by <?= esc($pa['submitted_by_name'] ?? 'Employee') ?></td>
                            <td><?= esc($pa['due_date'] ?: '-') ?></td>
                            <td><span class="glx-badge glx-badge-warning">Pending</span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Recent Activity Feed</h2></div>
            <div class="glx-card-body p-2" style="max-height:260px;overflow-y:auto;">
                <?php if ($dash['activities'] === []): ?>
                    <div class="p-3 text-center glx-helper-text">No recent task activity.</div>
                <?php else: ?>
                    <?php foreach ($dash['activities'] as $act): ?>
                    <div class="py-1 border-bottom" style="font-size:12px;">
                        <div class="fw-medium"><?= esc($act['description']) ?></div>
                        <div class="glx-helper-text"><?= esc($act['user_name'] ?? 'System') ?> &middot; <?= esc(crm_format_date($act['created_at'], 'd M Y, h:i A')) ?></div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const statusData = <?= json_encode($dash['status_dist']) ?>;
    const priorityData = <?= json_encode($dash['priority_dist']) ?>;
    const deptData = <?= json_encode($dash['dept_dist']) ?>;
    const trendData = <?= json_encode($dash['weekly_trend']) ?>;

    new Chart(document.getElementById('tmStatusChart'), {
        type: 'doughnut',
        data: { labels: Object.keys(statusData), datasets: [{ data: Object.values(statusData), backgroundColor: ['#9224CC','#2563EB','#16A34A','#D97706','#DC2626','#64748B','#0EA5E9'] }] },
        options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } } } }
    });

    new Chart(document.getElementById('tmPriorityChart'), {
        type: 'bar',
        data: { labels: Object.keys(priorityData), datasets: [{ label: 'Tasks', data: Object.values(priorityData), backgroundColor: ['#94A3B8','#2563EB','#D97706','#DC2626'] }] },
        options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });

    new Chart(document.getElementById('tmDeptChart'), {
        type: 'bar',
        data: { labels: Object.keys(deptData), datasets: [{ label: 'Tasks', data: Object.values(deptData), backgroundColor: '#9224CC' }] },
        options: { indexAxis: 'y', maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
    });

    new Chart(document.getElementById('tmTrendChart'), {
        type: 'line',
        data: { labels: Object.keys(trendData), datasets: [{ label: 'Completed', data: Object.values(trendData), borderColor: '#16A34A', backgroundColor: 'rgba(22,163,74,0.1)', fill: true, tension: 0.3 }] },
        options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
});
</script>
<?= $this->endSection() ?>
