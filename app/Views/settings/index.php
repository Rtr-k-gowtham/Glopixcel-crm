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
        <div class="glx-card mb-3">
            <div class="glx-card-header">
                <h2 class="glx-section-title">External Integrations</h2>
                <a href="/integrations" class="btn btn-soft-primary btn-sm">Open Hub</a>
            </div>
            <div class="glx-card-body">
                <p class="glx-helper-text mb-0" style="font-size:12px;">
                    Connect <strong>Meta Lead Ads</strong> (Facebook &amp; Instagram) and <strong>Google Sheets</strong> to sync leads automatically.
                </p>
            </div>
        </div>

        <div class="glx-card mb-3">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Mobile &amp; Desktop App (PWA)</h2>
                <span class="glx-badge glx-badge-neutral" id="pwaStatusBadge">Checking...</span>
            </div>
            <div class="glx-card-body">
                <div class="d-flex align-items-center gap-3 mb-2">
                    <img src="/assets/images/pwa-icon-192.png" alt="Glopixcel CRM" style="width:44px;height:44px;border-radius:10px;border:1px solid var(--glx-border);">
                    <div>
                        <div class="fw-semibold" style="font-size:13px;">Install Glopixcel CRM</div>
                        <div class="glx-helper-text">Launch full-screen on Android, iOS, or Desktop with quick home-screen access.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap mt-2">
                    <button type="button" class="btn btn-primary btn-sm" id="btnPwaInstall">
                        <i data-lucide="smartphone"></i> Install App
                    </button>
                </div>
                <p class="glx-helper-text mt-2 mb-0" id="pwaInstallHint">
                    Click <strong>Install App</strong> to add Glopixcel CRM to your device. On iPhone/iPad Safari, tap <strong>Share &rarr; Add to Home Screen</strong>.
                </p>
            </div>
        </div>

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

(function () {
    const btn = document.getElementById('btnPwaInstall');
    const badge = document.getElementById('pwaStatusBadge');
    const hint = document.getElementById('pwaInstallHint');
    if (!btn || !badge) return;

    function syncPwaUi() {
        const pwa = window.GlopixcelPwa || {};
        if (pwa.isInstalled) {
            badge.className = 'glx-badge glx-badge-success';
            badge.textContent = 'Installed';
            btn.disabled = true;
            btn.innerHTML = '<i data-lucide="check-circle-2"></i> App Installed';
            if (hint) hint.textContent = 'Glopixcel CRM is already installed and running as an app on this device.';
        } else if (pwa.deferredPrompt) {
            badge.className = 'glx-badge glx-badge-primary';
            badge.textContent = 'Ready to Install';
            btn.disabled = false;
            btn.innerHTML = '<i data-lucide="download"></i> Install App';
            if (hint) hint.textContent = 'Click Install App to add Glopixcel CRM to your home screen or desktop.';
        } else {
            badge.className = 'glx-badge glx-badge-info';
            badge.textContent = 'Browser Menu';
            btn.disabled = false;
            btn.innerHTML = '<i data-lucide="smartphone"></i> Install App';
        }
        if (window.Glopixcel?.refreshIcons) window.Glopixcel.refreshIcons();
    }

    btn.addEventListener('click', async function () {
        const res = await window.Glopixcel.promptPwaInstall();
        if (res.status === 'accepted') {
            Glopixcel.toast('Glopixcel CRM installed!', 'success');
        } else if (res.status === 'unavailable') {
            Glopixcel.toast('Use your browser menu ("Install App" / "Add to Home Screen") to install.', 'warning');
        }
        syncPwaUi();
    });

    window.addEventListener('glx:pwa-state', syncPwaUi);
    syncPwaUi();
})();
</script>
<?= $this->endSection() ?>
