<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Task Board (Kanban)</h1>
        <p class="glx-page-subtitle">Drag cards across workflow stages — dependency and approval guards remain enforced on backend</p>
    </div>
    <div class="d-flex gap-2">
        <a href="/tasks" class="btn btn-outline-secondary btn-sm"><i data-lucide="list"></i> List View</a>
        <a href="/calendar" class="btn btn-outline-secondary btn-sm"><i data-lucide="calendar"></i> Calendar</a>
        <button type="button" class="btn btn-primary btn-sm" onclick="GlopixcelTM.openQuickTask()"><i data-lucide="plus"></i> New Task</button>
    </div>
</div>

<?php
$columns = ['Draft', 'Assigned', 'Acknowledged', 'In Progress', 'Submitted for Review', 'Blocked', 'Completed'];
$grouped = array_fill_keys($columns, []);
foreach ($taskList as $t) {
    $st = in_array($t['status'], $columns, true) ? $t['status'] : 'Assigned';
    $grouped[$st][] = $t;
}
?>

<div class="d-flex gap-2 overflow-auto pb-3" style="align-items:flex-start;">
    <?php foreach ($columns as $col): ?>
    <div class="glx-card flex-shrink-0" style="width:265px;background:#F8F9FC;">
        <div class="glx-card-header py-2 px-2 d-flex justify-content-between align-items-center bg-white">
            <span class="fw-semibold" style="font-size:12px;"><?= esc($col) ?></span>
            <span class="glx-badge glx-badge-neutral"><?= count($grouped[$col]) ?></span>
        </div>
        <div class="p-2 tm-kanban-col" data-status="<?= esc($col) ?>" style="min-height:420px;">
            <?php foreach ($grouped[$col] as $t): ?>
            <div class="glx-card p-2 mb-2 bg-white tm-kanban-card" data-task-id="<?= (int) $t['id'] ?>" style="cursor:grab;">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <a href="/tasks/<?= (int) $t['id'] ?>" class="fw-semibold text-decoration-none" style="font-size:11px;"><?= esc($t['task_code']) ?></a>
                    <span class="glx-badge glx-badge-<?= $t['priority'] === 'Critical' ? 'error' : ($t['priority'] === 'High' ? 'warning' : 'neutral') ?>"><?= esc($t['priority']) ?></span>
                </div>
                <div class="fw-medium mb-1" style="font-size:12.5px;"><?= esc($t['title']) ?></div>
                <div class="glx-helper-text mb-1"><?= esc($t['project_name'] ?: 'Independent') ?></div>
                <div class="d-flex justify-content-between align-items-center pt-1 border-top" style="font-size:11px;">
                    <span><?= esc($t['assignee_name'] ?: 'Unassigned') ?></span>
                    <span class="<?= $t['is_overdue'] ? 'text-danger fw-semibold' : 'text-muted' ?>"><?= esc($t['due_date'] ?: '-') ?></span>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.querySelectorAll('.tm-kanban-col').forEach(function (colEl) {
    new Sortable(colEl, {
        group: 'tm-kanban',
        animation: 150,
        onEnd: async function (evt) {
            const taskId = evt.item.getAttribute('data-task-id');
            const newStatus = evt.to.getAttribute('data-status');
            const oldCol = evt.from;
            if (!taskId || !newStatus || evt.to === evt.from) return;

            let reason = '';
            if (['Rejected', 'Cancelled', 'Reopened'].includes(newStatus)) {
                const { value } = await Swal.fire({ title: `Reason for ${newStatus}`, input: 'text', showCancelButton: true });
                if (!value) {
                    oldCol.appendChild(evt.item);
                    return;
                }
                reason = value;
            }
            const res = await GlopixcelTM.changeStatus(taskId, newStatus, reason);
            if (!res.success) {
                oldCol.appendChild(evt.item);
            }
        }
    });
});
</script>
<?= $this->endSection() ?>
