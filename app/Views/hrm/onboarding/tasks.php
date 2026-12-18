<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header"><div><h1 class="glx-page-title">Onboarding Tasks</h1><p class="glx-page-subtitle">Track mandatory onboarding items across new joiners</p></div></div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Employee</th><th>Task</th><th>Role</th><th>Due Date</th><th>Status</th><th class="text-end">Action</th></tr></thead>
<tbody>
<?php if ($tasks === []): ?><tr><td colspan="6" class="text-center py-4 glx-helper-text">No onboarding tasks assigned yet.</td></tr>
<?php else: foreach ($tasks as $t): ?>
<tr>
    <td><?= esc($t['employee_code'] . ' — ' . $t['full_name']) ?></td>
    <td><?= esc($t['title']) ?></td>
    <td><?= esc($t['assigned_role']) ?></td>
    <td><?= esc($t['due_date'] ?: '-') ?></td>
    <td><span class="glx-badge glx-badge-<?= $t['status'] === 'Completed' ? 'success' : 'warning' ?>"><?= esc($t['status']) ?></span></td>
    <td class="text-end"><?php if ($t['status'] !== 'Completed'): ?><button type="button" class="btn btn-xs btn-success" onclick="hrCompObTask(<?= (int) $t['id'] ?>)">Complete</button><?php endif; ?></td>
</tr>
<?php endforeach; endif; ?>
</tbody></table></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
async function hrCompObTask(id) {
    const res = await Glopixcel.apiFetch(`/hr/onboarding/tasks/${id}/complete`, { method: 'POST', body: {} });
    if (res.success) window.location.reload();
}
</script>
<?= $this->endSection() ?>
