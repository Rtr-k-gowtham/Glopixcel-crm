<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Task &amp; Project Archive</h1>
        <p class="glx-page-subtitle">Safely archived projects and tasks available for authorized restoration</p>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Archived Projects (<?= count($archivedProjects) ?>)</h2></div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Code</th><th>Name</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php if ($archivedProjects === []): ?>
                        <tr><td colspan="3" class="text-center py-3 glx-helper-text">No archived projects.</td></tr>
                        <?php else: foreach ($archivedProjects as $p): ?>
                        <tr>
                            <td><?= esc($p['project_code']) ?></td>
                            <td><?= esc($p['name']) ?></td>
                            <td class="text-end"><button type="button" class="btn btn-xs btn-outline-success" onclick="tmRestoreProject(<?= (int) $p['id'] ?>)">Restore</button></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Archived Tasks (<?= count($archivedTasks) ?>)</h2></div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Task ID</th><th>Title</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php if ($archivedTasks === []): ?>
                        <tr><td colspan="3" class="text-center py-3 glx-helper-text">No archived tasks.</td></tr>
                        <?php else: foreach ($archivedTasks as $t): ?>
                        <tr>
                            <td><?= esc($t['task_code']) ?></td>
                            <td><?= esc($t['title']) ?></td>
                            <td class="text-end"><button type="button" class="btn btn-xs btn-outline-success" onclick="tmRestoreTask(<?= (int) $t['id'] ?>)">Restore</button></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
async function tmRestoreProject(id) {
    const res = await Glopixcel.apiFetch(`/projects/${id}/restore`, { method: 'POST', body: {} });
    if (res.success) window.location.reload();
}
async function tmRestoreTask(id) {
    const res = await Glopixcel.apiFetch(`/tasks/${id}`, { method: 'PATCH', body: { is_archived: 0 } });
    if (res.success) window.location.reload();
}
</script>
<?= $this->endSection() ?>
