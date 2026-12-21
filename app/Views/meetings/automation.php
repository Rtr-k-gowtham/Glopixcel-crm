<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= $this->include('meetings/_nav') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Meeting Automation Rules</h1>
        <p class="glx-page-subtitle">Automatically create Google Meet events &amp; dispatch WhatsApp / Calendar invites based on lead triggers (with idempotency protection).</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="/integrations/google-meet" class="btn btn-outline-secondary btn-sm"><i data-lucide="settings"></i> Google Meet Settings</a>
        <button type="button" class="btn btn-primary btn-sm" id="btnAddRule"><i data-lucide="plus"></i> New Automation Rule</button>
    </div>
</div>

<!-- Rules List -->
<div class="glx-card mb-3">
    <div class="p-2 px-3 border-bottom fw-semibold" style="font-size:13px;">Configured Rules (<?= count($rules) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" style="font-size:12.5px;">
            <thead><tr><th>Priority</th><th>Rule Name</th><th>Trigger</th><th>Conditions</th><th>Actions</th><th>Status</th><th class="text-end">Manage</th></tr></thead>
            <tbody>
                <?php if (empty($rules)): ?>
                    <tr><td colspan="7" class="text-center glx-helper-text py-4">No automation rules configured yet.</td></tr>
                <?php else: foreach ($rules as $r):
                    $cond = json_decode((string) $r['conditions_json'], true) ?: [];
                    $act  = json_decode((string) $r['actions_json'], true) ?: [];
                ?>
                    <tr>
                        <td><span class="glx-badge glx-badge-neutral">#<?= (int) $r['priority'] ?></span></td>
                        <td class="fw-medium"><?= esc($r['rule_name']) ?></td>
                        <td><span class="glx-badge glx-badge-info"><?= esc($triggers[$r['trigger_type']] ?? $r['trigger_type']) ?></span></td>
                        <td class="glx-helper-text">
                            <?= ! empty($cond['lead_source']) ? 'Source: ' . esc($cond['lead_source']) . ' ' : '' ?>
                            <?= ! empty($cond['lead_status']) ? 'Stage: ' . esc($cond['lead_status']) . ' ' : '' ?>
                            <?= ! empty($cond['require_preferred_datetime']) ? '· Require Slot ' : '' ?>
                            <?= ! empty($cond['require_whatsapp_consent']) ? '· WA Consent ' : '' ?>
                        </td>
                        <td class="glx-helper-text">
                            <?= ! empty($act['create_google_meet']) ? 'Google Meet ' : '' ?>
                            <?= ! empty($act['send_whatsapp']) ? '+ WhatsApp ' : '' ?>
                            <?= ! empty($act['send_calendar_invite']) ? '+ Cal Invite ' : '' ?>
                            <?= ! empty($act['create_pending_task_if_missing_time']) ? '· Fallback Task' : '' ?>
                        </td>
                        <td>
                            <div class="form-check form-switch mb-0">
                                <input class="form-check-input btn-toggle-rule" type="checkbox" data-id="<?= (int) $r['id'] ?>" <?= (int) $r['is_active'] === 1 ? 'checked' : '' ?>>
                            </div>
                        </td>
                        <td class="text-end">
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 btn-test-rule" data-id="<?= (int) $r['id'] ?>" style="height:24px;font-size:11px;">Dry-Run Test</button>
                            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-del-rule" data-id="<?= (int) $r['id'] ?>" style="height:24px;font-size:11px;">Delete</button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Execution History -->
<div class="glx-card">
    <div class="p-2 px-3 border-bottom fw-semibold" style="font-size:13px;">Recent Rule Execution History (<?= count($executions) ?>)</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0" style="font-size:12px;">
            <thead><tr><th>Time</th><th>Rule</th><th>Trigger</th><th>Lead</th><th>Result</th><th>Details</th></tr></thead>
            <tbody>
                <?php if (empty($executions)): ?>
                    <tr><td colspan="6" class="text-center glx-helper-text py-3">No rule executions logged yet.</td></tr>
                <?php else: foreach ($executions as $ex): ?>
                    <tr>
                        <td><?= esc($ex['executed_at'] ?? $ex['created_at'] ?? '') ?></td>
                        <td class="fw-medium"><?= esc($ex['rule_name'] ?: ('Rule #' . $ex['rule_id'])) ?></td>
                        <td><?= esc($triggers[$ex['trigger_event'] ?? ''] ?? ($ex['trigger_event'] ?? '')) ?></td>
                        <td><?= esc(($ex['lead_code'] ?? '') . ' ' . ($ex['company_name'] ?? '')) ?></td>
                        <td><span class="glx-badge <?= $ex['execution_status'] === 'executed' ? 'glx-badge-success' : ($ex['execution_status'] === 'failed' ? 'glx-badge-error' : 'glx-badge-warning') ?>"><?= esc($ex['execution_status']) ?></span></td>
                        <td class="glx-helper-text"><?= esc($ex['message'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Rule Modal -->
<div class="modal fade" id="ruleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:520px;">
        <div class="modal-content">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title mb-0 fw-semibold">Create Meeting Automation Rule</h6>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <form id="ruleForm">
                <div class="modal-body p-3" style="font-size:12.5px;">
                    <div class="row g-2">
                        <div class="col-8">
                            <label class="form-label mb-1">Rule Name <span class="text-danger">*</span></label>
                            <input type="text" id="rName" class="form-control form-control-sm" placeholder="Auto Google Meet on Demo Confirmed" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label mb-1">Priority</label>
                            <input type="number" id="rPriority" class="form-control form-control-sm" value="10" min="1">
                        </div>
                        <div class="col-12">
                            <label class="form-label mb-1">Trigger Event</label>
                            <select id="rTrigger" class="form-select form-select-sm">
                                <?php foreach ($triggers as $tk => $tl): ?>
                                    <option value="<?= esc($tk) ?>"><?= esc($tl) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Condition: Lead Source</label>
                            <select id="cSource" class="form-select form-select-sm">
                                <option value="">Any Source</option>
                                <option value="meta_lead_ads">Meta Lead Ads</option>
                                <option value="google_sheets">Google Sheets</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Condition: Lead Stage</label>
                            <input type="text" id="cStage" class="form-control form-control-sm" placeholder="e.g. Demo Confirmed">
                        </div>
                        <div class="col-12">
                            <div class="form-check"><input class="form-check-input" type="checkbox" id="cReqSlot" checked><label class="form-check-label" for="cReqSlot">Require Preferred Date &amp; Time</label></div>
                            <div class="form-check"><input class="form-check-input" type="checkbox" id="cReqWa"><label class="form-check-label" for="cReqWa">Require WhatsApp Opt-In</label></div>
                        </div>
                        <div class="col-12 border-top pt-2 mt-2">
                            <div class="fw-semibold mb-1">Actions</div>
                            <div class="row g-1">
                                <div class="col-6"><div class="form-check"><input class="form-check-input" type="checkbox" id="aMeet" checked><label class="form-check-label" for="aMeet">Create Google Meet Link</label></div></div>
                                <div class="col-6"><div class="form-check"><input class="form-check-input" type="checkbox" id="aCal" checked><label class="form-check-label" for="aCal">Send Calendar Invite</label></div></div>
                                <div class="col-6"><div class="form-check"><input class="form-check-input" type="checkbox" id="aWa"><label class="form-check-label" for="aWa">Send WhatsApp Confirmation</label></div></div>
                                <div class="col-6"><div class="form-check"><input class="form-check-input" type="checkbox" id="aTask" checked><label class="form-check-label" for="aTask">Create Task if Time Missing</label></div></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btnRuleSubmit">Save Rule</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const rModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('ruleModal'));
    document.getElementById('btnAddRule')?.addEventListener('click', () => rModal.show());

    document.getElementById('ruleForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const btn = document.getElementById('btnRuleSubmit');
        Glopixcel.setLoading(btn, true, 'Saving...');
        const res = await Glopixcel.apiFetch('/api/meeting-automation', {
            method: 'POST',
            body: JSON.stringify({
                rule_name: document.getElementById('rName').value,
                priority: document.getElementById('rPriority').value,
                trigger_type: document.getElementById('rTrigger').value,
                conditions: {
                    lead_source: document.getElementById('cSource').value || null,
                    lead_status: document.getElementById('cStage').value || null,
                    require_preferred_datetime: document.getElementById('cReqSlot').checked,
                    require_whatsapp_consent: document.getElementById('cReqWa').checked
                },
                actions: {
                    create_google_meet: document.getElementById('aMeet').checked,
                    send_calendar_invite: document.getElementById('aCal').checked,
                    send_whatsapp: document.getElementById('aWa').checked,
                    create_pending_task_if_missing_time: document.getElementById('aTask').checked,
                    notify_employee: true
                }
            })
        });
        Glopixcel.setLoading(btn, false);
        Glopixcel.toast(res.data?.message || 'Rule saved.', res.ok && res.data?.success ? 'success' : 'error');
        if (res.ok && res.data?.success) setTimeout(() => window.location.reload(), 600);
    });

    document.querySelectorAll('.btn-toggle-rule').forEach(cb => {
        cb.addEventListener('change', async function () {
            const res = await Glopixcel.apiFetch('/api/meeting-automation/' + this.dataset.id + '/toggle', { method: 'POST', body: JSON.stringify({}) });
            Glopixcel.toast(res.data?.message || 'Updated.', res.ok ? 'success' : 'error');
        });
    });

    document.querySelectorAll('.btn-test-rule').forEach(btn => {
        btn.addEventListener('click', async function () {
            const res = await Glopixcel.apiFetch('/api/meeting-automation/' + this.dataset.id + '/test', { method: 'POST', body: JSON.stringify({}) });
            Swal.fire({
                title: 'Rule Dry-Run Result',
                text: res.data?.message || (res.data?.data?.matched ? 'Matched conditions.' : 'Conditions did not match sample lead.'),
                icon: res.ok && res.data?.data?.matched ? 'success' : 'info'
            });
        });
    });

    document.querySelectorAll('.btn-del-rule').forEach(btn => {
        btn.addEventListener('click', async function () {
            const res = await Glopixcel.apiFetch('/api/meeting-automation/' + this.dataset.id, { method: 'DELETE' });
            Glopixcel.toast(res.data?.message || 'Deleted.', res.ok ? 'success' : 'error');
            if (res.ok) setTimeout(() => window.location.reload(), 500);
        });
    });
});
</script>
<?= $this->endSection() ?>
