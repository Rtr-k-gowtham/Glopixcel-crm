/* Glopixcel CRM Meetings Module JS */
(function (window, $) {
    'use strict';

    window.GlopixcelMeetings = {
        init: function () {
            const tbody = document.getElementById('mtTbody');
            const modalEl = document.getElementById('mtModal');
            const modal = modalEl ? new bootstrap.Modal(modalEl) : null;
            const form = document.getElementById('mtForm');
            const filterType = document.getElementById('mtFilterType');
            const filterStatus = document.getElementById('mtFilterStatus');

            let rows = [];
            let calendar = null;

            function toggleMeetingModeFields() {
                const mode = form.querySelector('[name="meeting_type"]').value;
                const isOnline = mode === 'Online';
                document.getElementById('mtLinkGroup').classList.toggle('d-none', !isOnline);
                document.getElementById('mtLocationGroup').classList.toggle('d-none', isOnline);
            }

            form.querySelector('[name="meeting_type"]').addEventListener('change', toggleMeetingModeFields);

            async function loadMeetings() {
                const params = new URLSearchParams();
                if (filterType.value) params.set('meeting_type', filterType.value);
                if (filterStatus.value) params.set('status', filterStatus.value);

                const res = await Glopixcel.apiFetch('/api/meetings?' + params.toString());
                if (!res.ok || !res.data?.success) return;

                rows = res.data.data || [];
                if (!rows.length) {
                    tbody.innerHTML = '<tr><td colspan="8" class="text-center glx-helper-text py-4">No meetings scheduled.</td></tr>';
                } else {
                    tbody.innerHTML = rows.map(r => {
                        const statusBadge = r.status === 'Completed'
                            ? '<span class="glx-badge glx-badge-success">Completed</span>'
                            : (r.status === 'Cancelled'
                                ? '<span class="glx-badge glx-badge-neutral">Cancelled</span>'
                                : '<span class="glx-badge glx-badge-primary">Scheduled</span>');

                        const modeBadge = r.meeting_type === 'Online'
                            ? '<span class="glx-badge glx-badge-info">Online</span>'
                            : '<span class="glx-badge glx-badge-neutral">Offline</span>';

                        const venue = r.meeting_type === 'Online'
                            ? (r.meeting_link ? '<a href="' + Glopixcel.escapeHtml(r.meeting_link) + '" target="_blank" rel="noopener">Join Link</a>' : '-')
                            : Glopixcel.escapeHtml(r.meeting_location || '-');

                        return '<tr>' +
                            '<td class="fw-medium"><a href="/leads/view/' + r.lead_id + '" style="color:var(--glx-text);">' + Glopixcel.escapeHtml(r.company_name) + '</a><div class="glx-helper-text">' + Glopixcel.escapeHtml(r.lead_code) + '</div></td>' +
                            '<td>' + modeBadge + '</td>' +
                            '<td class="text-nowrap fw-medium">' + Glopixcel.escapeHtml(r.meeting_date) + ' ' + Glopixcel.escapeHtml(r.meeting_time ? r.meeting_time.slice(0, 5) : '') + '</td>' +
                            '<td>' + venue + '</td>' +
                            '<td>' + Glopixcel.escapeHtml(r.agenda || '-') + '</td>' +
                            '<td>' + Glopixcel.escapeHtml(r.assigned_user_name || '-') + '</td>' +
                            '<td>' + statusBadge + '</td>' +
                            '<td class="text-end text-nowrap">' +
                                (r.status === 'Scheduled' ? '<button class="btn btn-outline-success btn-xs me-1" data-action="complete" data-id="' + r.id + '" title="Mark Completed"><i data-lucide="check"></i></button>' : '') +
                                '<button class="btn btn-outline-secondary btn-xs me-1" data-action="edit" data-id="' + r.id + '" title="Edit / Reschedule"><i data-lucide="pencil"></i></button>' +
                                (r.status === 'Scheduled' ? '<button class="btn btn-outline-secondary btn-xs" data-action="cancel" data-id="' + r.id + '" title="Cancel"><i data-lucide="x"></i></button>' : '') +
                            '</td>' +
                        '</tr>';
                    }).join('');
                    Glopixcel.refreshIcons();
                }

                if (calendar) calendar.refetchEvents();
            }

            function openCreate() {
                form.reset();
                Glopixcel.clearFormErrors(form);
                form.querySelector('[name="id"]').value = '';
                document.getElementById('mtModalTitle').textContent = 'Schedule Meeting';
                $('#mtLeadId').prop('disabled', false).val('').trigger('change');
                toggleMeetingModeFields();
                modal.show();
            }

            function openEdit(item) {
                form.reset();
                Glopixcel.clearFormErrors(form);
                form.querySelector('[name="id"]').value = item.id;
                document.getElementById('mtModalTitle').textContent = 'Edit / Reschedule — ' + item.company_name;
                $('#mtLeadId').val(item.lead_id).trigger('change').prop('disabled', true);
                form.querySelector('[name="meeting_type"]').value = item.meeting_type;
                form.querySelector('[name="meeting_date"]').value = item.meeting_date;
                form.querySelector('[name="meeting_time"]').value = item.meeting_time ? item.meeting_time.slice(0, 5) : '';
                form.querySelector('[name="meeting_link"]').value = item.meeting_link || '';
                form.querySelector('[name="meeting_location"]').value = item.meeting_location || '';
                form.querySelector('[name="assigned_user_id"]').value = item.assigned_user_id || '';
                form.querySelector('[name="agenda"]').value = item.agenda || '';
                form.querySelector('[name="notes"]').value = item.notes || '';
                form.querySelector('[name="status"]').value = item.status;
                toggleMeetingModeFields();
                modal.show();
            }

            document.getElementById('btnAddMeeting').addEventListener('click', openCreate);

            document.getElementById('btnMtListView').addEventListener('click', function () {
                this.classList.add('active', 'btn-soft-primary');
                document.getElementById('btnMtCalendarView').classList.remove('active', 'btn-soft-primary');
                document.getElementById('mtListSection').classList.remove('d-none');
                document.getElementById('mtCalendarSection').classList.add('d-none');
            });

            document.getElementById('btnMtCalendarView').addEventListener('click', function () {
                this.classList.add('active', 'btn-soft-primary');
                document.getElementById('btnMtListView').classList.remove('active', 'btn-soft-primary');
                document.getElementById('mtListSection').classList.add('d-none');
                document.getElementById('mtCalendarSection').classList.remove('d-none');

                if (!calendar) {
                    calendar = new FullCalendar.Calendar(document.getElementById('mtCalendar'), {
                        initialView: 'dayGridMonth',
                        height: 580,
                        headerToolbar: {
                            left: 'prev,next today',
                            center: 'title',
                            right: 'dayGridMonth,timeGridWeek,listWeek'
                        },
                        events: '/api/meetings?format=calendar',
                        eventClick: function (info) {
                            const r = info.event.extendedProps;
                            if (r) openEdit(r);
                        }
                    });
                    calendar.render();
                } else {
                    calendar.updateSize();
                    calendar.refetchEvents();
                }
            });

            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                Glopixcel.clearFormErrors(form);
                const id = form.querySelector('[name="id"]').value;
                const payload = Object.fromEntries(new FormData(form).entries());
                const url = id ? ('/api/meetings/' + id) : '/api/meetings';
                const method = id ? 'PUT' : 'POST';

                const res = await Glopixcel.apiFetch(url, { method, body: JSON.stringify(payload) });
                if (res.ok && res.data?.success) {
                    modal.hide();
                    Glopixcel.toast(res.data.message, 'success');
                    loadMeetings();
                } else {
                    Glopixcel.showFormErrors(form, res.data?.errors);
                    Glopixcel.toast(res.data?.message || 'Unable to save meeting.', 'error');
                }
            });

            tbody.addEventListener('click', async function (e) {
                const editBtn = e.target.closest('[data-action="edit"]');
                const compBtn = e.target.closest('[data-action="complete"]');
                const cancBtn = e.target.closest('[data-action="cancel"]');

                if (editBtn) {
                    const item = rows.find(r => String(r.id) === String(editBtn.dataset.id));
                    if (item) openEdit(item);
                }
                if (compBtn) {
                    const res = await Glopixcel.apiFetch('/api/meetings/' + compBtn.dataset.id, {
                        method: 'PUT',
                        body: JSON.stringify({ status: 'Completed' })
                    });
                    if (res.ok && res.data?.success) {
                        Glopixcel.toast('Meeting marked Completed.', 'success');
                        loadMeetings();
                    }
                }
                if (cancBtn) {
                    const res = await Glopixcel.apiFetch('/api/meetings/' + cancBtn.dataset.id, {
                        method: 'PUT',
                        body: JSON.stringify({ status: 'Cancelled' })
                    });
                    if (res.ok && res.data?.success) {
                        Glopixcel.toast('Meeting cancelled.', 'success');
                        loadMeetings();
                    }
                }
            });

            filterType.addEventListener('change', loadMeetings);
            filterStatus.addEventListener('change', loadMeetings);

            loadMeetings();
        }
    };
})(window, window.jQuery);
