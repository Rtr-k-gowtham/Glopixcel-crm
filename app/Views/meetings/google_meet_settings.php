<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= $this->include('meetings/_nav') ?>
<?php
$s           = $settings ?? [];
$workDays    = json_decode((string) ($s['working_days_json'] ?? '[1,2,3,4,5,6]'), true) ?: [1, 2, 3, 4, 5, 6];
$remMins     = json_decode((string) ($s['default_reminder_minutes_json'] ?? '[1440,60,15]'), true) ?: [1440, 60, 15];
$connectedGa = null;
foreach ($googleAccounts as $ga) {
    if ($ga['connection_status'] === 'connected') {
        $connectedGa = $ga;
        break;
    }
}
$wa = $whatsappCfg ?? [];
?>
<div class="glx-page-header">
    <div class="d-flex align-items-center gap-2">
        <img src="/assets/images/integrations/google_meet.svg" alt="Google Meet" style="width:28px;height:28px;">
        <div>
            <h1 class="glx-page-title mb-0">Google Meet &amp; WhatsApp Configuration</h1>
            <p class="glx-page-subtitle mb-0">Settings → Integrations → Google Meet · OAuth 2.0, Workspace Domain-Wide Delegation, Availability &amp; WhatsApp Templates</p>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="/automation/meetings" class="btn btn-outline-secondary btn-sm"><i data-lucide="zap"></i> Meeting Automation</a>
        <a href="/meetings/dashboard" class="btn btn-outline-secondary btn-sm"><i data-lucide="arrow-left"></i> Meetings</a>
    </div>
</div>

<!-- Navigation Tabs -->
<ul class="nav nav-tabs mb-3" style="font-size:12.5px;">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabGmAuth">Google Auth &amp; Accounts</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabGmSettings">Meeting &amp; Availability Rules</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabWaCloud" id="waSection">WhatsApp Cloud API &amp; Templates</button></li>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabGmGuide">Cloud &amp; Workspace Setup Guide</button></li>
</ul>

