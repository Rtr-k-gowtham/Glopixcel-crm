<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$tab = $activeTab ?? 'calendar';
$ganttList = $ganttTasks ?? [];
?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Calendar &amp; Gantt Chart</h1>
        <p class="glx-page-subtitle">Schedule tasks on calendar or inspect timeline &amp; progress bars in one place</p>
    </div>
    <div class="d-flex gap-2 flex-wrap align-items-center">
        <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-secondary <?= $tab !== 'gantt' ? 'active btn-soft-primary' : '' ?>" id="btnPlanCal">
                <i data-lucide="calendar"></i> Calendar
            </button>
            <button type="button" class="btn btn-outline-secondary <?= $tab === 'gantt' ? 'active btn-soft-primary' : '' ?>" id="btnPlanGantt">
                <i data-lucide="gantt-chart"></i> Gantt Chart
            </button>
        </div>
        <a href="/tasks" class="btn btn-outline-secondary btn-sm"><i data-lucide="list"></i> All Tasks</a>
        <button type="button" class="btn btn-primary btn-sm" onclick="GlopixcelTM.openQuickTask()"><i data-lucide="plus"></i> Schedule Task</button>
    </div>
</div>

<!-- Calendar Section -->
<div class="glx-card p-3 <?= $tab === 'gantt' ? 'd-none' : '' ?>" id="planCalendarSection">
    <div id="tmCalendar"></div>
</div>

