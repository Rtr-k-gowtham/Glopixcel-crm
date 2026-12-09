/* Glopixcel CRM Follow-up Management JS */
(function (window) {
    'use strict';

    window.GlopixcelFollowUps = {
        init: function () {
            const tbody = document.getElementById('fuTbody');
            const drawerEl = document.getElementById('fuOffcanvas');
            const drawer = drawerEl ? new bootstrap.Offcanvas(drawerEl) : null;
            const form = document.getElementById('fuForm');
            const searchInp = document.getElementById('fuSearch');
            const userFilter = document.getElementById('fuUserFilter');

            let activeBucket = '';
            let rows = [];
            let calendar = null;

            async function loadList() {
                const params = new URLSearchParams();
                if (activeBucket) params.set('bucket', activeBucket);
                if (searchInp && searchInp.value.trim()) params.set('search', searchInp.value.trim());
                if (userFilter && userFilter.value) params.set('assigned_user_id', userFilter.value);

                const res = await Glopixcel.apiFetch('/api/follow-ups?' + params.toString());
                if (!res.ok || !res.data?.success) return;

                const { items, counters } = res.data.data;
                rows = items || [];

                document.getElementById('cntToday').textContent = counters.today;
                document.getElementById('cntUpcoming').textContent = counters.upcoming;
                document.getElementById('cntOverdue').textContent = counters.overdue;
                document.getElementById('cntCompleted').textContent = counters.completed;

                if (!rows.length) {
                    tbody.innerHTML = '<tr><td colspan="10" class="text-center glx-helper-text py-4">No follow-ups found for this filter.</td></tr>';
                } else {
                    tbody.innerHTML = rows.map(r => {
                        let statusBadge = '<span class="glx-badge glx-badge-warning">Pending</span>';
                        if (r.status === 'Completed') {
                            statusBadge = '<span class="glx-badge glx-badge-success">Completed</span>';
                        } else if (r.status === 'Cancelled') {
                            statusBadge = '<span class="glx-badge glx-badge-neutral">Cancelled</span>';
                        } else if (r.is_overdue) {
                            statusBadge = '<span class="glx-badge glx-badge-error">Overdue</span>';
                        }

                        const ltColor = r.lead_type_color || '#9224CC';
                        const ltBadge = '<span class="glx-badge" style="background:' + ltColor + '18;color:' + ltColor + ';border:1px solid ' + ltColor + '44;">' + Glopixcel.escapeHtml(r.lead_type_name || '-') + '</span>';

                        return '<tr>' +
                            '<td class="fw-medium"><a href="/leads/view/' + r.lead_id + '" style="color:var(--glx-text);">' + Glopixcel.escapeHtml(r.company_name) + '</a><div class="glx-helper-text">' + Glopixcel.escapeHtml(r.lead_code) + '</div></td>' +
                            '<td>' + Glopixcel.escapeHtml(r.contact_person || '-') + '</td>' +
                            '<td class="text-nowrap">' + Glopixcel.escapeHtml(r.phone_number || '-') + '</td>' +
                            '<td class="text-nowrap fw-medium">' + Glopixcel.escapeHtml(r.follow_up_date) + '</td>' +
                            '<td class="text-nowrap">' + Glopixcel.escapeHtml(r.follow_up_time ? r.follow_up_time.slice(0, 5) : '-') + '</td>' +
                            '<td>' + ltBadge + '</td>' +
                            '<td>' + Glopixcel.escapeHtml(r.assigned_user_name || '-') + '</td>' +
                            '<td>' + statusBadge + '</td>' +
                            '<td style="max-width:200px;" class="text-truncate" title="' + Glopixcel.escapeHtml(r.notes || '') + '">' + Glopixcel.escapeHtml(r.notes || '-') + '</td>' +
                            '<td class="text-end text-nowrap">' +
                                (r.status === 'Pending' ? '<button class="btn btn-outline-success btn-xs me-1" data-action="complete" data-id="' + r.id + '" title="Mark Completed"><i data-lucide="check"></i></button>' : '') +
                                '<button class="btn btn-outline-secondary btn-xs me-1" data-action="edit" data-id="' + r.id + '" title="Edit / Reschedule"><i data-lucide="pencil"></i></button>' +
                                (r.status === 'Pending' ? '<button class="btn btn-outline-secondary btn-xs" data-action="cancel" data-id="' + r.id + '" title="Cancel"><i data-lucide="x"></i></button>' : '') +
                            '</td>' +
                        '</tr>';
                    }).join('');
                    Glopixcel.refreshIcons();
                }

                if (calendar) {
                    calendar.refetchEvents();
                }
            }

            // Summary Pill Filters
            document.querySelectorAll('.glx-fu-pill').forEach(pill => {
                pill.addEventListener('click', function () {
                    const b = this.dataset.bucket;
                    activeBucket = (activeBucket === b) ? '' : b;
                    document.querySelectorAll('.glx-fu-pill').forEach(p => p.classList.toggle('active', p.dataset.bucket === activeBucket));
                    loadList();
                });
            });

            // View Toggle (List vs Calendar)
            document.getElementById('btnFuListView').addEventListener('click', function () {
                this.classList.add('active', 'btn-soft-primary');
                document.getElementById('btnFuCalendarView').classList.remove('active', 'btn-soft-primary');
                document.getElementById('fuListSection').classList.remove('d-none');
                document.getElementById('fuCalendarSection').classList.add('d-none');
            });

            document.getElementById('btnFuCalendarView').addEventListener('click', function () {
                this.classList.add('active', 'btn-soft-primary');
                document.getElementById('btnFuListView').classList.remove('active', 'btn-soft-primary');
                document.getElementById('fuListSection').classList.add('d-none');
                document.getElementById('fuCalendarSection').classList.remove('d-none');

                if (!calendar) {
                    calendar = new FullCalendar.Calendar(document.getElementById('fuCalendar'), {
                        initialView: 'dayGridMonth',
                        height: 580,
                        headerToolbar: {
                            left: 'prev,next today',
                            center: 'title',
                            right: 'dayGridMonth,timeGridWeek,listWeek'
                        },
                        events: '/api/follow-ups?format=calendar',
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

            function openCreate() {
                form.reset();
                Glopixcel.clearFormErrors(form);
                form.querySelector('[name="id"]').value = '';
                document.getElementById('fuDrawerTitle').textContent = 'Add Follow-up';
                document.getElementById('fuLeadSelectWrap').classList.remove('d-none');
                form.querySelector('[name="lead_id"]').disabled = false;
                $('#fuLeadId').val('').trigger('change');
                drawer.show();
            }

            function openEdit(item) {
                form.reset();
                Glopixcel.clearFormErrors(form);
                form.querySelector('[name="id"]').value = item.id;
                document.getElementById('fuDrawerTitle').textContent = 'Edit / Reschedule — ' + item.company_name;
                $('#fuLeadId').val(item.lead_id).trigger('change');
                form.querySelector('[name="lead_id"]').disabled = true;
                form.querySelector('[name="follow_up_date"]').value = item.follow_up_date;
                form.querySelector('[name="follow_up_time"]').value = item.follow_up_time ? item.follow_up_time.slice(0, 5) : '';
                form.querySelector('[name="assigned_user_id"]').value = item.assigned_user_id || '';
                form.querySelector('[name="status"]').value = item.status;
                form.querySelector('[name="notes"]').value = item.notes || '';
                drawer.show();
            }

            document.getElementById('btnAddFollowUp').addEventListener('click', openCreate);

            form.addEventListener('submit', async function (e) {
                e.preventDefault();
                Glopixcel.clearFormErrors(form);
                const id = form.querySelector('[name="id"]').value;
                const payload = Object.fromEntries(new FormData(form).entries());
                const url = id ? ('/api/follow-ups/' + id) : '/api/follow-ups';
                const method = id ? 'PUT' : 'POST';

                const res = await Glopixcel.apiFetch(url, { method, body: JSON.stringify(payload) });
                if (res.ok && res.data?.success) {
                    drawer.hide();
                    Glopixcel.toast(res.data.message, 'success');
                    loadList();
                } else {
                    Glopixcel.showFormErrors(form, res.data?.errors);
                    Glopixcel.toast(res.data?.message || 'Unable to save follow-up.', 'error');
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
                    const res = await Glopixcel.apiFetch('/api/follow-ups/' + compBtn.dataset.id, {
                        method: 'PUT',
                        body: JSON.stringify({ status: 'Completed' })
                    });
                    if (res.ok && res.data?.success) {
                        Glopixcel.toast('Follow-up marked as Completed.', 'success');
                        loadList();
                    }
                }
                if (cancBtn) {
                    const res = await Glopixcel.apiFetch('/api/follow-ups/' + cancBtn.dataset.id, {
                        method: 'PUT',
                        body: JSON.stringify({ status: 'Cancelled' })
                    });
                    if (res.ok && res.data?.success) {
                        Glopixcel.toast('Follow-up cancelled.', 'success');
                        loadList();
                    }
                }
            });

            let timer = null;
            searchInp?.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(loadList, 240); });
            userFilter?.addEventListener('change', loadList);

            loadList();
        }
    };
})(window);
