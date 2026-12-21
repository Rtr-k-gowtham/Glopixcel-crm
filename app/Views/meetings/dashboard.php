<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= $this->include('meetings/_nav') ?>
<?php
$kpis = $dash['kpis'] ?? [];
$todayTimeline = $dash['today_timeline'] ?? [];
$upcoming = $dash['upcoming'] ?? [];
$byEmployee = $dash['by_employee'] ?? [];
$bySource = $dash['by_source'] ?? [];
$byOutcome = $dash['by_outcome'] ?? [];
?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Meeting Dashboard</h1>
        <p class="glx-page-subtitle">Real-time overview of Google Meet sessions, employee workload, invitations, and conversion outcomes.</p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="/meetings/calendar" class="btn btn-outline-secondary btn-sm"><i data-lucide="calendar"></i> Calendar View</a>
        <a href="/meetings/list" class="btn btn-outline-secondary btn-sm"><i data-lucide="list"></i> All Meetings</a>
        <a href="/integrations/google-meet" class="btn btn-outline-secondary btn-sm"><i data-lucide="settings-2"></i> Meet Config</a>
        <?php if (crm_current_user()?->can('meetings.create')): ?>
            <button type="button" class="btn btn-primary btn-sm" id="btnDashScheduleMeeting">
                <i data-lucide="video"></i> Schedule Meeting
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Filter Strip -->
<form method="get" action="/meetings/dashboard" class="glx-card mb-3 p-2">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <select name="employee_id" class="form-select form-select-sm" style="width:180px;">
            <option value="">All Employees</option>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int) $u['id'] ?>" <?= (string) ($filters['employee_id'] ?? '') === (string) $u['id'] ? 'selected' : '' ?>>
                    <?= esc($u['full_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="date_from" value="<?= esc((string) ($filters['date_from'] ?? '')) ?>" class="form-control form-control-sm" style="width:140px;" title="From Date">
        <input type="date" name="date_to" value="<?= esc((string) ($filters['date_to'] ?? '')) ?>" class="form-control form-control-sm" style="width:140px;" title="To Date">
        <button type="submit" class="btn btn-outline-primary btn-sm">Apply</button>
        <a href="/meetings/dashboard" class="btn btn-outline-secondary btn-sm">Reset</a>
    </div>
</form>

<!-- Compact 8 KPI Cards (single desktop row, max ~92px height) -->
<div class="row g-2 mb-3">
    <?php
    $kpiCards = [
        ['label' => 'Total Meetings', 'val' => (int) ($kpis['total'] ?? 0), 'color' => '#25252D', 'url' => '/meetings/list?scope=all'],
        ['label' => "Today's Meetings", 'val' => (int) ($kpis['today'] ?? 0), 'color' => '#9224CC', 'url' => '/meetings/list?scope=today'],
        ['label' => 'Upcoming', 'val' => (int) ($kpis['upcoming'] ?? 0), 'color' => '#2563EB', 'url' => '/meetings/list?scope=upcoming'],
        ['label' => 'Completed', 'val' => (int) ($kpis['completed'] ?? 0), 'color' => '#16A34A', 'url' => '/meetings/list?scope=completed'],
        ['label' => 'Cancelled', 'val' => (int) ($kpis['cancelled'] ?? 0), 'color' => '#DC2626', 'url' => '/meetings/list?scope=cancelled'],
        ['label' => 'Rescheduled', 'val' => (int) ($kpis['rescheduled'] ?? 0), 'color' => '#D97706', 'url' => '/meetings/list?meeting_status=Rescheduled'],
        ['label' => 'No Show', 'val' => (int) ($kpis['no_show'] ?? 0), 'color' => '#64748B', 'url' => '/meetings/list?meeting_status=No+Show'],
        ['label' => 'Conversion Rate', 'val' => number_format((float) ($kpis['conversion'] ?? 0), 1) . '%', 'color' => '#16A34A', 'url' => '/meetings/reports'],
    ];
    foreach ($kpiCards as $c): ?>
        <div class="col-6 col-md-3 col-xl">
            <a href="<?= esc($c['url']) ?>" class="text-decoration-none">
                <div class="glx-card h-100 p-2 px-3 d-flex flex-column justify-content-between" style="min-height:76px;max-height:92px;">
                    <div class="glx-helper-text text-truncate"><?= esc($c['label']) ?></div>
                    <div class="fw-semibold" style="font-size:22px;line-height:1.15;color:<?= esc($c['color']) ?>;"><?= esc((string) $c['val']) ?></div>
                </div>
            </a>
        </div>
    <?php endforeach; ?>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-3">
    <div class="col-12 col-lg-4">
        <div class="glx-card p-3 h-100">
            <div class="fw-semibold mb-2" style="font-size:13px;">Meetings by Sales Employee</div>
            <div style="height:210px;"><canvas id="chartEmpMeetings"></canvas></div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="glx-card p-3 h-100">
            <div class="fw-semibold mb-2" style="font-size:13px;">Meetings by Lead Source</div>
            <div style="height:210px;"><canvas id="chartSourceMeetings"></canvas></div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="glx-card p-3 h-100">
            <div class="fw-semibold mb-2" style="font-size:13px;">Meeting Outcomes</div>
            <div style="height:210px;"><canvas id="chartOutcomeMeetings"></canvas></div>
        </div>
    </div>
</div>

<!-- Today Timeline & Upcoming List -->
<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="glx-card">
            <div class="d-flex align-items-center justify-content-between p-2 px-3 border-bottom">
                <span class="fw-semibold" style="font-size:13px;">Today's Meeting Timeline (<?= count($todayTimeline) ?>)</span>
                <a href="/meetings/list?scope=today" class="glx-helper-text text-decoration-none">View All</a>
            </div>
            <div class="p-2 px-3">
                <?php if (empty($todayTimeline)): ?>
                    <div class="text-center glx-helper-text py-4">No meetings scheduled for today.</div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($todayTimeline as $tm):
                            $tz = new \DateTimeZone((string) ($tm['timezone'] ?: 'Asia/Kolkata'));
                            $loc = (new \DateTimeImmutable((string) $tm['start_datetime'], new \DateTimeZone('UTC')))->setTimezone($tz);
                        ?>
                            <div class="list-group-item px-0 py-2 d-flex align-items-center justify-content-between gap-2" style="font-size:12.5px;">
                                <div class="text-truncate">
                                    <div class="fw-medium text-truncate">
                                        <a href="/meetings/<?= (int) $tm['id'] ?>" class="text-decoration-none text-dark"><?= esc($tm['meeting_title']) ?></a>
                                    </div>
                                    <div class="glx-helper-text">
                                        <?= esc($loc->format('h:i A')) ?> · <?= esc($tm['company_name']) ?> · <?= esc($tm['organizer_name'] ?: 'Team') ?>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                    <?php if (! empty($tm['google_meet_link'])): ?>
                                        <a href="<?= esc($tm['google_meet_link']) ?>" target="_blank" class="btn btn-primary btn-sm py-0 px-2" style="height:24px;font-size:11px;">Join</a>
                                    <?php endif; ?>
                                    <a href="/meetings/<?= (int) $tm['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" style="height:24px;font-size:11px;">Open</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="glx-card">
            <div class="d-flex align-items-center justify-content-between p-2 px-3 border-bottom">
                <span class="fw-semibold" style="font-size:13px;">Upcoming Meetings (<?= count($upcoming) ?>)</span>
                <a href="/meetings/list?scope=upcoming" class="glx-helper-text text-decoration-none">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0" style="font-size:12px;">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Client / Title</th>
                            <th>Schedule</th>
                            <th>Mode</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($upcoming)): ?>
                            <tr><td colspan="5" class="text-center glx-helper-text py-4">No upcoming meetings.</td></tr>
                        <?php else: foreach ($upcoming as $up):
                            $tz = new \DateTimeZone((string) ($up['timezone'] ?: 'Asia/Kolkata'));
                            $loc = (new \DateTimeImmutable((string) $up['start_datetime'], new \DateTimeZone('UTC')))->setTimezone($tz);
                        ?>
                            <tr>
                                <td><a href="/meetings/<?= (int) $up['id'] ?>" class="fw-medium text-decoration-none"><?= esc($up['meeting_number']) ?></a></td>
                                <td>
                                    <div class="fw-medium text-truncate" style="max-width:170px;"><?= esc($up['company_name']) ?></div>
                                    <div class="glx-helper-text text-truncate" style="max-width:170px;"><?= esc($up['meeting_title']) ?></div>
                                </td>
                                <td><?= esc($loc->format('d M, h:i A')) ?></td>
                                <td><span class="glx-badge glx-badge-info"><?= esc($up['meeting_mode']) ?></span></td>
                                <td class="text-end">
                                    <?php if (! empty($up['google_meet_link'])): ?>
                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-gm-copy="<?= esc($up['google_meet_link']) ?>" title="Copy Meet Link" style="height:24px;font-size:11px;">Copy</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?= $this->include('meetings/_schedule_drawer') ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/gmeet-meetings.js?v=<?= @filemtime(FCPATH . 'assets/js/gmeet-meetings.js') ?: '1' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    GlopixcelGMeet.init();
    document.getElementById('btnDashScheduleMeeting')?.addEventListener('click', () => GlopixcelGMeet.openDrawer());

    const empData = <?= json_encode($byEmployee) ?>;
    const srcData = <?= json_encode($bySource) ?>;
    const outData = <?= json_encode($byOutcome) ?>;
    const palette = ['#9224CC', '#2563EB', '#16A34A', '#D97706', '#DC2626', '#64748B', '#0EA5E9'];

    if (window.Chart) {
        new Chart(document.getElementById('chartEmpMeetings'), {
            type: 'bar',
            data: { labels: Object.keys(empData), datasets: [{ label: 'Meetings', data: Object.values(empData), backgroundColor: '#9224CC', borderRadius: 4 }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
        new Chart(document.getElementById('chartSourceMeetings'), {
            type: 'doughnut',
            data: { labels: Object.keys(srcData), datasets: [{ data: Object.values(srcData), backgroundColor: palette }] },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 11 } } } } }
        });
        new Chart(document.getElementById('chartOutcomeMeetings'), {
            type: 'bar',
            data: { labels: Object.keys(outData).length ? Object.keys(outData) : ['No Outcomes Yet'], datasets: [{ label: 'Count', data: Object.keys(outData).length ? Object.values(outData) : [0], backgroundColor: '#2563EB', borderRadius: 4 }] },
            options: { indexAxis: 'y', responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
        });
    }
});
</script>
<?= $this->endSection() ?>