<div class="tab-content">
    <!-- TAB 1: GOOGLE AUTH & ACCOUNTS -->
    <div class="tab-pane fade show active" id="tabGmAuth">
        <div class="row g-3 mb-3">
            <!-- Connection Status Overview -->
            <div class="col-12 col-lg-5">
                <div class="glx-card p-3 h-100" style="font-size:12.5px;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="fw-semibold" style="font-size:13.5px;">Method 1 — Google OAuth 2.0</span>
                        <?php if ($connectedGa): ?>
                            <span class="glx-badge glx-badge-success">Connected</span>
                        <?php elseif ($oauthConfigured): ?>
                            <span class="glx-badge glx-badge-warning">Not Connected</span>
                        <?php else: ?>
                            <span class="glx-badge glx-badge-error">Credentials Missing</span>
                        <?php endif; ?>
                    </div>
                    <p class="glx-helper-text mb-3">Recommended for individual Gmail or Workspace employee accounts. Requests offline refresh token using Google Calendar v3 scopes (`calendar.events`, `calendar.readonly`, `userinfo.email`).</p>

                    <?php if (! $oauthConfigured): ?>
                        <div class="alert alert-warning py-2 px-2 mb-3" style="font-size:12px;">
                            <strong>Setup Required:</strong> Set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in `.env`, then authorize redirect URI:
                            <div class="mt-1"><code><?= esc($redirectUri) ?></code></div>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="/integrations/google/connect" class="btn btn-primary btn-sm">
                            <i data-lucide="link"></i> <?= $connectedGa ? 'Connect / Add Another Account' : 'Connect Google Account' ?>
                        </a>
                        <?php if ($connectedGa): ?>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnGmTestConn" data-account-id="<?= (int) $connectedGa['id'] ?>">Test Connection</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnGmSyncNow">Sync Calendar Now</button>
                        <?php endif; ?>
                    </div>

                    <?php if ($connectedGa): ?>
                        <div class="mt-3 pt-2 border-top glx-helper-text">
                            <div><strong>Active Organizer:</strong> <?= esc($connectedGa['google_email']) ?></div>
                            <div><strong>Auth Method:</strong> <?= esc(strtoupper((string) ($connectedGa['authentication_type'] ?? 'oauth2'))) ?> · <strong>Calendar:</strong> <?= esc($connectedGa['calendar_id']) ?></div>
                            <div><strong>Last Synced:</strong> <?= esc($connectedGa['last_sync_at'] ?: 'Never') ?> · <strong>Health:</strong> <?= esc($connectedGa['last_error'] ?: 'Healthy') ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Method 2: Workspace Service Account DWD -->
            <div class="col-12 col-lg-7">
                <div class="glx-card p-3 h-100" style="font-size:12.5px;">
                    <div class="fw-semibold mb-1" style="font-size:13.5px;">Method 2 — Google Workspace Service Account (Domain-Wide Delegation)</div>
                    <p class="glx-helper-text mb-2">Use a Workspace Service Account with Domain-Wide Delegation to impersonate an authorized company organizer email (never standalone without impersonation). JSON credentials are encrypted at rest and never exposed in UI.</p>
                    <form id="gmServiceAccForm">
                        <div class="row g-2">
                            <div class="col-md-7">
                                <label class="form-label mb-1">Workspace Organizer Email to Impersonate <span class="text-danger">*</span></label>
                                <input type="email" id="saImpersonatedEmail" class="form-control form-control-sm" placeholder="sales@yourcompany.com" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label mb-1">Default Calendar ID</label>
                                <input type="text" id="saCalendarId" class="form-control form-control-sm" value="primary">
                            </div>
                            <div class="col-12">
                                <label class="form-label mb-1">Service Account JSON <span class="glx-helper-text">(Leave blank to use `GOOGLE_SERVICE_ACCOUNT_JSON` env file path)</span></label>
                                <textarea id="saJsonKey" rows="3" class="form-control form-control-sm font-monospace" placeholder='{"type": "service_account", "project_id": "...", ...}'></textarea>
                            </div>
                            <div class="col-12 d-flex justify-content-end">
                                <button type="submit" class="btn btn-outline-primary btn-sm" id="btnSaSave">Save &amp; Verify Workspace Delegation</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Connected Google Accounts Table -->
        <div class="glx-card">
            <div class="p-2 px-3 border-bottom fw-semibold" style="font-size:13px;">Connected Google Accounts (<?= count($googleAccounts) ?>)</div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="font-size:12px;">
                    <thead><tr><th>Account</th><th>Method</th><th>Organizer CRM User</th><th>Calendar</th><th>Status</th><th>Last Sync</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        <?php if (empty($googleAccounts)): ?>
                            <tr><td colspan="7" class="text-center glx-helper-text py-3">No Google accounts connected yet.</td></tr>
                        <?php else: foreach ($googleAccounts as $ga): ?>
                            <tr>
                                <td class="fw-medium"><?= esc($ga['google_email']) ?></td>
                                <td><span class="glx-badge glx-badge-neutral text-uppercase"><?= esc($ga['authentication_type'] ?? 'oauth2') ?></span></td>
                                <td><?= esc($ga['crm_user_name'] ?: ('User #' . $ga['user_id'])) ?></td>
                                <td><code><?= esc($ga['calendar_id']) ?></code></td>
                                <td><span class="glx-badge <?= $ga['connection_status'] === 'connected' ? 'glx-badge-success' : 'glx-badge-error' ?>"><?= esc($ga['connection_status']) ?></span></td>
                                <td><?= esc($ga['last_sync_at'] ?: '—') ?></td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 btn-ga-test" data-id="<?= (int) $ga['id'] ?>" style="height:24px;font-size:11px;">Test</button>
                                    <?php if ($ga['connection_status'] === 'connected'): ?>
                                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-ga-disconnect" data-id="<?= (int) $ga['id'] ?>" style="height:24px;font-size:11px;">Disconnect</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: MEETING & AVAILABILITY CONFIGURATION -->
    <div class="tab-pane fade" id="tabGmSettings">
        <form id="gmSettingsForm" class="glx-card p-3" style="font-size:12.5px;">
            <div class="row g-3">
                <div class="col-md-3">
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" id="cfgEnabled" <?= ! empty($s['enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-medium" for="cfgEnabled">Enable Google Meet Module</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" id="cfgAutoCreate" <?= ! empty($s['auto_create_enabled']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-medium" for="cfgAutoCreate">Auto Meeting Creation (Rules)</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" id="cfgConflict" <?= ! empty($s['enable_conflict_detection']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="cfgConflict">Conflict &amp; FreeBusy Check</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-check form-switch mt-2">
                        <input class="form-check-input" type="checkbox" id="cfgCalSync" <?= ! empty($s['enable_calendar_sync']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="cfgCalSync">2-Way Calendar Sync</label>
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="form-label mb-1">Default Duration</label>
                    <select id="cfgDuration" class="form-select form-select-sm">
                        <?php foreach ([15, 30, 45, 60, 90] as $d): ?>
                            <option value="<?= $d ?>" <?= (int) ($s['default_duration_minutes'] ?? 30) === $d ? 'selected' : '' ?>><?= $d ?> Minutes</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Default Timezone</label>
                    <select id="cfgTz" class="form-select form-select-sm">
                        <?php foreach (['Asia/Kolkata', 'UTC', 'Asia/Dubai', 'Asia/Singapore', 'Europe/London', 'America/New_York'] as $tz): ?>
                            <option value="<?= esc($tz) ?>" <?= ($s['default_timezone'] ?? 'Asia/Kolkata') === $tz ? 'selected' : '' ?>><?= esc($tz) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Default Organizer</label>
                    <select id="cfgOrgId" class="form-select form-select-sm">
                        <option value="">Auto (Lead Owner)</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= (int) ($s['default_organizer_id'] ?? 0) === (int) $u['id'] ? 'selected' : '' ?>><?= esc($u['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Default Title Template</label>
                    <input type="text" id="cfgTitleTpl" class="form-control form-control-sm" value="<?= esc((string) ($s['default_title_template'] ?? '{{meeting_type}} - {{company_name}}')) ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label mb-1">Working Days</label>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $dn => $dl): ?>
                            <label class="form-check form-check-inline mb-0">
                                <input type="checkbox" class="form-check-input cfg-workday" value="<?= $dn ?>" <?= in_array($dn, $workDays, true) ? 'checked' : '' ?>>
                                <span class="form-check-label"><?= $dl ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Work Start – End</label>
                    <div class="d-flex gap-1">
                        <input type="time" id="cfgWorkStart" class="form-control form-control-sm" value="<?= esc(substr((string) ($s['work_start_time'] ?? '09:30'), 0, 5)) ?>">
                        <input type="time" id="cfgWorkEnd" class="form-control form-control-sm" value="<?= esc(substr((string) ($s['work_end_time'] ?? '18:30'), 0, 5)) ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Break Start – End (Optional)</label>
                    <div class="d-flex gap-1">
                        <input type="time" id="cfgBreakStart" class="form-control form-control-sm" value="<?= esc(substr((string) ($s['break_start_time'] ?? ''), 0, 5)) ?>">
                        <input type="time" id="cfgBreakEnd" class="form-control form-control-sm" value="<?= esc(substr((string) ($s['break_end_time'] ?? ''), 0, 5)) ?>">
                    </div>
                </div>

                <div class="col-md-3">
                    <label class="form-label mb-1">Buffer Time (Min)</label>
                    <input type="number" id="cfgBuffer" class="form-control form-control-sm" min="0" value="<?= (int) ($s['buffer_minutes'] ?? 15) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Min Notice (Min)</label>
                    <input type="number" id="cfgNotice" class="form-control form-control-sm" min="0" value="<?= (int) ($s['min_notice_minutes'] ?? 30) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Max Advance Days</label>
                    <input type="number" id="cfgAdvance" class="form-control form-control-sm" min="1" value="<?= (int) ($s['max_advance_days'] ?? 30) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label mb-1">Default Reminders</label>
                    <div class="d-flex flex-wrap gap-2 mt-1">
                        <?php foreach ([1440 => '24h', 60 => '1h', 15 => '15m'] as $rm => $rl): ?>
                            <label class="form-check form-check-inline mb-0">
                                <input type="checkbox" class="form-check-input cfg-rem" value="<?= $rm ?>" <?= in_array($rm, $remMins, true) ? 'checked' : '' ?>>
                                <span class="form-check-label"><?= $rl ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" id="cfgEmailInv" <?= ! empty($s['enable_email_invitations']) ? 'checked' : '' ?>><label class="form-check-label" for="cfgEmailInv">Enable Email &amp; Calendar Invitations by Default</label></div></div>
                <div class="col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" id="cfgWaNotif" <?= ! empty($s['enable_whatsapp_notifications']) ? 'checked' : '' ?>><label class="form-check-label" for="cfgWaNotif">Enable WhatsApp Notifications by Default</label></div></div>
                <div class="col-md-4"><div class="form-check"><input class="form-check-input" type="checkbox" id="cfgRem" <?= ! empty($s['enable_reminders']) ? 'checked' : '' ?>><label class="form-check-label" for="cfgRem">Enable Automatic Reminders</label></div></div>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3 pt-2 border-top">
                <button type="submit" class="btn btn-primary btn-sm" id="btnSaveGmSettings">Save Meeting Settings</button>
            </div>
        </form>
    </div>

    <!-- TAB 3: WHATSAPP CLOUD API -->
    <div class="tab-pane fade" id="tabWaCloud">
        <form id="waSettingsForm" class="glx-card p-3" style="font-size:12.5px;">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="fw-semibold" style="font-size:13.5px;">WhatsApp Cloud API Configuration (Shared Integration Vault)</div>
                <span class="glx-badge <?= ! empty($wa['configured']) ? 'glx-badge-success' : 'glx-badge-warning' ?>">
                    <?= ! empty($wa['configured']) ? 'Configured' : 'Credentials Pending' ?>
                </span>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-md-4">
                    <label class="form-label mb-1">Phone Number ID <span class="text-danger">*</span></label>
                    <input type="text" id="waPhoneNumberId" class="form-control form-control-sm" value="<?= esc((string) ($wa['phone_number_id'] ?? '')) ?>" placeholder="104920192837123" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1">WhatsApp Business Account ID (WABA)</label>
                    <input type="text" id="waWabaId" class="form-control form-control-sm" value="<?= esc((string) ($wa['business_account_id'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label mb-1">Permanent Access Token <?= ! empty($wa['has_access_token']) ? '<span class="text-success">(Encrypted & Saved)</span>' : '' ?></label>
                    <input type="password" id="waAccessToken" class="form-control form-control-sm" placeholder="<?= ! empty($wa['has_access_token']) ? 'Leave blank to keep existing token' : 'EAAG...' ?>">
                </div>
            </div>
            <div class="fw-semibold mb-2">Approved Template Names &amp; Preview Bodies</div>
            <div class="row g-2">
                <?php foreach (['confirmation' => 'Meeting Confirmation', 'reminder' => 'Meeting Reminder', 'rescheduled' => 'Rescheduled Meeting', 'cancelled' => 'Cancelled Meeting'] as $tk => $tl):
                    $tObj = $wa['templates'][$tk] ?? [];
                ?>
                    <div class="col-md-6">
                        <div class="p-2 border rounded bg-light">
                            <div class="fw-medium mb-1"><?= esc($tl) ?></div>
                            <div class="row g-1 mb-1">
                                <div class="col-8"><input type="text" class="form-control form-control-sm wa-tpl-name" data-key="<?= $tk ?>" value="<?= esc((string) ($tObj['template_name'] ?? 'meeting_' . $tk)) ?>" placeholder="Approved Meta Template Name"></div>
                                <div class="col-4"><input type="text" class="form-control form-control-sm wa-tpl-lang" data-key="<?= $tk ?>" value="<?= esc((string) ($tObj['language'] ?? 'en')) ?>" placeholder="en"></div>
                            </div>
                            <textarea rows="3" class="form-control form-control-sm wa-tpl-body" data-key="<?= $tk ?>"><?= esc((string) ($tObj['body'] ?? '')) ?></textarea>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="d-flex justify-content-end mt-3 pt-2 border-top">
                <button type="submit" class="btn btn-primary btn-sm" id="btnSaveWaSettings">Save WhatsApp Cloud Settings</button>
            </div>
        </form>
    </div>

    <!-- TAB 4: GOOGLE CLOUD SETUP GUIDE -->
    <div class="tab-pane fade" id="tabGmGuide">
        <div class="glx-card p-3" style="font-size:12.5px;">
            <h6 class="fw-semibold">Google Cloud, OAuth 2.0 &amp; Workspace Domain-Wide Delegation Checklist</h6>
            <ol class="mb-3">
                <li>In Google Cloud Console, enable <strong>Google Calendar API</strong> in your CRM project.</li>
                <li>Configure OAuth Consent Screen &amp; create OAuth 2.0 Web Client credentials; set <code>GOOGLE_CLIENT_ID</code> and <code>GOOGLE_CLIENT_SECRET</code> in <code>.env</code>.</li>
                <li>Add Authorized Redirect URI: <code><?= esc($redirectUri) ?></code>.</li>
                <li>(Optional for Workspace organizations) Create Service Account JSON key, enable <strong>Domain-Wide Delegation</strong> in Google Admin Console (`admin.google.com`) with Client ID and scopes: <code>https://www.googleapis.com/auth/calendar.events</code>, <code>https://www.googleapis.com/auth/calendar.readonly</code>.</li>
                <li>Set cron jobs every minute / 5 minutes:<br>
                    <code>* * * * * php /path/to/spark meetings:process-reminders</code><br>
                    <code>*/5 * * * * php /path/to/spark meetings:sync-calendar</code><br>
                    <code>*/5 * * * * php /path/to/spark meetings:retry-failed</code>
                </li>
            </ol>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.getElementById('gmServiceAccForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const btn = document.getElementById('btnSaSave');
        Glopixcel.setLoading(btn, true, 'Verifying...');
        const res = await Glopixcel.apiFetch('/integrations/google/service-account', {
            method: 'POST',
            body: JSON.stringify({
                impersonated_email: document.getElementById('saImpersonatedEmail').value,
                calendar_id: document.getElementById('saCalendarId').value,
                service_account_json: document.getElementById('saJsonKey').value
            })
        });
        Glopixcel.setLoading(btn, false);
        Glopixcel.toast(res.data?.message || 'Done.', res.ok && res.data?.success ? 'success' : 'error');
        if (res.ok && res.data?.success) setTimeout(() => window.location.reload(), 700);
    });

    document.querySelectorAll('.btn-ga-test, #btnGmTestConn').forEach(btn => {
        btn.addEventListener('click', async function () {
            const id = this.dataset.id || this.dataset.accountId;
            const res = await Glopixcel.apiFetch('/integrations/google/test', { method: 'POST', body: JSON.stringify({ account_id: id }) });
            Glopixcel.toast(res.data?.message || 'Test completed.', res.ok && res.data?.success ? 'success' : 'error');
        });
    });

    document.getElementById('btnGmSyncNow')?.addEventListener('click', async () => {
        const res = await Glopixcel.apiFetch('/integrations/google/sync', { method: 'POST', body: JSON.stringify({}) });
        Glopixcel.toast(res.data?.message || 'Sync complete.', res.ok && res.data?.success ? 'success' : 'error');
    });

    document.querySelectorAll('.btn-ga-disconnect').forEach(btn => {
        btn.addEventListener('click', async function () {
            const id = this.dataset.id;
            const res = await Glopixcel.apiFetch('/integrations/google/disconnect', { method: 'POST', body: JSON.stringify({ account_id: id }) });
            Glopixcel.toast(res.data?.message || 'Disconnected.', res.ok && res.data?.success ? 'success' : 'error');
            if (res.ok && res.data?.success) setTimeout(() => window.location.reload(), 600);
        });
    });

    document.getElementById('gmSettingsForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const btn = document.getElementById('btnSaveGmSettings');
        Glopixcel.setLoading(btn, true, 'Saving...');
        const payload = {
            enabled: document.getElementById('cfgEnabled').checked ? 1 : 0,
            auto_create_enabled: document.getElementById('cfgAutoCreate').checked ? 1 : 0,
            enable_conflict_detection: document.getElementById('cfgConflict').checked ? 1 : 0,
            enable_calendar_sync: document.getElementById('cfgCalSync').checked ? 1 : 0,
            default_duration_minutes: document.getElementById('cfgDuration').value,
            default_timezone: document.getElementById('cfgTz').value,
            default_organizer_id: document.getElementById('cfgOrgId').value,
            default_title_template: document.getElementById('cfgTitleTpl').value,
            working_days: Array.from(document.querySelectorAll('.cfg-workday:checked')).map(c => c.value),
            work_start_time: document.getElementById('cfgWorkStart').value,
            work_end_time: document.getElementById('cfgWorkEnd').value,
            break_start_time: document.getElementById('cfgBreakStart').value,
            break_end_time: document.getElementById('cfgBreakEnd').value,
            buffer_minutes: document.getElementById('cfgBuffer').value,
            min_notice_minutes: document.getElementById('cfgNotice').value,
            max_advance_days: document.getElementById('cfgAdvance').value,
            default_reminder_minutes: Array.from(document.querySelectorAll('.cfg-rem:checked')).map(c => c.value),
            enable_email_invitations: document.getElementById('cfgEmailInv').checked ? 1 : 0,
            enable_whatsapp_notifications: document.getElementById('cfgWaNotif').checked ? 1 : 0,
            enable_reminders: document.getElementById('cfgRem').checked ? 1 : 0
        };
        const res = await Glopixcel.apiFetch('/api/meeting-settings', { method: 'POST', body: JSON.stringify(payload) });
        Glopixcel.setLoading(btn, false);
        Glopixcel.toast(res.data?.message || 'Settings saved.', res.ok && res.data?.success ? 'success' : 'error');
    });

    document.getElementById('waSettingsForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const btn = document.getElementById('btnSaveWaSettings');
        Glopixcel.setLoading(btn, true, 'Saving...');
        const templates = {};
        document.querySelectorAll('.wa-tpl-name').forEach(el => {
            const k = el.dataset.key;
            templates[k] = {
                template_name: el.value,
                language: document.querySelector('.wa-tpl-lang[data-key="' + k + '"]')?.value || 'en',
                body: document.querySelector('.wa-tpl-body[data-key="' + k + '"]')?.value || ''
            };
        });
        const res = await Glopixcel.apiFetch('/integrations/whatsapp/save', {
            method: 'POST',
            body: JSON.stringify({
                phone_number_id: document.getElementById('waPhoneNumberId').value,
                business_account_id: document.getElementById('waWabaId').value,
                access_token: document.getElementById('waAccessToken').value,
                templates
            })
        });
        Glopixcel.setLoading(btn, false);
        Glopixcel.toast(res.data?.message || 'Saved.', res.ok && res.data?.success ? 'success' : 'error');
    });

    if (window.location.hash === '#waSection') {
        const t = document.getElementById('waSection');
        if (t && window.bootstrap) bootstrap.Tab.getOrCreateInstance(t).show();
    }
});
</script>
<?= $this->endSection() ?>
