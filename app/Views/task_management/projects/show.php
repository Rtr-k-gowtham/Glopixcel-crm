<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php $p = $detail['project']; ?>
<div class="glx-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="glx-page-title"><?= esc($p['name']) ?></h1>
            <span class="glx-badge glx-badge-neutral"><?= esc($p['project_code']) ?></span>
            <span class="glx-badge glx-badge-primary"><?= esc($p['status']) ?></span>
            <span class="glx-badge glx-badge-info"><?= (int) $p['progress_percent'] ?>% Complete</span>
        </div>
        <p class="glx-page-subtitle"><?= esc($p['project_type']) ?> &middot; Manager: <?= esc($p['manager_name'] ?? '-') ?> &middot; Dept: <?= esc($p['department_name'] ?? '-') ?></p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button type="button" class="btn btn-primary btn-sm" onclick="GlopixcelTM.openQuickTask({project_id:<?= (int) $p['id'] ?>, task_type:'Project Task'})"><i data-lucide="plus"></i> Add Task</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#newMilestoneModal"><i data-lucide="flag"></i> Add Milestone</button>
        <?php if ($p['status'] !== 'Archived'): ?>
            <button type="button" class="btn btn-outline-danger btn-sm" onclick="tmArchiveProject(<?= (int) $p['id'] ?>, true)">Archive</button>
        <?php else: ?>
            <button type="button" class="btn btn-outline-success btn-sm" onclick="tmArchiveProject(<?= (int) $p['id'] ?>, false)">Restore</button>
        <?php endif; ?>
    </div>
</div>

