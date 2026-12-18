<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">HR Dashboard</h1>
        <p class="glx-page-subtitle">Workforce analytics, attendance pulse, leave balance, probation alerts &amp; payroll expenditure</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/hr/employees/new" class="btn btn-primary btn-sm"><i data-lucide="user-plus"></i> Add Employee</a>
        <a href="/hr/attendance/daily" class="btn btn-outline-secondary btn-sm"><i data-lucide="clock"></i> Daily Attendance</a>
        <a href="/hr/payroll" class="btn btn-outline-secondary btn-sm"><i data-lucide="indian-rupee"></i> Payroll</a>
    </div>
</div>

<form method="get" class="glx-card mb-3">
    <div class="glx-card-body py-2 px-3 row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label mb-1">Branch</label>
            <select name="branch_id" class="form-select form-select-sm">
                <option value="">All Branches</option>
                <?php foreach ($branches as $b): ?><option value="<?= (int) $b['id'] ?>" <?= (string) ($filters['branch_id'] ?? '') === (string) $b['id'] ? 'selected' : '' ?>><?= esc($b['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label mb-1">Department</label>
            <select name="department_id" class="form-select form-select-sm">
                <option value="">All Departments</option>
                <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $d['id'] ? 'selected' : '' ?>><?= esc($d['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2"><button type="submit" class="btn btn-primary btn-sm">Filter</button></div>
    </div>
</form>

<?php $k = $dash['kpis']; ?>
<div class="row g-2 mb-3">
    <?php
    $cards = [
        ['Total Employees', $k['total_employees'], '/hr/employees', '#9224CC', 'users'],
        ['Active Employees', $k['active_employees'], '/hr/employees?status=Active', '#16A34A', 'user-check'],
        ['Present Today', $k['present_today'], '/hr/attendance/daily', '#2563EB', 'check-circle'],
        ['Absent Today', $k['absent_today'], '/hr/attendance/daily', '#DC2626', 'user-x'],
        ['On Leave Today', $k['on_leave_today'], '/hr/leave', '#D97706', 'calendar-off'],
        ['Late Arrivals', $k['late_arrivals'], '/hr/reports?report=late_arrival', '#D97706', 'alarm-clock'],
        ['New Joiners', $k['new_joiners'], '/hr/onboarding', '#9224CC', 'sparkles'],
        ['Under Probation', $k['probation_count'], '/hr/probation', '#2563EB', 'hourglass'],
        ['Pending Approvals', $k['pending_approvals'], '/hr/leave', '#DC2626', 'stamp'],
        ['Monthly Payroll', crm_format_inr($k['monthly_payroll']), '/hr/payroll', '#16A34A', 'wallet'],
    ];
    foreach ($cards as $c): ?>
    <div class="col-6 col-md-4 col-xl-2">
        <a href="<?= esc($c[2]) ?>" class="glx-card p-2 d-block text-decoration-none" style="min-height:76px;color:var(--glx-text);">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="glx-helper-text fw-medium"><?= esc($c[0]) ?></span>
                <i data-lucide="<?= esc($c[4]) ?>" style="width:14px;height:14px;color:<?= esc($c[3]) ?>;"></i>
            </div>
            <div class="fw-semibold" style="font-size:19px;line-height:1.1;"><?= esc((string) $c[1]) ?></div>
        </a>
    </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-3"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">7-Day Attendance Trend</h2></div><div class="glx-card-body" style="height:200px;"><canvas id="hrAttChart"></canvas></div></div></div>
    <div class="col-md-3"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">Department Headcount</h2></div><div class="glx-card-body" style="height:200px;"><canvas id="hrDeptChart"></canvas></div></div></div>
    <div class="col-md-3"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">Leave Utilization</h2></div><div class="glx-card-body" style="height:200px;"><canvas id="hrLeaveChart"></canvas></div></div></div>
    <div class="col-md-3"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">6-Mo Payroll Trend</h2></div><div class="glx-card-body" style="height:200px;"><canvas id="hrPayChart"></canvas></div></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Upcoming Holidays &amp; Milestones</h2></div>
            <div class="glx-card-body p-2" style="font-size:12px;">
                <?php foreach ($dash['upcoming_holidays'] as $h): ?>
                <div class="d-flex justify-content-between py-1 border-bottom">
                    <span class="fw-medium"><?= esc($h['name']) ?></span>
                    <span class="glx-badge glx-badge-info"><?= esc($h['holiday_date']) ?></span>
                </div>
                <?php endforeach; ?>
                <?php foreach ($dash['birthdays'] as $b): ?>
                <div class="py-1 border-bottom text-muted">Birthday: <strong><?= esc($b['full_name']) ?></strong> (<?= esc(substr((string) $b['dob'], 5)) ?>)</div>
                <?php endforeach; ?>
                <?php foreach ($dash['anniversaries'] as $a): ?>
                <div class="py-1 border-bottom text-muted">Work Anniversary: <strong><?= esc($a['full_name']) ?></strong></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Probation &amp; Onboarding Alerts</h2></div>
            <div class="glx-card-body p-2" style="font-size:12px;">
                <?php foreach ($dash['probation_reminders'] as $pr): ?>
                <div class="py-1 border-bottom">Probation Review: <a href="/hr/probation"><strong><?= esc($pr['full_name']) ?></strong></a> (Ends <?= esc($pr['probation_end_date']) ?>)</div>
                <?php endforeach; ?>
                <?php foreach ($dash['pending_onboarding'] as $ob): ?>
                <div class="py-1 border-bottom">Onboarding: <strong><?= esc($ob['full_name']) ?></strong> — <?= esc($ob['title']) ?></div>
                <?php endforeach; ?>
                <?php if ($dash['probation_reminders'] === [] && $dash['pending_onboarding'] === []): ?>
                <div class="p-3 text-center glx-helper-text">No urgent probation or onboarding items.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Recent HR Activity</h2></div>
            <div class="glx-card-body p-2" style="font-size:12px;">
                <?php foreach ($dash['recent_activity'] as $act): ?>
                <div class="py-1 border-bottom">
                    <div><?= esc($act['description']) ?></div>
                    <div class="glx-helper-text"><?= esc((string) $act['created_at']) ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const att = <?= json_encode($dash['att_trend']) ?>;
    const dept = <?= json_encode($dash['dept_dist']) ?>;
    const lv = <?= json_encode($dash['leave_util']) ?>;
    const pay = <?= json_encode($dash['pay_trend']) ?>;
    new Chart(document.getElementById('hrAttChart'), { type: 'line', data: { labels: Object.keys(att), datasets: [{ label: 'Present', data: Object.values(att), borderColor: '#9224CC', tension: 0.3 }] }, options: { maintainAspectRatio: false, plugins: { legend: { display: false } } } });
    new Chart(document.getElementById('hrDeptChart'), { type: 'doughnut', data: { labels: Object.keys(dept), datasets: [{ data: Object.values(dept), backgroundColor: ['#9224CC','#2563EB','#16A34A','#D97706','#64748B'] }] }, options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } } } } });
    new Chart(document.getElementById('hrLeaveChart'), { type: 'bar', data: { labels: Object.keys(lv), datasets: [{ label: 'Days Used', data: Object.values(lv), backgroundColor: '#D97706' }] }, options: { maintainAspectRatio: false, plugins: { legend: { display: false } } } });
    new Chart(document.getElementById('hrPayChart'), { type: 'bar', data: { labels: Object.keys(pay), datasets: [{ label: 'Net Payroll', data: Object.values(pay), backgroundColor: '#16A34A' }] }, options: { maintainAspectRatio: false, plugins: { legend: { display: false } } } });
});
</script>
<?= $this->endSection() ?>
