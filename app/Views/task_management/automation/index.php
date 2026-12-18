<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Workflow Automation Engine</h1>
        <p class="glx-page-subtitle">Loop-protected trigger-condition-action rules with execution audit logs</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newAutoModal"><i data-lucide="zap"></i> New Rule</button>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Configured Rules</h2></div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Rule Name</th><th>Trigger</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($rules as $r): ?>
                        <tr>
                            <td class="fw-medium"><?= esc($r['name']) ?></td>
                            <td><code><?= esc($r['trigger_event']) ?></code></td>
                            <td><span class="glx-badge <?= (int) $r['is_active'] === 1 ? 'glx-badge-success' : 'glx-badge-neutral' ?>"><?= (int) $r['is_active'] === 1 ? 'Active' : 'Disabled' ?></span></td>
                            <td class="text-end"><button type="button" class="btn btn-xs btn-outline-secondary" onclick="tmToggleAuto(<?= (int) $r['id'] ?>)">Toggle</button></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Execution Logs</h2></div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Rule</th><th>Task</th><th>Result</th><th>Time</th></tr></thead>
                    <tbody>
                        <?php if ($logs === []): ?>
                        <tr><td colspan="4" class="text-center py-3 glx-helper-text">No automation executions logged yet.</td></tr>
                        <?php else: foreach ($logs as $l): ?>
                        <tr>
                            <td><?= esc($l['rule_name'] ?? '-') ?></td>
                            <td><?= esc($l['task_code'] ?? '-') ?></td>
                            <td><code><?= esc($l['result_json'] ?? '-') ?></code></td>
                            <td><?= esc((string) $l['created_at']) ?></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="newAutoModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="newAutoForm">
            <div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Create Automation Rule</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-3">
                <div class="mb-2"><label class="form-label">Rule Name</label><input type="text" name="name" class="form-control" required></div>
                <div class="mb-2">
                    <label class="form-label">Trigger Event</label>
                    <select name="trigger_event" class="form-select">
                        <option value="task_created">Task Created</option>
                        <option value="task_assigned">Task Assigned</option>
                        <option value="status_changed">Status Changed</option>
                        <option value="due_approaching">Due Date Approaching</option>
                        <option value="task_overdue">Task Overdue</option>
                        <option value="task_completed">Task Completed</option>
                        <option value="milestone_completed">Milestone Completed</option>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label">Condition: Priority Equals (Optional)</label>
                    <select name="cond_priority" class="form-select"><option value="">Any Priority</option><option>Critical</option><option>High</option><option>Medium</option><option>Low</option></select>
                </div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="actNotifyMgr" checked><label class="form-check-label" for="actNotifyMgr">Notify Reporting Manager</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" id="actReqApp"><label class="form-check-label" for="actReqApp">Require Approval Automatically</label></div>
            </div>
            <div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Save Rule</button></div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$('#newAutoForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.callJson('/tm/automation', {
        method: 'POST',
        body: {
            name: $(this).find('[name="name"]').val(),
            trigger_event: $(this).find('[name="trigger_event"]').val(),
            conditions: { priority: $(this).find('[name="cond_priority"]').val() },
            actions: { notify_manager: $('#actNotifyMgr').is(':checked'), require_approval: $('#actReqApp').is(':checked') }
        }
    });
    if (res.success) window.location.reload();
});
async function tmToggleAuto(id) {
    const res = await Glopixcel.callJson(`/tm/automation/${id}/toggle`, { method: 'POST', body: {} });
    if (res.success) window.location.reload();
}
</script>
<?= $this->endSection() ?>
