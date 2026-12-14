<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">My Workspace</h1>
        <p class="glx-page-subtitle">Focus view for your assigned tasks, deadlines, active timer, and personal items</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if ($activeTimer): ?>
        <div class="border rounded px-2 py-1 d-flex align-items-center gap-2 bg-white" style="font-size:12px;">
            <span class="glx-badge glx-badge-primary">LIVE</span>
            <a href="/tasks/<?= (int) $activeTimer['task_id'] ?>" class="fw-semibold text-decoration-none"><?= esc($activeTimer['task_code']) ?></a>
            <button type="button" class="btn btn-xs btn-outline-danger py-0 px-1" onclick="GlopixcelTM.timerAction(<?= (int) $activeTimer['task_id'] ?>, 'stop')">Stop</button>
        </div>
        <?php endif; ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="GlopixcelTM.openQuickTask({task_type:'Personal Task'})"><i data-lucide="plus"></i> Personal Task</button>
    </div>
</div>

<div class="glx-card mb-3">
    <ul class="nav glx-tabs px-3 pt-1">
        <?php
        $tabs = [
            'today'          => "Today's Tasks",
            'upcoming'       => 'Upcoming',
            'overdue'        => 'Overdue',
            'pending_review' => 'Pending Review',
            'personal'       => 'Personal',
            'assigned_by_me' => 'Assigned by Me',
            'following'      => 'Following',
        ];
        foreach ($tabs as $key => $label):
        ?>
        <li class="nav-item">
            <a class="nav-link <?= $tab === $key ? 'active' : '' ?>" href="/tm/workspace?tab=<?= esc($key) ?>">
                <?= esc($label) ?>
                <span class="glx-badge glx-badge-neutral ms-1"><?= (int) ($counts[$key] ?? 0) ?></span>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>

    <div class="glx-table-wrap">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Task ID</th>
                    <th>Title</th>
                    <th>Project</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Due Date</th>
                    <th>Progress</th>
                    <th class="text-end">Quick Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($tasks === []): ?>
                <tr><td colspan="8" class="text-center py-4 glx-helper-text">No tasks in this workspace view.</td></tr>
                <?php else: foreach ($tasks as $t): ?>
                <tr>
                    <td class="fw-medium text-nowrap"><a href="/tasks/<?= (int) $t['id'] ?>"><?= esc($t['task_code']) ?></a></td>
                    <td>
                        <a href="/tasks/<?= (int) $t['id'] ?>" class="text-decoration-none fw-medium" style="color:var(--glx-text);"><?= esc($t['title']) ?></a>
                        <?php if ($t['is_overdue']): ?><span class="glx-badge glx-badge-error ms-1">Overdue</span><?php endif; ?>
                    </td>
                    <td><?= esc($t['project_name'] ?: 'Independent') ?></td>
                    <td><span class="glx-badge glx-badge-<?= $t['priority'] === 'Critical' ? 'error' : ($t['priority'] === 'High' ? 'warning' : 'neutral') ?>"><?= esc($t['priority']) ?></span></td>
                    <td>
                        <select class="form-select form-select-sm d-inline-block" style="width:140px;height:28px;font-size:11.5px;" onchange="GlopixcelTM.changeStatus(<?= (int) $t['id'] ?>, this.value)">
                            <?php foreach (config('TaskManagement')->statuses as $st): ?>
                                <option value="<?= esc($st) ?>" <?= $t['status'] === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td class="text-nowrap"><?= esc($t['due_date'] ?: '-') ?></td>
                    <td style="width:110px;">
                        <div class="progress" style="height:6px;"><div class="progress-bar" style="width:<?= (int) $t['progress_percent'] ?>%;background:var(--glx-primary);"></div></div>
                    </td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-xs btn-outline-primary" onclick="GlopixcelTM.timerAction(<?= (int) $t['id'] ?>, 'start')" title="Start Timer"><i data-lucide="play" style="width:12px;height:12px;"></i></button>
                        <a href="/tasks/<?= (int) $t['id'] ?>" class="btn btn-xs btn-outline-secondary">Open</a>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
