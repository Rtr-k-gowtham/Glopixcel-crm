<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Task &amp; Milestone Calendar</h1>
        <p class="glx-page-subtitle">Drag-and-drop task rescheduling with real-time conflict validation</p>
    </div>
    <div class="d-flex gap-2">
        <a href="/tasks" class="btn btn-outline-secondary btn-sm"><i data-lucide="list"></i> List</a>
        <a href="/tm/gantt" class="btn btn-outline-secondary btn-sm"><i data-lucide="gantt-chart"></i> Gantt</a>
        <button type="button" class="btn btn-primary btn-sm" onclick="GlopixcelTM.openQuickTask()"><i data-lucide="plus"></i> Schedule Task</button>
    </div>
</div>

<div class="glx-card p-3">
    <div id="tmCalendar"></div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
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
            let res = await Glopixcel.apiFetch(`/tasks/${info.event.id}/schedule`, {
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
                res = await Glopixcel.apiFetch(`/tasks/${info.event.id}/schedule`, {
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
});
</script>
<?= $this->endSection() ?>
