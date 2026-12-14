<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$kpis    = $stats['kpis'];
$charts  = $stats['charts'];
$widgets = $stats['widgets'];
$user    = crm_current_user();
?>

<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Dashboard</h1>
        <p class="glx-page-subtitle">Real-time operational overview of leads, follow-ups, and meetings.</p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <div class="d-flex align-items-center gap-1">
            <input type="text" id="dashDateFrom" class="form-control glx-datepicker" style="width:120px;" value="<?= esc($dateFrom) ?>" placeholder="From date">
            <span class="glx-helper-text">to</span>
            <input type="text" id="dashDateTo" class="form-control glx-datepicker" style="width:120px;" value="<?= esc($dateTo) ?>" placeholder="To date">
            <button type="button" class="btn btn-outline-secondary" id="btnDashFilter">Apply</button>
            <button type="button" class="btn btn-outline-secondary" id="btnDashReset" title="Reset range"><i data-lucide="rotate-ccw"></i></button>
        </div>

        <?php if ($user?->can('crm.export')): ?>
        <a href="/reports/export/xlsx?report_type=lead_summary" id="btnDashExport" class="btn btn-outline-secondary">
            <i data-lucide="download"></i> Export
        </a>
        <?php endif; ?>

        <?php if ($user?->can('crm.create')): ?>
        <a href="/leads/new" class="btn btn-primary">
            <i data-lucide="plus"></i> New Lead
        </a>
        <?php endif; ?>
    </div>
</div>

<!-- 6 Compact KPI Cards in Single Desktop Row -->
<div class="row g-2 mb-3">
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiTotalLeads', 'label' => 'Total Leads', 'value' => $kpis['total_leads'], 'icon' => 'users', 'iconBg' => '#F5EDFC', 'iconColor' => '#9224CC']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiHotLeads', 'label' => 'Hot Leads', 'value' => $kpis['hot_leads'], 'icon' => 'flame', 'iconBg' => '#FEF2F2', 'iconColor' => '#DC2626']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiWarmLeads', 'label' => 'Warm Leads', 'value' => $kpis['warm_leads'], 'icon' => 'sun', 'iconBg' => '#FFFBEB', 'iconColor' => '#D97706']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiColdLeads', 'label' => 'Cold Leads', 'value' => $kpis['cold_leads'], 'icon' => 'snowflake', 'iconBg' => '#EFF6FF', 'iconColor' => '#2563EB']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiTodayFollowups', 'label' => "Today's Follow-ups", 'value' => $kpis['today_followups'], 'icon' => 'clock-4', 'iconBg' => '#F0FDF4', 'iconColor' => '#16A34A']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiOverdueFollowups', 'label' => 'Overdue Follow-ups', 'value' => $kpis['overdue_followups'], 'icon' => 'alert-triangle', 'iconBg' => '#FEF2F2', 'iconColor' => '#DC2626']) ?>
    </div>
</div>

<!-- Deal Pipeline KPI Summary Row -->
<div class="d-flex align-items-center justify-content-between mb-2">
    <h2 class="glx-section-title">Deal Pipeline &amp; Revenue Overview</h2>
    <a href="/deals" style="font-size:12px;">Open Kanban Board &rarr;</a>
</div>
<div class="row g-2 mb-3">
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiDealTotalCount', 'label' => 'Total Deals', 'value' => $kpis['deal_total_count'] ?? 0, 'icon' => 'briefcase', 'iconBg' => '#F5EDFC', 'iconColor' => '#9224CC']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiDealTotalValue', 'label' => 'Overall Deal Value', 'value' => crm_format_inr($kpis['deal_total_value'] ?? 0), 'icon' => 'indian-rupee', 'iconBg' => '#EFF6FF', 'iconColor' => '#2563EB']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiDealOpenPipeline', 'label' => 'Open Pipeline', 'value' => crm_format_inr($kpis['deal_open_pipeline'] ?? 0), 'icon' => 'layers', 'iconBg' => '#F5EDFC', 'iconColor' => '#9224CC']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiDealWeighted', 'label' => 'Weighted Forecast', 'value' => crm_format_inr($kpis['deal_weighted'] ?? 0), 'icon' => 'trending-up', 'iconBg' => '#FFFBEB', 'iconColor' => '#D97706']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiDealWonRev', 'label' => 'Closed Won', 'value' => crm_format_inr($kpis['deal_won_revenue'] ?? 0), 'icon' => 'award', 'iconBg' => '#F0FDF4', 'iconColor' => '#16A34A']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'kpiDealWinRate', 'label' => 'Win Rate', 'value' => ($kpis['deal_win_rate'] ?? 0) . '%', 'icon' => 'percent', 'iconBg' => '#F0FDF4', 'iconColor' => '#16A34A']) ?>
    </div>
