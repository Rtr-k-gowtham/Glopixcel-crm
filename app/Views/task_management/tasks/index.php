<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Task Management <span class="glx-badge glx-badge-neutral ms-1"><?= (int) $totalTasks ?></span></h1>
        <p class="glx-page-subtitle">Unified list across project tasks, milestone tasks, independent, department, and CRM tasks</p>
    </div>
    <div class="d-flex gap-2 flex-wrap align-items-center">
        <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-secondary <?= ($viewMode ?? 'list') !== 'kanban' ? 'active btn-soft-primary' : '' ?>" id="btnTmListView">
                <i data-lucide="list"></i> List
            </button>
            <button type="button" class="btn btn-outline-secondary <?= ($viewMode ?? 'list') === 'kanban' ? 'active btn-soft-primary' : '' ?>" id="btnTmKanbanView">
                <i data-lucide="kanban"></i> Kanban
            </button>
        </div>
        <a href="/calendar" class="btn btn-outline-secondary btn-sm"><i data-lucide="calendar"></i> Calendar &amp; Gantt</a>
        <?php if (crm_current_user()?->can('tm.bulk')): ?>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#tmImportModal"><i data-lucide="upload"></i> Import Tasks</button>
        <?php endif; ?>
        <?php if (crm_current_user()?->can('tm.create')): ?>
        <button type="button" class="btn btn-primary btn-sm" onclick="GlopixcelTM.openQuickTask()"><i data-lucide="plus"></i> New Task</button>
        <?php endif; ?>
    </div>
</div>

