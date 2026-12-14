<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Team Workload &amp; Capacity</h1>
        <p class="glx-page-subtitle">Calculated from remaining estimated effort vs available working hours (<?= esc($startDate) ?> to <?= esc($endDate) ?>)</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#tmRedistributeModal"><i data-lucide="arrow-left-right"></i> Redistribute Tasks</button>
</div>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Department</th>
                    <th>Available Hrs</th>
                    <th>Assigned Effort</th>
                    <th>Remaining Effort</th>
                    <th>Completed Hrs</th>
                    <th>Active / Overdue</th>
                    <th>Workload %</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($workload as $w):
                    $badge = $w['workload_pct'] > 100 ? 'error' : ($w['workload_pct'] >= 80 ? 'warning' : 'success');
                ?>
                <tr>
                    <td class="fw-medium"><?= esc($w['name']) ?> <div class="glx-helper-text"><?= esc($w['designation']) ?></div></td>
                    <td><?= esc($w['department_name']) ?></td>
                    <td><?= esc((string) $w['available_hours']) ?>h <?= $w['leave_days'] > 0 ? '(' . (int) $w['leave_days'] . 'd leave)' : '' ?></td>
                    <td><?= esc((string) $w['assigned_effort']) ?>h</td>
                    <td class="fw-semibold"><?= esc((string) $w['remaining_effort']) ?>h</td>
                    <td><?= esc((string) $w['completed_hours']) ?>h</td>
                    <td><?= (int) $w['active_tasks'] ?> / <span class="<?= $w['overdue_tasks'] > 0 ? 'text-danger fw-semibold' : '' ?>"><?= (int) $w['overdue_tasks'] ?></span></td>
                    <td style="width:140px;">
                        <div class="d-flex align-items-center gap-1">
                            <div class="progress flex-grow-1" style="height:6px;"><div class="progress-bar bg-<?= $badge === 'error' ? 'danger' : ($badge === 'warning' ? 'warning' : 'success') ?>" style="width:<?= min(100, (int) $w['workload_pct']) ?>%;"></div></div>
                            <span class="fw-semibold" style="font-size:11.5px;"><?= esc((string) $w['workload_pct']) ?>%</span>
                        </div>
                    </td>
                    <td><span class="glx-badge glx-badge-<?= $badge ?>"><?= esc($w['capacity_band']) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="tmRedistributeModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="tmRedistributeForm">
            <div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Redistribute Tasks</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-3">
                <div class="mb-2">
                    <label class="form-label">Select Tasks to Reassign</label>
                    <select name="task_ids[]" class="form-select" multiple size="5" required>
                        <?php foreach ($activeTasks as $t): ?><option value="<?= (int) $t['id'] ?>"><?= esc($t['task_code'] . ' — ' . $t['title'] . ' (' . ($t['assignee_name'] ?: 'Unassigned') . ')') ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label">Target Employee</label>
                    <select name="to_user_id" class="form-select" required>
                        <?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['full_name'] ?: $e['username']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2"><label class="form-label">Reason</label><input type="text" name="reason" class="form-control" value="Workload balancing" required></div>
            </div>
            <div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Confirm Redistribution</button></div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$('#tmRedistributeForm').on('submit', async function (e) {
    e.preventDefault();
    const taskIds = $(this).find('[name="task_ids[]"]').val() || [];
    const res = await Glopixcel.apiFetch('/workload/redistribute', {
        method: 'POST',
        body: { task_ids: taskIds, to_user_id: $(this).find('[name="to_user_id"]').val(), reason: $(this).find('[name="reason"]').val() }
    });
    if (res.success) { Glopixcel.toast(res.message, 'success'); window.location.reload(); }
});
</script>
<?= $this->endSection() ?>
