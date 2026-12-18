<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Recurring Tasks</h1>
        <p class="glx-page-subtitle">Automated recurring schedules with holiday policies &amp; idempotent CLI generation</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newRecurrenceModal"><i data-lucide="plus"></i> New Rule</button>
</div>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Rule Title</th>
                    <th>Frequency</th>
                    <th>Interval</th>
                    <th>Holiday Policy</th>
                    <th>Next Run</th>
                    <th>Generated</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rules === []): ?>
                <tr><td colspan="8" class="text-center py-4 glx-helper-text">No recurring task templates configured.</td></tr>
                <?php else: foreach ($rules as $r): ?>
                <tr>
                    <td class="fw-medium"><?= esc($r['title']) ?></td>
                    <td><?= ucfirst(esc($r['frequency'])) ?></td>
                    <td>Every <?= (int) $r['interval_value'] ?></td>
                    <td><?= esc($r['holiday_policy']) ?></td>
                    <td><?= esc($r['next_run_date'] ?: '-') ?></td>
                    <td><?= (int) $r['occurrences_generated'] ?><?= $r['max_occurrences'] ? ' / ' . (int) $r['max_occurrences'] : '' ?></td>
                    <td><span class="glx-badge glx-badge-<?= $r['status'] === 'Active' ? 'success' : 'neutral' ?>"><?= esc($r['status']) ?></span></td>
                    <td class="text-end">
                        <?php if ($r['status'] === 'Active'): ?>
                            <button type="button" class="btn btn-xs btn-outline-warning" onclick="tmToggleRec(<?= (int) $r['id'] ?>, 'Paused')">Pause</button>
                        <?php elseif ($r['status'] === 'Paused'): ?>
                            <button type="button" class="btn btn-xs btn-outline-success" onclick="tmToggleRec(<?= (int) $r['id'] ?>, 'Active')">Resume</button>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="newRecurrenceModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="newRecurrenceForm">
            <div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Create Recurring Task Rule</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-3">
                <div class="mb-2"><label class="form-label">Task Title <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" required></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label">Frequency</label><select name="frequency" class="form-select"><option value="daily">Daily</option><option value="weekly" selected>Weekly</option><option value="monthly">Monthly</option><option value="yearly">Yearly</option></select></div>
                    <div class="col-6"><label class="form-label">Interval</label><input type="number" min="1" name="interval_value" class="form-control" value="1"></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label">Start Date</label><input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-6"><label class="form-label">Due Offset (Days)</label><input type="number" min="0" name="due_offset_days" class="form-control" value="2"></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label">Default Assignee</label>
                        <select name="primary_assignee_id" class="form-select">
                            <option value="">Unassigned</option>
                            <?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['full_name'] ?: $e['username']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6"><label class="form-label">Holiday Policy</label><select name="holiday_policy" class="form-select"><option value="skip_to_next_working">Move to next working day</option><option value="skip_occurrence">Skip occurrence</option><option value="run_anyway">Run anyway</option></select></div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Save Rule</button></div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$('#newRecurrenceForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.callJson('/tm/recurrence', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) window.location.reload();
});
async function tmToggleRec(id, status) {
    const res = await Glopixcel.callJson(`/tm/recurrence/${id}/status`, { method: 'POST', body: { status } });
    if (res.success) window.location.reload();
}
</script>
<?= $this->endSection() ?>
