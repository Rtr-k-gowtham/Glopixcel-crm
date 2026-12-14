<?php
$tmDb = \Config\Database::connect();
$relatedTasks = $tmDb->table('tm_tasks t')
    ->select('t.*, u.full_name as assignee_name')
    ->join('users u', 'u.id = t.primary_assignee_id', 'left')
    ->where('t.tenant_id', crm_current_tenant_id())
    ->where('t.crm_entity_type', $entityType)
    ->where('t.crm_entity_id', (int) $entityId)
    ->where('t.deleted_at', null)
    ->orderBy('t.due_date', 'ASC')
    ->get()
    ->getResultArray();
?>
<div class="d-flex justify-content-between align-items-center mb-2">
    <span class="glx-helper-text">Tasks linked to this <?= esc(ucfirst($entityType)) ?> appear in My Workspace &amp; TM Reports.</span>
    <?php if (crm_current_user()?->can('tm.create')): ?>
    <button type="button" class="btn btn-primary btn-sm"
            onclick="GlopixcelTM.openQuickTask({crm_entity_type:'<?= esc($entityType) ?>', crm_entity_id:<?= (int) $entityId ?>, task_type:'<?= esc($entityType === 'lead' ? 'CRM Lead Task' : 'Customer Task') ?>', title:'Follow-up: <?= esc($entityLabel ?? '', 'js') ?>'})">
        <i data-lucide="plus"></i> Create Task
    </button>
    <?php endif; ?>
</div>

<?php if ($relatedTasks === []): ?>
    <?= view('components/empty_state', ['icon' => 'check-square', 'title' => 'No linked tasks', 'message' => 'Create a task above to assign work and track time on this record.']) ?>
<?php else: ?>
<div class="glx-table-wrap">
    <table class="table table-hover align-middle mb-0">
        <thead>
            <tr>
                <th>Task ID</th>
                <th>Title</th>
                <th>Assignee</th>
                <th>Priority</th>
                <th>Status</th>
                <th>Due Date</th>
                <th>Progress</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($relatedTasks as $rt): ?>
            <tr>
                <td class="fw-semibold"><a href="/tasks/<?= (int) $rt['id'] ?>"><?= esc($rt['task_code']) ?></a></td>
                <td><a href="/tasks/<?= (int) $rt['id'] ?>" class="text-decoration-none" style="color:var(--glx-text);"><?= esc($rt['title']) ?></a></td>
                <td><?= esc($rt['assignee_name'] ?: 'Unassigned') ?></td>
                <td><span class="glx-badge glx-badge-neutral"><?= esc($rt['priority']) ?></span></td>
                <td><span class="glx-badge glx-badge-primary"><?= esc($rt['status']) ?></span></td>
                <td><?= esc($rt['due_date'] ?: '-') ?></td>
                <td><?= (int) $rt['progress_percent'] ?>%</td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>
