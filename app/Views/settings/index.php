<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">CRM Settings</h1>
        <p class="glx-page-subtitle">Configure organization identity, lead numbering prefix, timezone, and email diagnostics.</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">General Application Configuration</h2>
            </div>
            <div class="glx-card-body">
                <form id="settingsForm">
                    <div class="row g-2 mb-2">
                        <div class="col-md-7">
                            <label class="form-label">Organization Name <span class="text-danger">*</span></label>
                            <input type="text" name="companyName" class="form-control" value="<?= esc($settings['companyName']) ?>" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Lead Code Prefix <span class="text-danger">*</span></label>
                            <input type="text" name="leadPrefix" class="form-control" value="<?= esc($settings['leadPrefix']) ?>" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Display Timezone</label>
                            <select name="timezone" class="form-select">
                                <?php foreach (['Asia/Kolkata', 'UTC', 'Asia/Dubai', 'Asia/Singapore', 'Europe/London', 'America/New_York'] as $tz): ?>
                                    <option value="<?= esc($tz) ?>" <?= $settings['timezone'] === $tz ? 'selected' : '' ?>><?= esc($tz) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Date Format</label>
                            <select name="dateFormat" class="form-select">
                                <?php foreach (['d M Y', 'Y-m-d', 'd/m/Y', 'm/d/Y'] as $df): ?>
                                    <option value="<?= esc($df) ?>" <?= $settings['dateFormat'] === $df ? 'selected' : '' ?>><?= esc($df) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Default Rows Per Page</label>
                            <select name="defaultRowsPerPage" class="form-select">
                                <?php foreach ([10, 25, 50, 100] as $rpp): ?>
                                    <option value="<?= $rpp ?>" <?= (int) $settings['defaultRowsPerPage'] === $rpp ? 'selected' : '' ?>><?= $rpp ?> rows</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary"><i data-lucide="save"></i> Save Settings</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Email / SMTP Configuration</h2>
                <span class="glx-badge <?= $mailConfigured ? 'glx-badge-success' : 'glx-badge-warning' ?>">
                    <?= $mailConfigured ? 'SMTP Configured' : 'Needs .env SMTP' ?>
                </span>
            </div>
            <div class="glx-card-body">
                <div class="glx-kv-row"><span class="glx-kv-label">SMTP Host</span><span class="glx-kv-value"><?= esc($mailHost) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Password Recovery</span><span class="glx-kv-value">Tokenized 1-hour expiry</span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Location Dataset</span><span class="glx-kv-value">36 States/UTs &middot; 725 Districts</span></div>
                <p class="glx-helper-text mt-2 mb-0">
                    Configure <code>email.SMTPHost</code>, <code>email.SMTPUser</code>, <code>email.SMTPPass</code>, and <code>email.SMTPPort</code> in your environment <code>.env</code> file to enable outbound password recovery emails.
                </p>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.getElementById('settingsForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    Glopixcel.clearFormErrors(this);
    const payload = Object.fromEntries(new FormData(this).entries());
    const res = await Glopixcel.apiFetch('/api/settings', { method: 'POST', body: JSON.stringify(payload) });
    if (res.ok && res.data?.success) {
        Glopixcel.toast(res.data.message, 'success');
    } else {
        Glopixcel.showFormErrors(this, res.data?.errors);
        Glopixcel.toast(res.data?.message || 'Unable to save settings.', 'error');
    }
});
</script>
<?= $this->endSection() ?>