<!-- Filter & Saved Views Toolbar -->
<form method="get" id="tmFilterForm" class="glx-card mb-2">
    <div class="glx-card-body py-2 px-3 row g-2 align-items-end">
        <div class="col-md-2">
            <label class="form-label mb-1">Search</label>
            <input type="text" name="search" class="form-control form-control-sm" placeholder="ID, title, assignee..." value="<?= esc((string) ($filters['search'] ?? '')) ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1">Project</label>
            <select name="project_id" class="form-select form-select-sm">
                <option value="">All Projects</option>
                <?php foreach ($projects as $p): ?>
                    <option value="<?= (int) $p['id'] ?>" <?= (string) ($filters['project_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= esc($p['project_code'] . ' · ' . $p['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1">Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All Statuses</option>
                <?php foreach (config('TaskManagement')->statuses as $st): ?>
                    <option value="<?= esc($st) ?>" <?= (string) ($filters['status'] ?? '') === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1">Priority</label>
            <select name="priority" class="form-select form-select-sm">
                <option value="">All</option>
                <?php foreach (config('TaskManagement')->priorities as $pr): ?>
                    <option value="<?= esc($pr) ?>" <?= (string) ($filters['priority'] ?? '') === $pr ? 'selected' : '' ?>><?= esc($pr) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label mb-1">Assignee</label>
            <select name="assignee_id" class="form-select form-select-sm">
                <option value="">All</option>
                <?php foreach ($employees as $e): ?>
                    <option value="<?= (int) $e['id'] ?>" <?= (string) ($filters['assignee_id'] ?? '') === (string) $e['id'] ? 'selected' : '' ?>><?= esc($e['full_name'] ?: $e['username']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-primary btn-sm">Apply</button>
            <a href="/tasks" class="btn btn-outline-secondary btn-sm">Clear</a>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="tmSaveViewBtn" title="Save Custom View"><i data-lucide="bookmark-plus"></i></button>
        </div>
    </div>
</form>

<!-- Bulk Bar -->
<div id="tmBulkBar" class="alert alert-light border py-1 px-3 mb-2 d-none d-flex align-items-center justify-content-between flex-wrap gap-2" style="font-size:12px;">
    <span><strong id="tmSelectedCount">0</strong> task(s) selected</span>
    <div class="d-flex gap-2 align-items-center">
        <select id="tmBulkStatus" class="form-select form-select-sm" style="width:150px;height:28px;">
            <option value="">Move to Status...</option>
            <?php foreach (config('TaskManagement')->statuses as $st): ?><option value="<?= esc($st) ?>"><?= esc($st) ?></option><?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-xs btn-primary" onclick="tmExecBulk('status')">Apply Status</button>
        <select id="tmBulkPriority" class="form-select form-select-sm" style="width:120px;height:28px;">
            <option value="">Priority...</option>
            <?php foreach (config('TaskManagement')->priorities as $pr): ?><option value="<?= esc($pr) ?>"><?= esc($pr) ?></option><?php endforeach; ?>
        </select>
        <button type="button" class="btn btn-xs btn-outline-primary" onclick="tmExecBulk('priority')">Set Priority</button>
        <button type="button" class="btn btn-xs btn-outline-danger" onclick="tmExecBulk('archive')">Archive</button>
    </div>
</div>

<div class="glx-card <?= ($viewMode ?? 'list') === 'kanban' ? 'd-none' : '' ?>" id="tmListSection">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards mb-0" id="tmTasksTable">
            <thead>
                <tr>
                    <th style="width:28px;"><input type="checkbox" id="tmSelectAll"></th>
                    <th>Task ID</th>
                    <th>Title</th>
                    <th>Project / Milestone</th>
                    <th>Assignee</th>
                    <th>Dept</th>
                    <th>Priority</th>
                    <th>Status</th>
                    <th>Start Date</th>
                    <th>Due Date</th>
                    <th>Est / Act</th>
                    <th>Progress</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($taskList === []): ?>
                <tr><td colspan="13" class="text-center py-4 glx-helper-text">No tasks match your filters.</td></tr>
                <?php else: foreach ($taskList as $t): ?>
                <tr>
                    <td><input type="checkbox" class="tm-row-cb" value="<?= (int) $t['id'] ?>"></td>
                    <td class="fw-semibold text-nowrap"><a href="/tasks/<?= (int) $t['id'] ?>"><?= esc($t['task_code']) ?></a></td>
                    <td>
                        <a href="/tasks/<?= (int) $t['id'] ?>" class="text-decoration-none fw-medium" style="color:var(--glx-text);"><?= esc($t['title']) ?></a>
                        <?php if ($t['is_overdue']): ?><span class="glx-badge glx-badge-error ms-1">Overdue</span><?php endif; ?>
                        <?php if (! empty($t['crm_entity_type'])): ?><span class="glx-badge glx-badge-info ms-1"><?= strtoupper(esc($t['crm_entity_type'])) ?></span><?php endif; ?>
                    </td>
                    <td>
                        <div><?= esc($t['project_name'] ?: 'Independent') ?></div>
                        <?php if (! empty($t['milestone_name'])): ?><div class="glx-helper-text"><?= esc($t['milestone_name']) ?></div><?php endif; ?>
                    </td>
                    <td><?= esc($t['assignee_name'] ?: 'Unassigned') ?></td>
                    <td><?= esc($t['department_name'] ?: '-') ?></td>
                    <td><span class="glx-badge glx-badge-<?= $t['priority'] === 'Critical' ? 'error' : ($t['priority'] === 'High' ? 'warning' : 'neutral') ?>"><?= esc($t['priority']) ?></span></td>
                    <td>
                        <select class="form-select form-select-sm" style="width:135px;height:28px;font-size:11.5px;" onchange="GlopixcelTM.changeStatus(<?= (int) $t['id'] ?>, this.value)">
                            <?php foreach (config('TaskManagement')->statuses as $st): ?>
                                <option value="<?= esc($st) ?>" <?= $t['status'] === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td class="text-nowrap"><?= esc($t['planned_start_date'] ?: '-') ?></td>
                    <td class="text-nowrap"><?= esc($t['due_date'] ?: '-') ?></td>
                    <td class="text-nowrap"><?= esc((string) $t['estimated_hours']) ?>h / <?= esc((string) $t['actual_hours']) ?>h</td>
                    <td style="width:90px;">
                        <div class="d-flex align-items-center gap-1">
                            <div class="progress flex-grow-1" style="height:5px;"><div class="progress-bar" style="width:<?= (int) $t['progress_percent'] ?>%;background:var(--glx-primary);"></div></div>
                            <span class="glx-helper-text"><?= (int) $t['progress_percent'] ?>%</span>
                        </div>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="/tasks/<?= (int) $t['id'] ?>" class="btn btn-xs btn-outline-secondary">View</a>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Unified Kanban Board Section -->
<?php
$tmKanbanCols = ['Draft', 'Assigned', 'Acknowledged', 'In Progress', 'Submitted for Review', 'Blocked', 'Completed'];
$tmKanbanGrouped = array_fill_keys($tmKanbanCols, []);
foreach ($taskList as $kt) {
    $kst = in_array($kt['status'], $tmKanbanCols, true) ? $kt['status'] : 'Assigned';
    $tmKanbanGrouped[$kst][] = $kt;
}
?>
<div id="tmKanbanSection" class="<?= ($viewMode ?? 'list') === 'kanban' ? '' : 'd-none' ?>">
    <div class="d-flex gap-2 overflow-auto pb-3" style="align-items:flex-start;">
        <?php foreach ($tmKanbanCols as $col): ?>
        <div class="glx-card flex-shrink-0" style="width:265px;background:#F8F9FC;">
            <div class="glx-card-header py-2 px-2 d-flex justify-content-between align-items-center bg-white">
                <span class="fw-semibold" style="font-size:12px;"><?= esc($col) ?></span>
                <span class="glx-badge glx-badge-neutral"><?= count($tmKanbanGrouped[$col]) ?></span>
            </div>
            <div class="p-2 tm-kanban-col" data-status="<?= esc($col) ?>" style="min-height:420px;">
                <?php foreach ($tmKanbanGrouped[$col] as $t): ?>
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
</div>

<!-- Task Import Modal -->
<div class="modal fade" id="tmImportModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title fw-semibold">Import Tasks (CSV / Excel)</h6>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-3">
                <div class="mb-3">
                    <label class="form-label">Select CSV or XLSX File</label>
                    <input type="file" id="tmImportFile" class="form-control" accept=".csv,.xlsx,.xls">
                </div>
                <div id="tmImportMappingArea" class="d-none"></div>
            </div>
            <div class="modal-footer py-2 px-3">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary btn-sm d-none" id="tmConfirmImportBtn">Confirm Import</button>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$('#tmSelectAll').on('change', function () {
    $('.tm-row-cb').prop('checked', $(this).is(':checked')).trigger('change');
});

$(document).on('change', '.tm-row-cb', function () {
    const cnt = $('.tm-row-cb:checked').length;
    $('#tmSelectedCount').text(cnt);
    $('#tmBulkBar').toggleClass('d-none', cnt === 0);
});

async function tmExecBulk(action) {
    const ids = $('.tm-row-cb:checked').map((_, el) => parseInt(el.value, 10)).get();
    const payload = { task_ids: ids, action: action };
    if (action === 'status') payload.status = $('#tmBulkStatus').val();
    if (action === 'priority') payload.priority = $('#tmBulkPriority').val();
    const res = await Glopixcel.apiFetch('/tasks/bulk', { method: 'POST', body: payload });
    if (res.success) {
        Glopixcel.toast(res.message, 'success');
        setTimeout(() => window.location.reload(), 400);
    } else {
        Glopixcel.toast(res.message || 'Bulk failed', 'error');
    }
}

$('#tmSaveViewBtn').on('click', async function () {
    const { value: viewName } = await Swal.fire({ title: 'Save Custom View', input: 'text', inputPlaceholder: 'e.g., Critical Client Tasks', showCancelButton: true });
    if (viewName) {
        const filters = Object.fromEntries(new FormData(document.getElementById('tmFilterForm')).entries());
        const res = await Glopixcel.apiFetch('/tasks/saved-views', { method: 'POST', body: { name: viewName, filters } });
        if (res.success) Glopixcel.toast('View saved', 'success');
    }
});

let tmImportToken = '';
$('#tmImportFile').on('change', async function () {
    const file = this.files[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('file', file);
    const csrfName = $('meta[name="csrf-token-name"]').attr('content');
    const csrfVal = $('meta[name="csrf-token-value"]').attr('content');
    fd.append(csrfName, csrfVal);

    const resp = await fetch('/tasks/import/preview', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const res = await resp.json();
    if (res.csrf_token) $('meta[name="csrf-token-value"]').attr('content', res.csrf_token);
    if (!res.success) {
        Glopixcel.toast(res.message || 'Parse error', 'error');
        return;
    }
    tmImportToken = res.data.token;
    const fields = ['', 'title', 'description', 'priority', 'due_date', 'planned_start_date', 'estimated_hours', 'project_name', 'assignee_lookup'];
    let html = `<p class="mb-2" style="font-size:12px;">Detected <strong>${res.data.total_rows}</strong> rows. Verify mapping:</p><div class="row g-2 mb-2">`;
    res.data.headers.forEach((h, i) => {
        const def = res.data.suggested_map[i] || '';
        html += `<div class="col-4"><label class="form-label mb-1">${Glopixcel.escapeHtml(h)}</label><select class="form-select form-select-sm tm-imp-col" data-idx="${i}">`;
        fields.forEach(f => { html += `<option value="${f}" ${f === def ? 'selected' : ''}>${f || '-- Skip --'}</option>`; });
        html += `</select></div>`;
    });
    html += '</div>';
    $('#tmImportMappingArea').html(html).removeClass('d-none');
    $('#tmConfirmImportBtn').removeClass('d-none');
});

$('#tmConfirmImportBtn').on('click', async function () {
    const map = {};
    $('.tm-imp-col').each(function () { map[$(this).data('idx')] = $(this).val(); });
    const res = await Glopixcel.apiFetch('/tasks/import/confirm', { method: 'POST', body: { token: tmImportToken, column_map: map } });
    if (res.success) {
        Glopixcel.toast(res.message, 'success');
        setTimeout(() => window.location.reload(), 500);
    } else {
        Glopixcel.toast(res.message || 'Import error', 'error');
    }
});

// Unified List / Kanban View Switcher
$('#btnTmListView').on('click', function () {
    $(this).addClass('active btn-soft-primary');
    $('#btnTmKanbanView').removeClass('active btn-soft-primary');
    $('#tmListSection').removeClass('d-none');
    $('#tmKanbanSection').addClass('d-none');
});
$('#btnTmKanbanView').on('click', function () {
    $(this).addClass('active btn-soft-primary');
    $('#btnTmListView').removeClass('active btn-soft-primary');
    $('#tmKanbanSection').removeClass('d-none');
    $('#tmListSection').addClass('d-none');
});

document.querySelectorAll('.tm-kanban-col').forEach(function (colEl) {
    if (typeof Sortable === 'undefined') return;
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
