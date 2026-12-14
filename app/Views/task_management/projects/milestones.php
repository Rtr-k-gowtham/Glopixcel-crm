<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Project Milestones</h1>
        <p class="glx-page-subtitle">Track weighted milestones, delivery timelines, and completion health</p>
    </div>
    <a href="/projects" class="btn btn-outline-secondary btn-sm"><i data-lucide="folder-kanban"></i> All Projects</a>
</div>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Milestone Name</th>
                    <th>Project</th>
                    <th>Responsible</th>
                    <th>Due Date</th>
                    <th>Weight</th>
                    <th>Status</th>
                    <th>Progress</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($milestoneList === []): ?>
                <tr><td colspan="8" class="text-center py-4 glx-helper-text">No milestones created yet.</td></tr>
                <?php else: foreach ($milestoneList as $m): ?>
                <tr>
                    <td class="fw-semibold"><?= esc($m['milestone_code']) ?></td>
                    <td class="fw-medium"><?= esc($m['name']) ?></td>
                    <td><a href="/projects/<?= (int) $m['project_id'] ?>"><?= esc($m['project_code'] . ' — ' . $m['project_name']) ?></a></td>
                    <td><?= esc($m['owner_name'] ?? '-') ?></td>
                    <td><?= esc($m['due_date'] ?: '-') ?></td>
                    <td><?= esc((string) $m['weight']) ?></td>
                    <td><span class="glx-badge glx-badge-<?= $m['status'] === 'Completed' ? 'success' : ($m['status'] === 'Delayed' ? 'error' : 'info') ?>"><?= esc($m['status']) ?></span></td>
                    <td style="width:120px;">
                        <div class="d-flex align-items-center gap-1">
                            <div class="progress flex-grow-1" style="height:6px;"><div class="progress-bar" style="width:<?= (int) $m['progress_percent'] ?>%;background:var(--glx-primary);"></div></div>
                            <span class="glx-helper-text"><?= (int) $m['progress_percent'] ?>%</span>
                        </div>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
