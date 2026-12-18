<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Projects</h1>
        <p class="glx-page-subtitle">Manage client delivery &amp; internal company projects</p>
    </div>
    <div class="d-flex gap-2">
        <a href="/milestones" class="btn btn-outline-secondary btn-sm"><i data-lucide="flag"></i> Milestones</a>
        <?php if (crm_current_user()?->can('tm.projects')): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newProjectModal"><i data-lucide="plus"></i> New Project</button>
        <?php endif; ?>
    </div>
</div>

<form method="get" class="glx-card mb-3">
    <div class="glx-card-body py-2 px-3 row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label mb-1">Search</label>
            <input type="text" name="search" class="form-control form-control-sm" placeholder="Code, name, client..." value="<?= esc((string) ($filters['search'] ?? '')) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1">Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All Active</option>
                <?php foreach (config('TaskManagement')->projectStatuses as $st): ?>
                    <option value="<?= esc($st) ?>" <?= (string) ($filters['status'] ?? '') === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1">Type</label>
            <select name="project_type" class="form-select form-select-sm">
                <option value="">All</option>
                <option value="Client" <?= (string) ($filters['project_type'] ?? '') === 'Client' ? 'selected' : '' ?>>Client</option>
                <option value="Internal" <?= (string) ($filters['project_type'] ?? '') === 'Internal' ? 'selected' : '' ?>>Internal</option>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1">Department</label>
            <select name="department_id" class="form-select form-select-sm">
                <option value="">All</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= (int) $d['id'] ?>" <?= (string) ($filters['department_id'] ?? '') === (string) $d['id'] ? 'selected' : '' ?>><?= esc($d['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="/projects" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </div>
</form>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Project Name</th>
                    <th>Type</th>
                    <th>Manager</th>
                    <th>Department</th>
                    <th>Target End</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Progress</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($projectList === []): ?>
                <tr><td colspan="10" class="text-center py-4 glx-helper-text">No projects match your filters.</td></tr>
                <?php else: foreach ($projectList as $p): ?>
                <tr>
                    <td class="fw-semibold text-nowrap"><a href="/projects/<?= (int) $p['id'] ?>"><?= esc($p['project_code']) ?></a></td>
                    <td>
                        <a href="/projects/<?= (int) $p['id'] ?>" class="text-decoration-none fw-medium" style="color:var(--glx-text);"><?= esc($p['name']) ?></a>
                        <?php $dispClient = $p['client_name'] ?: ($p['customer_name'] ?? ''); if ($dispClient !== ''): ?><div class="glx-helper-text"><?= esc($dispClient) ?></div><?php endif; ?>
                    </td>
                    <td><span class="glx-badge <?= $p['project_type'] === 'Client' ? 'glx-badge-primary' : 'glx-badge-neutral' ?>"><?= esc($p['project_type']) ?></span></td>
                    <td><?= esc($p['manager_name'] ?? '-') ?></td>
                    <td><?= esc($p['department_name'] ?? '-') ?></td>
                    <td class="text-nowrap"><?= esc($p['expected_end_date'] ?: '-') ?></td>
                    <td><span class="glx-badge glx-badge-<?= $p['priority'] === 'Critical' ? 'error' : ($p['priority'] === 'High' ? 'warning' : 'neutral') ?>"><?= esc($p['priority']) ?></span></td>
                    <td><span class="glx-badge glx-badge-<?= $p['status'] === 'Completed' ? 'success' : ($p['status'] === 'Active' ? 'primary' : 'neutral') ?>"><?= esc($p['status']) ?></span></td>
                    <td style="width:110px;">
                        <div class="d-flex align-items-center gap-1">
                            <div class="progress flex-grow-1" style="height:6px;"><div class="progress-bar" style="width:<?= (int) $p['progress_percent'] ?>%;background:var(--glx-primary);"></div></div>
                            <span class="glx-helper-text"><?= (int) $p['progress_percent'] ?>%</span>
                        </div>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="/projects/<?= (int) $p['id'] ?>" class="btn btn-xs btn-outline-secondary">Open</a>
                        <button type="button" class="btn btn-xs btn-outline-secondary" onclick="tmDuplicateProject(<?= (int) $p['id'] ?>)" title="Duplicate">Copy</button>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Project Modal -->
<div class="modal fade" id="newProjectModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" id="newProjectForm">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title fw-semibold">Create New Project</h6>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="row g-2 mb-2">
                    <div class="col-md-8">
                        <label class="form-label">Project Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Type</label>
                        <select name="project_type" class="form-select"><option value="Client">Client</option><option value="Internal">Internal</option></select>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <label class="form-label">Client (from Client Master)</label>
                        <select name="client_id" id="prjClientSelect" class="form-select" onchange="const opt=this.options[this.selectedIndex]; if(opt&&opt.dataset.name){document.getElementById('prjCustomerName').value=opt.dataset.name;}">
                            <option value="">-- Select Client --</option>
                            <?php foreach ($clients ?? [] as $cl): ?>
                                <option value="<?= (int) $cl['id'] ?>" data-name="<?= esc($cl['company_name']) ?>"><?= esc($cl['client_code'] . ' — ' . $cl['company_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><label class="form-label">Customer Name</label><input type="text" name="customer_name" id="prjCustomerName" class="form-control"></div>
                    <div class="col-md-4">
                        <label class="form-label">Department</label>
                        <select name="department_id" class="form-select">
                            <option value="">None</option>
                            <?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= esc($d['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <label class="form-label">Project Manager</label>
                        <select name="manager_id" class="form-select">
                            <?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['full_name'] ?: $e['username']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-md-3"><label class="form-label">Start Date</label><input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
                    <div class="col-md-3"><label class="form-label">Expected Completion</label><input type="date" name="expected_end_date" class="form-control"></div>
                    <div class="col-md-3"><label class="form-label">Estimated Hours</label><input type="number" step="0.5" name="estimated_hours" class="form-control" value="40"></div>
                    <div class="col-md-3"><label class="form-label">Priority</label><select name="priority" class="form-select"><option>Medium</option><option>Low</option><option>High</option><option>Critical</option></select></div>
                </div>
                <div class="mb-2"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm">Create Project</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$('#newProjectForm').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch('/projects', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) {
        Glopixcel.toast('Project created', 'success');
        window.location.href = `/projects/${res.data.id}`;
    } else {
        Glopixcel.toast(res.message || 'Error', 'error');
    }
});

async function tmDuplicateProject(id) {
    const res = await Glopixcel.apiFetch(`/projects/${id}/duplicate`, { method: 'POST', body: {} });
    if (res.success) {
        Glopixcel.toast('Project duplicated', 'success');
        setTimeout(() => window.location.reload(), 400);
    }
}
</script>
<?= $this->endSection() ?>