<div class="glx-card">
    <ul class="nav glx-tabs px-3 pt-1 flex-nowrap overflow-auto">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#prjOverview" type="button">Overview</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#prjMilestones" type="button">Milestones (<?= count($detail['milestones']) ?>)</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#prjTasks" type="button">Tasks (<?= count($detail['tasks']) ?>)</button></li>
        <li class="nav-item"><a class="nav-link" href="/tasks?view=kanban&project_id=<?= (int) $p['id'] ?>">Kanban</a></li>
        <li class="nav-item"><a class="nav-link" href="/tm/gantt?project_id=<?= (int) $p['id'] ?>">Timeline</a></li>
        <li class="nav-item"><a class="nav-link" href="/calendar">Calendar</a></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#prjTeam" type="button">Team (<?= count($detail['members']) ?>)</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#prjTime" type="button">Timesheets (<?= count($detail['time_logs']) ?>)</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#prjFiles" type="button">Files (<?= count($detail['files']) ?>)</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#prjActivity" type="button">Activity</button></li>
        <li class="nav-item"><a class="nav-link" href="/tm/reports?project_id=<?= (int) $p['id'] ?>">Reports</a></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#prjSettings" type="button">Settings</button></li>
    </ul>

    <div class="tab-content p-3">
        <div class="tab-pane fade show active" id="prjOverview">
            <div class="row g-3">
                <div class="col-md-8">
                    <div class="p-3 border rounded bg-light-subtle mb-3">
                        <h3 class="glx-section-title mb-2">Description</h3>
                        <p class="mb-0" style="font-size:13px;"><?= nl2br(esc($p['description'] ?: 'No project description provided.')) ?></p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-3 border rounded bg-light-subtle">
                        <h3 class="glx-section-title mb-2">Project Summary</h3>
                        <div class="glx-kv-row"><span class="glx-kv-label">Client</span><span class="glx-kv-value"><?php if (! empty($p['client_id'])): ?><a href="/clients/view/<?= (int) $p['client_id'] ?>"><?= esc(($p['client_code'] ?? '') . ' — ' . ($p['client_name'] ?? $p['customer_name'] ?? 'Client')) ?></a><?php else: ?><?= esc($p['customer_name'] ?: '-') ?><?php endif; ?></span></div>
                        <div class="glx-kv-row"><span class="glx-kv-label">Start Date</span><span class="glx-kv-value"><?= esc($p['start_date'] ?: '-') ?></span></div>
                        <div class="glx-kv-row"><span class="glx-kv-label">Target Completion</span><span class="glx-kv-value"><?= esc($p['expected_end_date'] ?: '-') ?></span></div>
                        <div class="glx-kv-row"><span class="glx-kv-label">Estimated Hours</span><span class="glx-kv-value"><?= esc((string) $p['estimated_hours']) ?>h</span></div>
                        <div class="glx-kv-row"><span class="glx-kv-label">Budget</span><span class="glx-kv-value"><?= esc(crm_format_inr($p['budget'])) ?></span></div>
                        <div class="glx-kv-row"><span class="glx-kv-label">Billing Type</span><span class="glx-kv-value"><?= esc($p['billing_type']) ?></span></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="prjMilestones">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Code</th><th>Milestone</th><th>Owner</th><th>Due Date</th><th>Weight</th><th>Status</th><th>Progress</th></tr></thead>
                <tbody>
                    <?php if ($detail['milestones'] === []): ?>
                    <tr><td colspan="7" class="text-center py-3 glx-helper-text">No milestones defined yet. Tasks can link directly to the project or a milestone.</td></tr>
                    <?php else: foreach ($detail['milestones'] as $m): ?>
                    <tr>
                        <td class="fw-semibold"><?= esc($m['milestone_code']) ?></td>
                        <td><?= esc($m['name']) ?></td>
                        <td><?= esc($m['owner_name'] ?? '-') ?></td>
                        <td><?= esc($m['due_date'] ?: '-') ?></td>
                        <td><?= esc((string) $m['weight']) ?></td>
                        <td><span class="glx-badge glx-badge-<?= $m['status'] === 'Completed' ? 'success' : ($m['status'] === 'Delayed' ? 'error' : 'info') ?>"><?= esc($m['status']) ?></span></td>
                        <td style="width:120px;"><div class="progress" style="height:6px;"><div class="progress-bar" style="width:<?= (int) $m['progress_percent'] ?>%;background:var(--glx-primary);"></div></div></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <div class="tab-pane fade" id="prjTasks">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Code</th><th>Title</th><th>Milestone</th><th>Assignee</th><th>Priority</th><th>Status</th><th>Due Date</th><th>Progress</th></tr></thead>
                <tbody>
                    <?php if ($detail['tasks'] === []): ?>
                    <tr><td colspan="8" class="text-center py-3 glx-helper-text">No tasks yet.</td></tr>
                    <?php else: foreach ($detail['tasks'] as $t): ?>
                    <tr>
                        <td><a href="/tasks/<?= (int) $t['id'] ?>" class="fw-semibold"><?= esc($t['task_code']) ?></a></td>
                        <td><a href="/tasks/<?= (int) $t['id'] ?>" class="text-decoration-none" style="color:var(--glx-text);"><?= esc($t['title']) ?></a></td>
                        <td><?= esc($t['milestone_name'] ?: '-') ?></td>
                        <td><?= esc($t['assignee_name'] ?: 'Unassigned') ?></td>
                        <td><?= esc($t['priority']) ?></td>
                        <td><span class="glx-badge glx-badge-neutral"><?= esc($t['status']) ?></span></td>
                        <td><?= esc($t['due_date'] ?: '-') ?></td>
                        <td><?= (int) $t['progress_percent'] ?>%</td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <div class="tab-pane fade" id="prjTeam">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Name</th><th>Designation</th><th>Project Role</th></tr></thead>
                <tbody>
                    <?php foreach ($detail['members'] as $m): ?>
                    <tr>
                        <td class="fw-medium"><?= esc($m['full_name'] ?: $m['username']) ?></td>
                        <td><?= esc($m['designation'] ?? 'Staff') ?></td>
                        <td><span class="glx-badge glx-badge-primary"><?= esc($m['role']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="tab-pane fade" id="prjTime">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Date</th><th>Task</th><th>Employee</th><th>Minutes</th><th>Notes</th></tr></thead>
                <tbody>
                    <?php foreach ($detail['time_logs'] as $tl): ?>
                    <tr>
                        <td><?= esc($tl['work_date']) ?></td>
                        <td><?= esc($tl['task_code'] . ' · ' . $tl['task_title']) ?></td>
                        <td><?= esc($tl['user_name'] ?? '-') ?></td>
                        <td><?= (int) $tl['duration_minutes'] ?>m</td>
                        <td><?= esc($tl['notes'] ?? '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="tab-pane fade" id="prjFiles">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>File Name</th><th>Uploaded By</th><th>Date</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($detail['files'] as $f): ?>
                    <tr>
                        <td><?= esc($f['file_name']) ?></td>
                        <td><?= esc($f['uploaded_by_name'] ?? '-') ?></td>
                        <td><?= esc((string) $f['created_at']) ?></td>
                        <td><?php if (! empty($f['task_id'])): ?><a href="/tasks/<?= (int) $f['task_id'] ?>/attachments/<?= (int) $f['id'] ?>/download" class="btn btn-xs btn-outline-primary">Download</a><?php endif; ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="tab-pane fade" id="prjActivity">
            <?php foreach ($detail['activities'] as $a): ?>
            <div class="py-1 border-bottom" style="font-size:12px;">
                <strong><?= esc($a['user_name'] ?? 'System') ?></strong> — <?= esc($a['description']) ?>
                <span class="glx-helper-text ms-2"><?= esc((string) $a['created_at']) ?></span>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="tab-pane fade" id="prjSettings">
            <form id="prjSettingsForm" class="row g-2" style="max-width:650px;">
                <div class="col-md-6"><label class="form-label">Project Name</label><input type="text" name="name" class="form-control" value="<?= esc($p['name']) ?>"></div>
                <div class="col-md-6">
                    <label class="form-label">Client (from Client Master)</label>
                    <select name="client_id" class="form-select">
                        <option value="">-- None / Internal --</option>
                        <?php foreach ($clients ?? [] as $cl): ?>
                            <option value="<?= (int) $cl['id'] ?>" <?= (int) ($p['client_id'] ?? 0) === (int) $cl['id'] ? 'selected' : '' ?>><?= esc($cl['client_code'] . ' — ' . $cl['company_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (config('TaskManagement')->projectStatuses as $st): ?>
                            <option value="<?= esc($st) ?>" <?= $p['status'] === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3"><label class="form-label">Target End</label><input type="date" name="expected_end_date" class="form-control" value="<?= esc((string) ($p['expected_end_date'] ?? '')) ?>"></div>
                <div class="col-12 mt-2"><button type="submit" class="btn btn-primary btn-sm">Update Project</button></div>
            </form>
        </div>
    </div>
</div>

<!-- Add Milestone Modal -->
<div class="modal fade" id="newMilestoneModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="newMilestoneForm">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title fw-semibold">Add Project Milestone</h6>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-2"><label class="form-label">Milestone Name <span class="text-danger">*</span></label><input type="text" name="name" class="form-control" required></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label">Start Date</label><input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-6"><label class="form-label">Due Date</label><input type="date" name="due_date" class="form-control"></div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label">Estimated Hours</label><input type="number" step="0.5" name="estimated_hours" class="form-control" value="16"></div>
                    <div class="col-6"><label class="form-label">Weight</label><input type="number" step="0.1" name="weight" class="form-control" value="1.0"></div>
                </div>
                <div class="mb-2"><label class="form-label">Deliverables</label><textarea name="deliverables" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="submit" class="btn btn-primary btn-sm">Save Milestone</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$('#newMilestoneForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.callJson('/projects/<?= (int) $p['id'] ?>/milestones', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) {
        Glopixcel.toast('Milestone created', 'success');
        setTimeout(() => window.location.reload(), 400);
    } else {
        Glopixcel.toast(res.message || 'Error', 'error');
    }
});

$('#prjSettingsForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.callJson('/projects/<?= (int) $p['id'] ?>', { method: 'PATCH', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) {
        Glopixcel.toast('Project updated', 'success');
        setTimeout(() => window.location.reload(), 400);
    }
});

async function tmArchiveProject(id, archive) {
    const res = await Glopixcel.callJson(`/projects/${id}/${archive ? 'archive' : 'restore'}`, { method: 'POST', body: {} });
    if (res.success) {
        Glopixcel.toast(archive ? 'Project archived' : 'Project restored', 'success');
        setTimeout(() => window.location.reload(), 400);
    }
}
</script>
<?= $this->endSection() ?>