</div>

<!-- 4 Charts (max height 240px) -->
<div class="row g-3 mb-3">
    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Lead Growth Overview</h2>
                <span class="glx-helper-text">Daily acquisitions</span>
            </div>
            <div class="glx-card-body">
                <div class="glx-chart-box"><canvas id="chartLeadGrowth"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Lead Type Distribution</h2>
                <span class="glx-helper-text">Pipeline temperature</span>
            </div>
            <div class="glx-card-body">
                <div class="glx-chart-box"><canvas id="chartLeadType"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Volume Distribution</h2>
                <span class="glx-helper-text">Deal tier mix</span>
            </div>
            <div class="glx-card-body">
                <div class="glx-chart-box"><canvas id="chartVolumeDist"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Product-wise Lead Distribution</h2>
                <span class="glx-helper-text">Active product demand</span>
            </div>
            <div class="glx-card-body">
                <div class="glx-chart-box"><canvas id="chartProductDist"></canvas></div>
            </div>
        </div>
    </div>
    <div class="col-lg-12">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Deal Pipeline Value by Stage (&#8377;)</h2>
                <a href="/deals" style="font-size:12px;">View Kanban</a>
            </div>
            <div class="glx-card-body">
                <div class="glx-chart-box"><canvas id="chartDealStages"></canvas></div>
            </div>
        </div>
    </div>
</div>

<!-- 4 Operational Widgets -->
<div class="row g-3">
    <div class="col-lg-6">
        <div class="glx-card h-100">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Recent Leads</h2>
                <a href="/leads" style="font-size:12px;">View all</a>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr><th>Lead ID</th><th>Company</th><th>Type</th><th>Product</th></tr>
                    </thead>
                    <tbody id="wgtRecentLeads">
                        <?php if (empty($widgets['recent_leads'])): ?>
                            <tr><td colspan="4" class="text-center glx-helper-text py-3">No leads yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($widgets['recent_leads'] as $rl): ?>
                            <tr>
                                <td class="text-nowrap"><a href="/leads/view/<?= (int) $rl['id'] ?>" class="fw-semibold"><?= esc($rl['lead_code']) ?></a></td>
                                <td class="text-truncate" style="max-width:170px;"><?= esc($rl['company_name']) ?></td>
                                <td><?= view('components/status_badge', ['label' => $rl['lead_type_name'] ?? '-', 'color' => $rl['lead_type_color'] ?? '#9224CC']) ?></td>
                                <td><span class="glx-helper-text"><?= esc($rl['product_code'] ?? '-') ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="glx-card h-100">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Upcoming Follow-ups</h2>
                <a href="/follow-ups" style="font-size:12px;">Open workspace</a>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr><th>Company</th><th>Date &amp; Time</th><th>Owner</th><th>Status</th></tr>
                    </thead>
                    <tbody id="wgtUpcomingFollowups">
                        <?php if (empty($widgets['upcoming_followups'])): ?>
                            <tr><td colspan="4" class="text-center glx-helper-text py-3">No upcoming follow-ups.</td></tr>
                        <?php else: ?>
                            <?php foreach ($widgets['upcoming_followups'] as $fu): ?>
                            <tr>
                                <td class="text-truncate" style="max-width:160px;"><a href="/leads/view/<?= (int) $fu['lead_id'] ?>" style="color:var(--glx-text);" class="fw-medium"><?= esc($fu['company_name']) ?></a></td>
                                <td class="text-nowrap"><?= esc(crm_format_date($fu['follow_up_date'])) ?> <?= esc(crm_format_time($fu['follow_up_time'])) ?></td>
                                <td><?= esc($fu['assigned_user_name'] ?? '-') ?></td>
                                <td><span class="glx-badge glx-badge-warning"><?= esc($fu['status']) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="glx-card h-100">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Today's Meetings</h2>
                <a href="/meetings" style="font-size:12px;">Calendar</a>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr><th>Company</th><th>Time</th><th>Mode</th><th>Agenda</th></tr>
                    </thead>
                    <tbody id="wgtTodayMeetings">
                        <?php if (empty($widgets['today_meetings'])): ?>
                            <tr><td colspan="4" class="text-center glx-helper-text py-3">No meetings scheduled for today.</td></tr>
                        <?php else: ?>
                            <?php foreach ($widgets['today_meetings'] as $tm): ?>
                            <tr>
                                <td><a href="/leads/view/<?= (int) $tm['lead_id'] ?>" style="color:var(--glx-text);" class="fw-medium"><?= esc($tm['company_name']) ?></a></td>
                                <td class="text-nowrap"><?= esc(crm_format_time($tm['meeting_time'])) ?></td>
                                <td><span class="glx-badge <?= $tm['meeting_type'] === 'Online' ? 'glx-badge-info' : 'glx-badge-neutral' ?>"><?= esc($tm['meeting_type']) ?></span></td>
                                <td class="text-truncate" style="max-width:170px;"><?= esc($tm['agenda'] ?? '-') ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="glx-card h-100">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Recent Deals</h2>
                <a href="/deals" style="font-size:12px;">View all</a>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead>
                        <tr>
                            <th>Deal</th>
                            <th>Company</th>
                            <th>Stage</th>
                            <th class="text-end">Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($widgets['recent_deals'])): ?>
                            <tr><td colspan="4" class="text-center glx-helper-text py-3">No deals created yet.</td></tr>
                        <?php else: foreach ($widgets['recent_deals'] as $rd): ?>
                            <tr>
                                <td><a href="/deals/view/<?= (int) $rd['id'] ?>" class="fw-semibold"><?= esc($rd['deal_code']) ?></a></td>
                                <td><?= esc($rd['company_name']) ?></td>
                                <td><span class="glx-badge" style="background:<?= esc($rd['stage_color'] ?? '#9224CC') ?>18;color:<?= esc($rd['stage_color'] ?? '#9224CC') ?>;"><?= esc($rd['stage_name'] ?? '-') ?></span></td>
                                <td class="text-end fw-semibold"><?= esc(crm_format_inr($rd['deal_value'])) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="glx-card h-100">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Recent Activities</h2>
                <span class="glx-helper-text">Audit stream</span>
            </div>
            <div class="glx-card-body" id="wgtRecentActivities">
                <?= view('components/activity_timeline', ['activities' => $widgets['recent_activities']]) ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    const initialCharts = <?= json_encode($charts) ?>;
    const gridColor = '#F1F5F9';
    const textColor = '#64748B';
    Chart.defaults.font.family = "'Inter', sans-serif";
    Chart.defaults.font.size = 11;
    Chart.defaults.color = textColor;

    let growthChart, typeChart, volChart, prodChart, dealStageChart;

    function renderCharts(charts) {
        if (growthChart) growthChart.destroy();
        if (typeChart) typeChart.destroy();
        if (volChart) volChart.destroy();
        if (prodChart) prodChart.destroy();
        if (dealStageChart) dealStageChart.destroy();

        growthChart = new Chart(document.getElementById('chartLeadGrowth'), {
            type: 'line',
            data: {
                labels: charts.growth.labels,
                datasets: [{
                    label: 'New Leads',
                    data: charts.growth.values,
                    borderColor: '#9224CC',
                    backgroundColor: 'rgba(146, 36, 204, 0.08)',
                    borderWidth: 2,
                    pointRadius: 2.5,
                    tension: 0.25,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: gridColor } }
                }
            }
        });

        typeChart = new Chart(document.getElementById('chartLeadType'), {
            type: 'doughnut',
            data: {
                labels: charts.lead_types.labels,
                datasets: [{
                    data: charts.lead_types.values,
                    backgroundColor: charts.lead_types.colors.length ? charts.lead_types.colors : ['#DC2626', '#D97706', '#2563EB'],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: {
                    legend: { position: 'right', labels: { boxWidth: 10, padding: 12 } }
                }
            }
        });

        volChart = new Chart(document.getElementById('chartVolumeDist'), {
            type: 'bar',
            data: {
                labels: charts.volumes.labels,
                datasets: [{
                    label: 'Leads',
                    data: charts.volumes.values,
                    backgroundColor: '#2563EB',
                    borderRadius: 4,
                    barThickness: 22
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: gridColor } }
                }
            }
        });

        prodChart = new Chart(document.getElementById('chartProductDist'), {
            type: 'bar',
            data: {
                labels: charts.products.labels,
                datasets: [{
                    label: 'Leads',
                    data: charts.products.values,
                    backgroundColor: '#9224CC',
                    borderRadius: 4,
                    barThickness: 16
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: gridColor } },
                    y: { grid: { display: false } }
                }
            }
        });

        if (charts.deal_stages && document.getElementById('chartDealStages')) {
            dealStageChart = new Chart(document.getElementById('chartDealStages'), {
                type: 'bar',
                data: {
                    labels: charts.deal_stages.labels,
                    datasets: [{
                        label: 'Deal Value (₹)',
                        data: charts.deal_stages.values,
                        backgroundColor: charts.deal_stages.colors.length ? charts.deal_stages.colors : '#9224CC',
                        borderRadius: 4,
                        barThickness: 28
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { grid: { display: false } },
                        y: { beginAtZero: true, grid: { color: gridColor } }
                    }
                }
            });
        }
    }

    renderCharts(initialCharts);

    async function refreshDashboard() {
        const from = document.getElementById('dashDateFrom').value;
        const to = document.getElementById('dashDateTo').value;
        const params = new URLSearchParams();
        if (from) params.set('date_from', from);
        if (to) params.set('date_to', to);

        const expBtn = document.getElementById('btnDashExport');
        if (expBtn) {
            expBtn.href = '/reports/export/xlsx?report_type=lead_summary&' + params.toString();
        }

        const res = await Glopixcel.apiFetch('/api/dashboard/statistics?' + params.toString());
        if (!res.ok || !res.data?.success) return;

        const d = res.data.data;
        document.getElementById('kpiTotalLeads').textContent = d.kpis.total_leads;
        document.getElementById('kpiHotLeads').textContent = d.kpis.hot_leads;
        document.getElementById('kpiWarmLeads').textContent = d.kpis.warm_leads;
        document.getElementById('kpiColdLeads').textContent = d.kpis.cold_leads;
        document.getElementById('kpiTodayFollowups').textContent = d.kpis.today_followups;
        document.getElementById('kpiOverdueFollowups').textContent = d.kpis.overdue_followups;
        const fmtInr = (v) => {
            const n = Math.round(Number(v || 0));
            const s = String(Math.abs(n));
            return (n < 0 ? '-' : '') + '₹' + (s.length > 3 ? s.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',') + ',' + s.slice(-3) : s);
        };
        document.getElementById('kpiDealTotalCount').textContent = d.kpis.deal_total_count ?? 0;
        document.getElementById('kpiDealTotalValue').textContent = fmtInr(d.kpis.deal_total_value);
        document.getElementById('kpiDealOpenPipeline').textContent = fmtInr(d.kpis.deal_open_pipeline);
        document.getElementById('kpiDealWeighted').textContent = fmtInr(d.kpis.deal_weighted);
        document.getElementById('kpiDealWonRev').textContent = fmtInr(d.kpis.deal_won_revenue);
        document.getElementById('kpiDealWinRate').textContent = (d.kpis.deal_win_rate ?? 0) + '%';
        renderCharts(d.charts);
    }

    document.getElementById('btnDashFilter').addEventListener('click', refreshDashboard);
    document.getElementById('btnDashReset').addEventListener('click', function () {
        document.getElementById('dashDateFrom').value = '';
        document.getElementById('dashDateTo').value = '';
        refreshDashboard();
    });
})();
</script>
<?= $this->endSection() ?>
