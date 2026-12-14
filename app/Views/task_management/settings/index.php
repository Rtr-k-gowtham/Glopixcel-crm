<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Task Management Settings</h1>
        <p class="glx-page-subtitle">Configure organizational departments, branches, company holidays &amp; escalation thresholds</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Departments (<?= count($departments) ?>)</h2></div>
            <div class="glx-card-body">
                <form id="tmDeptForm" class="row g-2 mb-3">
                    <input type="hidden" name="type" value="department">
                    <input type="hidden" name="company_id" value="<?= ! empty($companies) ? (int) $companies[0]['id'] : 1 ?>">
                    <div class="col-4"><input type="text" name="code" class="form-control form-control-sm" placeholder="Code" required></div>
                    <div class="col-5"><input type="text" name="name" class="form-control form-control-sm" placeholder="Dept Name" required></div>
                    <div class="col-3"><button type="submit" class="btn btn-primary btn-sm w-100">Add</button></div>
                </form>
                <?php foreach ($departments as $d): ?>
                <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;">
                    <span><strong><?= esc($d['code']) ?></strong> · <?= esc($d['name']) ?></span>
                    <span class="glx-badge glx-badge-success"><?= esc($d['status']) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Company Holidays (<?= count($holidays) ?>)</h2></div>
            <div class="glx-card-body">
                <form id="tmHolidayForm" class="row g-2 mb-3">
                    <input type="hidden" name="type" value="holiday">
                    <div class="col-5"><input type="date" name="holiday_date" class="form-control form-control-sm" required></div>
                    <div class="col-4"><input type="text" name="name" class="form-control form-control-sm" placeholder="Holiday" required></div>
                    <div class="col-3"><button type="submit" class="btn btn-primary btn-sm w-100">Add</button></div>
                </form>
                <?php foreach ($holidays as $h): ?>
                <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;">
                    <span><?= esc($h['holiday_date']) ?></span>
                    <span class="fw-medium"><?= esc($h['name']) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Policies &amp; Escalations</h2></div>
            <div class="glx-card-body">
                <form id="tmPolicyForm">
                    <div class="mb-2"><label class="form-label">Reminder Before Due (Hours)</label><input type="number" name="reminder_before_hours" class="form-control form-control-sm" value="<?= esc((string) ($settingsMap['reminder_before_hours'] ?? '4')) ?>"></div>
                    <div class="mb-2"><label class="form-label">Overdue Escalation Delay (Hours)</label><input type="number" name="overdue_escalation_hours" class="form-control form-control-sm" value="<?= esc((string) ($settingsMap['overdue_escalation_hours'] ?? '24')) ?>"></div>
                    <button type="submit" class="btn btn-primary btn-sm mt-2">Save Policies</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$('#tmDeptForm, #tmHolidayForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch('/tm/settings', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) window.location.reload();
});
$('#tmPolicyForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch('/tm/settings', { method: 'POST', body: { settings: Object.fromEntries(new FormData(this).entries()) } });
    if (res.success) Glopixcel.toast('Settings saved', 'success');
});
</script>
<?= $this->endSection() ?>
