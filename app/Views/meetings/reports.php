<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= $this->include('meetings/_nav') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Meeting Reports &amp; Analytics</h1>
        <p class="glx-page-subtitle">Conversion attribution, employee productivity, attendance/no-show tracking, and WhatsApp/Calendar delivery health.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="/meetings/export?<?= http_build_query($filters) ?>" class="btn btn-outline-primary btn-sm"><i data-lucide="download"></i> Export CSV</a>
    </div>
</div>

<!-- Filters -->
<form method="get" action="/meetings/reports" class="glx-card mb-3 p-2">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <select name="employee_id" class="form-select form-select-sm" style="width:180px;">
            <option value="">All Sales Employees</option>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int) $u['id'] ?>" <?= (string) ($filters['employee_id'] ?? '') === (string) $u['id'] ? 'selected' : '' ?>><?= esc($u['full_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="date_from" value="<?= esc((string) ($filters['date_from'] ?? '')) ?>" class="form-control form-control-sm" style="width:140px;">
        <input type="date" name="date_to" value="<?= esc((string) ($filters['date_to'] ?? '')) ?>" class="form-control form-control-sm" style="width:140px;">
        <button type="submit" class="btn btn-outline-primary btn-sm">Run Report</button>
    </div>
</form>

<!-- Summary Row -->
<div class="row g-2 mb-3">
    <?php
    $sumItems = [
        ['Total Meetings', $summary['total'] ?? 0],
        ['Completed', $summary['completed'] ?? 0],
        ['Cancelled', $summary['cancelled'] ?? 0],
        ['No Show', $summary['no_show'] ?? 0],
        ['Converted Leads', $summary['converted'] ?? 0],
        ['Avg Duration (Min)', $summary['avg_actual_minutes'] ?: ($summary['avg_scheduled_minutes'] ?? 0)],
    ];
    foreach ($sumItems as $it): ?>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="glx-card p-2 px-3">
                <div class="glx-helper-text"><?= esc($it[0]) ?></div>
                <div class="fw-semibold" style="font-size:20px;"><?= esc((string) $it[1]) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
    <!-- Employee Wise -->
    <div class="col-12 col-lg-7">
        <div class="glx-card h-100">
            <div class="p-2 px-3 border-bottom fw-semibold" style="font-size:13px;">Employee-Wise Meeting Performance</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0" style="font-size:12.5px;">
                    <thead><tr><th>Employee</th><th class="text-end">Total</th><th class="text-end">Completed</th><th class="text-end">Cancelled</th><th class="text-end">Converted</th></tr></thead>
                    <tbody>
                        <?php if (empty($byEmp)): ?>
                            <tr><td colspan="5" class="text-center glx-helper-text py-3">No meeting data.</td></tr>
                        <?php else: foreach ($byEmp as $emp => $st): ?>
                            <tr>
                                <td class="fw-medium"><?= esc($emp) ?></td>
                                <td class="text-end"><?= (int) $st['total'] ?></td>
                                <td class="text-end text-success"><?= (int) $st['completed'] ?></td>
                                <td class="text-end text-danger"><?= (int) $st['cancelled'] ?></td>
                                <td class="text-end fw-semibold"><?= (int) $st['converted'] ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- WhatsApp & Notification Delivery Stats -->
    <div class="col-12 col-lg-5">
        <div class="glx-card h-100">
            <div class="p-2 px-3 border-bottom fw-semibold" style="font-size:13px;">WhatsApp &amp; Email Delivery Report</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0" style="font-size:12.5px;">
                    <thead><tr><th>Channel</th><th>Delivery Status</th><th class="text-end">Count</th></tr></thead>
                    <tbody>
                        <?php if (empty($notifStats)): ?>
                            <tr><td colspan="3" class="text-center glx-helper-text py-3">No notifications recorded.</td></tr>
                        <?php else: foreach ($notifStats as $ns): ?>
                            <tr>
                                <td class="text-uppercase fw-medium"><?= esc($ns['channel']) ?></td>
                                <td><span class="glx-badge <?= $ns['delivery_status'] === 'failed' ? 'glx-badge-error' : 'glx-badge-success' ?>"><?= esc($ns['delivery_status']) ?></span></td>
                                <td class="text-end fw-semibold"><?= (int) $ns['cnt'] ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Failed Invitations Log -->
<div class="glx-card">
    <div class="p-2 px-3 border-bottom fw-semibold" style="font-size:13px;">Failed Invitations &amp; Reminders (<?= count($failedInvites) ?>)</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0" style="font-size:12px;">
            <thead><tr><th>Meeting</th><th>Channel</th><th>Recipient</th><th>Error</th><th>Retries</th><th class="text-end">Action</th></tr></thead>
            <tbody>
                <?php if (empty($failedInvites)): ?>
                    <tr><td colspan="6" class="text-center glx-helper-text py-3">Zero failed invitations!</td></tr>
                <?php else: foreach ($failedInvites as $fi): ?>
                    <tr>
                        <td><a href="/meetings/<?= (int) $fi['meeting_id'] ?>"><?= esc($fi['meeting_number'] ?: ('#' . $fi['meeting_id'])) ?></a></td>
                        <td class="text-uppercase"><?= esc($fi['channel']) ?></td>
                        <td><?= esc($fi['recipient']) ?></td>
                        <td class="text-danger"><?= esc($fi['error_message'] ?: 'Error') ?></td>
                        <td><?= (int) $fi['retry_count'] ?></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-retry-notif" data-id="<?= (int) $fi['id'] ?>" style="height:22px;font-size:11px;">Retry</button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.querySelectorAll('.btn-retry-notif').forEach(btn => {
    btn.addEventListener('click', async function () {
        const res = await Glopixcel.apiFetch('/api/meetings/notifications/' + this.dataset.id + '/retry', { method: 'POST', body: JSON.stringify({}) });
        Glopixcel.toast(res.data?.message || 'Retried.', res.ok ? 'success' : 'error');
        if (res.ok) setTimeout(() => window.location.reload(), 600);
    });
});
</script>
<?= $this->endSection() ?>