<!-- Gantt Chart Section -->
<div id="planGanttSection" class="<?= $tab === 'gantt' ? '' : 'd-none' ?>">
    <div class="glx-card mb-2">
        <div class="glx-card-body py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <form method="get" action="/calendar" class="d-flex gap-2 align-items-center">
                <input type="hidden" name="tab" value="gantt">
                <select name="project_id" class="form-select form-select-sm" style="width:220px;" onchange="this.form.submit()">
                    <option value="">All Projects</option>
                    <?php foreach (($projects ?? []) as $p): ?>
                        <option value="<?= (int) $p['id'] ?>" <?= (string) ($projectId ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= esc($p['project_code'] . ' · ' . $p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn btn-outline-secondary active" onclick="tmSetGanttZoom('day', this)">Day</button>
                <button type="button" class="btn btn-outline-secondary" onclick="tmSetGanttZoom('week', this)">Week</button>
                <button type="button" class="btn btn-outline-secondary" onclick="tmSetGanttZoom('month', this)">Month</button>
            </div>
        </div>
    </div>

    <?php
    $dates = [];
    $minTs = time();
    $maxTs = strtotime('+14 days');
    foreach ($ganttList as $gt) {
        if (! empty($gt['planned_start_date'])) $minTs = min($minTs, strtotime($gt['planned_start_date']));
        if (! empty($gt['due_date'])) $maxTs = max($maxTs, strtotime($gt['due_date']));
    }
    $totalDays = max(14, min(45, (int) ceil(($maxTs - $minTs) / 86400) + 2));
    for ($i = 0; $i < $totalDays; $i++) {
        $dates[] = date('Y-m-d', strtotime("+{$i} days", $minTs));
    }
    ?>

    <div class="glx-card">
        <div class="glx-table-wrap">
            <table class="table table-bordered align-middle mb-0" id="tmGanttTable" style="font-size:11.5px;">
                <thead>
                    <tr>
                        <th style="min-width:240px;position:sticky;left:0;background:#fff;z-index:2;">Task / Project</th>
                        <th style="min-width:110px;">Assignee</th>
                        <?php foreach ($dates as $d): ?>
                            <th class="text-center text-nowrap tm-gantt-col" style="min-width:34px;"><?= date('d M', strtotime($d)) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($ganttList === []): ?>
                    <tr><td colspan="<?= count($dates) + 2 ?>" class="text-center py-4 glx-helper-text">No tasks scheduled yet.</td></tr>
                    <?php else: foreach ($ganttList as $gt):
                        $st = $gt['planned_start_date'] ?: ($gt['due_date'] ?: date('Y-m-d'));
                        $en = $gt['due_date'] ?: $st;
                    ?>
                    <tr>
                        <td style="position:sticky;left:0;background:#fff;z-index:1;">
                            <a href="/tasks/<?= (int) $gt['id'] ?>" class="fw-semibold text-decoration-none"><?= esc($gt['task_code']) ?></a>
                            <span class="ms-1"><?= esc($gt['title']) ?></span>
                        </td>
                        <td class="text-nowrap"><?= esc($gt['assignee_name'] ?: '-') ?></td>
                        <?php foreach ($dates as $d):
                            $inBar = ($d >= $st && $d <= $en);
                            $barColor = $gt['status'] === 'Completed' ? '#16A34A' : ($gt['is_overdue'] ? '#DC2626' : '#9224CC');
                        ?>
                        <td class="p-0 text-center tm-gantt-col" title="<?= esc($gt['task_code'] . ': ' . $st . ' -> ' . $en . ' (' . $gt['progress_percent'] . '%)') ?>">
                            <?php if ($inBar): ?>
                                <div style="height:18px;background:<?= $barColor ?>;opacity:0.85;"></div>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
function tmSetGanttZoom(mode, btn) {
    $(btn).siblings().removeClass('active');
    $(btn).addClass('active');
    const w = mode === 'day' ? '44px' : (mode === 'week' ? '26px' : '16px');
    document.querySelectorAll('.tm-gantt-col').forEach(el => { el.style.minWidth = w; });
}

document.addEventListener('DOMContentLoaded', function () {
    const calEl = document.getElementById('tmCalendar');
    const calendar = new FullCalendar.Calendar(calEl, {
        initialView: 'dayGridMonth',
        height: 620,
        editable: true,
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
        },
        events: <?= $eventsJson ?>,
        eventDrop: async function (info) {
            if (String(info.event.id).startsWith('mls-')) {
                info.revert();
                return;
            }
            const newStart = info.event.startStr.substring(0, 10);
            const newEnd = info.event.endStr ? info.event.endStr.substring(0, 10) : newStart;
            let res = await Glopixcel.callJson(`/tasks/${info.event.id}/schedule`, {
                method: 'POST',
                body: { planned_start_date: newStart, due_date: newEnd }
            });
            if (!res.success && res.errors && res.errors.conflicts && res.errors.conflicts.length) {
                const msg = res.errors.conflicts.map(c => c.message).join('<br>');
                const { value: reason } = await Swal.fire({
                    title: 'Schedule Conflict Detected',
                    html: `<div style="font-size:12px;text-align:left;">${msg}</div>`,
                    input: 'text',
                    inputLabel: 'Override reason required to proceed',
                    showCancelButton: true
                });
                if (!reason) { info.revert(); return; }
                res = await Glopixcel.callJson(`/tasks/${info.event.id}/schedule`, {
                    method: 'POST',
                    body: { planned_start_date: newStart, due_date: newEnd, override_reason: reason }
                });
            }
            if (res.success) {
                Glopixcel.toast('Schedule updated', 'success');
            } else {
                info.revert();
                Glopixcel.toast(res.message || 'Reschedule failed', 'error');
            }
        }
    });
    calendar.render();

    document.getElementById('btnPlanCal').addEventListener('click', function () {
        this.classList.add('active', 'btn-soft-primary');
        document.getElementById('btnPlanGantt').classList.remove('active', 'btn-soft-primary');
        document.getElementById('planCalendarSection').classList.remove('d-none');
        document.getElementById('planGanttSection').classList.add('d-none');
        calendar.updateSize();
    });

    document.getElementById('btnPlanGantt').addEventListener('click', function () {
        this.classList.add('active', 'btn-soft-primary');
        document.getElementById('btnPlanCal').classList.remove('active', 'btn-soft-primary');
        document.getElementById('planGanttSection').classList.remove('d-none');
        document.getElementById('planCalendarSection').classList.add('d-none');
    });
});
</script>
<?= $this->endSection() ?>
