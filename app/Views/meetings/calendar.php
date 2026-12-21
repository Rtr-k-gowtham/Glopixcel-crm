<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= $this->include('meetings/_nav') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Meeting Calendar</h1>
        <p class="glx-page-subtitle">Interactive schedule across team organizers with Google Calendar &amp; drag-and-drop conflict validation.</p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="/meetings/list" class="btn btn-outline-secondary btn-sm"><i data-lucide="list"></i> List View</a>
        <?php if (crm_current_user()?->can('meetings.create')): ?>
            <button type="button" class="btn btn-primary btn-sm" id="btnCalScheduleMeeting">
                <i data-lucide="plus"></i> Schedule Meeting
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="glx-card mb-3 p-2">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select id="calFilterEmployee" class="form-select form-select-sm" style="width:180px;">
                <option value="">All Employees</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?= (int) $u['id'] ?>"><?= esc($u['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="calFilterStatus" class="form-select form-select-sm" style="width:160px;">
                <option value="">All Statuses</option>
                <option value="Scheduled">Scheduled</option>
                <option value="Rescheduled">Rescheduled</option>
                <option value="Pending Confirmation">Pending Confirmation</option>
                <option value="Completed">Completed</option>
                <option value="Cancelled">Cancelled</option>
            </select>
        </div>
        <div class="d-flex align-items-center gap-2 glx-helper-text">
            <span><span class="d-inline-block rounded-circle" style="width:8px;height:8px;background:#2563EB;"></span> Scheduled</span>
            <span><span class="d-inline-block rounded-circle" style="width:8px;height:8px;background:#9224CC;"></span> Rescheduled</span>
            <span><span class="d-inline-block rounded-circle" style="width:8px;height:8px;background:#16A34A;"></span> Completed</span>
            <span><span class="d-inline-block rounded-circle" style="width:8px;height:8px;background:#D97706;"></span> Pending</span>
            <span><span class="d-inline-block rounded-circle" style="width:8px;height:8px;background:#DC2626;"></span> Cancelled</span>
        </div>
    </div>
</div>

<div class="glx-card p-3">
    <div id="gmeetFullCalendar"></div>
</div>

<?= $this->include('meetings/_schedule_drawer') ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/gmeet-meetings.js?v=<?= @filemtime(FCPATH . 'assets/js/gmeet-meetings.js') ?: '1' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    GlopixcelGMeet.init({
        onSaved: () => cal && cal.refetchEvents()
    });
    document.getElementById('btnCalScheduleMeeting')?.addEventListener('click', () => GlopixcelGMeet.openDrawer());

    const el = document.getElementById('gmeetFullCalendar');
    if (!el || !window.FullCalendar) return;

    const cal = new FullCalendar.Calendar(el, {
        initialView: 'dayGridMonth',
        height: 640,
        editable: true,
        selectable: true,
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
        },
        events: function (info, successCb, failCb) {
            const qs = new URLSearchParams({
                start: info.startStr.slice(0, 10),
                end: info.endStr.slice(0, 10),
                employee_id: document.getElementById('calFilterEmployee')?.value || '',
                meeting_status: document.getElementById('calFilterStatus')?.value || ''
            });
            fetch('/api/meetings/calendar?' + qs.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.json())
                .then(data => successCb(Array.isArray(data) ? data : []))
                .catch(err => failCb(err));
        },
        dateClick: function (info) {
            const datePart = info.dateStr.slice(0, 10);
            const timePart = info.dateStr.length > 10 ? info.dateStr.slice(11, 16) : '10:30';
            GlopixcelGMeet.openDrawer({ date: datePart, startTime: timePart });
        },
        eventClick: function (info) {
            const p = info.event.extendedProps || {};
            const meetBtn = p.google_meet_link ? `<a href="${p.google_meet_link}" target="_blank" class="btn btn-primary btn-sm me-1">Join Google Meet</a>` : '';
            Swal.fire({
                title: Glopixcel.escapeHtml(p.meeting_title || info.event.title),
                html: `<div class="text-start" style="font-size:12.5px;">
                    <div><strong>Code:</strong> ${Glopixcel.escapeHtml(p.meeting_number || '')}</div>
                    <div><strong>Lead:</strong> ${Glopixcel.escapeHtml(p.company_name || '')} (${Glopixcel.escapeHtml(p.contact_person || '')})</div>
                    <div><strong>Organizer:</strong> ${Glopixcel.escapeHtml(p.organizer_name || 'Team')}</div>
                    <div><strong>Status:</strong> ${Glopixcel.escapeHtml(p.meeting_status || '')}</div>
                    <div class="mt-2">${meetBtn}<a href="/meetings/${info.event.id}" class="btn btn-outline-secondary btn-sm">Open Details</a></div>
                </div>`,
                showConfirmButton: false,
                showCloseButton: true
            });
        },
        eventDrop: async function (info) {
            const st = info.event.start;
            const pad = n => String(n).padStart(2, '0');
            const newDate = st.getFullYear() + '-' + pad(st.getMonth() + 1) + '-' + pad(st.getDate());
            const newTime = pad(st.getHours()) + ':' + pad(st.getMinutes());
            const res = await Glopixcel.apiFetch('/api/meetings/' + info.event.id + '/reschedule', {
                method: 'POST',
                body: JSON.stringify({ meeting_date: newDate, start_time: newTime, reason: 'Calendar drag reschedule', send_notifications: 1 })
            });
            if (!res.ok || !res.data?.success) {
                info.revert();
                Glopixcel.toast(res.data?.message || 'Unable to reschedule due to conflict.', 'error');
                return;
            }
            Glopixcel.toast('Meeting rescheduled.', 'success');
            cal.refetchEvents();
        }
    });
    cal.render();

    document.getElementById('calFilterEmployee')?.addEventListener('change', () => cal.refetchEvents());
    document.getElementById('calFilterStatus')?.addEventListener('change', () => cal.refetchEvents());
});
</script>
<?= $this->endSection() ?>
