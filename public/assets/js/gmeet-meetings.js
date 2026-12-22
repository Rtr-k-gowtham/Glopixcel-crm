(function (window) {
    'use strict';

    function genUuid() {
        return 'gm-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
    }

    function addMinutesToTime(timeStr, mins) {
        if (!timeStr || !/^\d{2}:\d{2}/.test(timeStr)) return '';
        const parts = timeStr.split(':').map(Number);
        let total = parts[0] * 60 + parts[1] + (parseInt(mins, 10) || 30);
        total = ((total % 1440) + 1440) % 1440;
        const h = String(Math.floor(total / 60)).padStart(2, '0');
        const m = String(total % 60).padStart(2, '0');
        return h + ':' + m;
    }

    const GlopixcelGMeet = {
        drawer: null,
        resModal: null,
        cancelModal: null,
        outcomeModal: null,
        onSavedCallback: null,

        init: function (opts = {}) {
            this.onSavedCallback = opts.onSaved || null;

            const drawerEl = document.getElementById('glxMeetDrawer');
            if (drawerEl && window.bootstrap) {
                this.drawer = bootstrap.Offcanvas.getOrCreateInstance(drawerEl);
            }
            const resEl = document.getElementById('glxRescheduleModal');
            if (resEl && window.bootstrap) this.resModal = bootstrap.Modal.getOrCreateInstance(resEl);
            const canEl = document.getElementById('glxCancelModal');
            if (canEl && window.bootstrap) this.cancelModal = bootstrap.Modal.getOrCreateInstance(canEl);
            const outEl = document.getElementById('glxOutcomeModal');
            if (outEl && window.bootstrap) this.outcomeModal = bootstrap.Modal.getOrCreateInstance(outEl);

            if (window.flatpickr && document.getElementById('gmDate')) {
                flatpickr('#gmDate', { dateFormat: 'Y-m-d', minDate: 'today' });
            }
            if (window.jQuery && jQuery.fn.select2 && document.getElementById('gmLeadSelect')) {
                jQuery('#gmLeadSelect').select2({
                    theme: 'bootstrap-5',
                    dropdownParent: jQuery('#glxMeetDrawer'),
                    width: '100%'
                });
                jQuery('#gmLeadSelect').on('change', () => this.syncLeadFields());
            } else {
                document.getElementById('gmLeadSelect')?.addEventListener('change', () => this.syncLeadFields());
            }

            document.getElementById('gmMode')?.addEventListener('change', () => this.toggleModeFields());
            document.getElementById('gmType')?.addEventListener('change', () => this.refreshDefaultTitle());
            document.getElementById('gmStartTime')?.addEventListener('change', () => { this.recalcEndTime(); this.checkAvailability(); });
            document.getElementById('gmDuration')?.addEventListener('change', () => { this.toggleCustomDuration(); this.recalcEndTime(); this.checkAvailability(); });
            document.getElementById('gmCustomDur')?.addEventListener('input', () => { this.recalcEndTime(); });
            document.getElementById('gmDate')?.addEventListener('change', () => this.checkAvailability());
            document.getElementById('gmOrganizer')?.addEventListener('change', () => this.checkAvailability());
            document.getElementById('btnGmCheckAvail')?.addEventListener('click', () => this.checkAvailability());

            document.getElementById('btnGmSaveDraft')?.addEventListener('click', () => this.submitSchedule('draft'));
            document.getElementById('btnGmScheduleOnly')?.addEventListener('click', () => this.submitSchedule('schedule'));
            document.getElementById('gmScheduleForm')?.addEventListener('submit', (e) => {
                e.preventDefault();
                this.submitSchedule('schedule_send');
            });

            document.getElementById('gmRescheduleForm')?.addEventListener('submit', (e) => {
                e.preventDefault();
                this.submitReschedule();
            });
            document.getElementById('gmCancelForm')?.addEventListener('submit', (e) => {
                e.preventDefault();
                this.submitCancel();
            });
            document.getElementById('gmOutcomeForm')?.addEventListener('submit', (e) => {
                e.preventDefault();
                this.submitOutcome();
            });

            document.addEventListener('click', (e) => {
                const copyBtn = e.target.closest('[data-gm-copy]');
                if (copyBtn) {
                    const url = copyBtn.getAttribute('data-gm-copy');
                    if (url) {
                        navigator.clipboard?.writeText(url);
                        Glopixcel.toast('Google Meet link copied.', 'success');
                    }
                }
                const waBtn = e.target.closest('[data-gm-whatsapp]');
                if (waBtn) this.sendWhatsApp(waBtn.getAttribute('data-gm-whatsapp'));
                const emBtn = e.target.closest('[data-gm-email]');
                if (emBtn) this.sendEmail(emBtn.getAttribute('data-gm-email'));
                const resBtn = e.target.closest('[data-gm-reschedule]');
                if (resBtn) this.openReschedule(
                    resBtn.getAttribute('data-gm-reschedule'),
                    resBtn.getAttribute('data-date') || '',
                    resBtn.getAttribute('data-time') || '',
                    resBtn.getAttribute('data-dur') || 30
                );
                const canBtn = e.target.closest('[data-gm-cancel]');
                if (canBtn) this.openCancel(canBtn.getAttribute('data-gm-cancel'));
                const outBtn = e.target.closest('[data-gm-outcome]');
                if (outBtn) this.openOutcome(outBtn.getAttribute('data-gm-outcome'), outBtn.getAttribute('data-dur') || 30);
            });

            this.toggleModeFields();
            this.recalcEndTime();
        },

        openDrawer: function (opts = {}) {
            if (!this.drawer) return;
            document.getElementById('gmIdempotencyKey').value = genUuid();
            document.getElementById('gmIgnoreConflicts').checked = false;
            document.getElementById('gmOverrideWrap')?.classList.add('d-none');

            if (opts.leadId) {
                const sel = document.getElementById('gmLeadSelect');
                if (sel) {
                    sel.value = String(opts.leadId);
                    if (window.jQuery && jQuery.fn.select2) {
                        jQuery(sel).trigger('change');
                    } else {
                        this.syncLeadFields(opts);
                    }
                }
            }
            if (opts.date && document.getElementById('gmDate')) {
                document.getElementById('gmDate').value = opts.date;
            }
            if (opts.startTime && document.getElementById('gmStartTime')) {
                document.getElementById('gmStartTime').value = opts.startTime;
                this.recalcEndTime();
            }
            this.drawer.show();
            this.checkAvailability();
        },

        syncLeadFields: function (fallbackOpts = {}) {
            const sel = document.getElementById('gmLeadSelect');
            const opt = sel && sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
            const code = opt?.dataset?.code || fallbackOpts.leadCode || '—';
            const comp = opt?.dataset?.company || fallbackOpts.companyName || '';
            const contact = opt?.dataset?.contact || fallbackOpts.contactPerson || '';
            const wa = opt?.dataset?.whatsapp || opt?.dataset?.mobile || fallbackOpts.phone || '';
            const email = opt?.dataset?.email || fallbackOpts.email || '';
            const src = opt?.dataset?.source || fallbackOpts.source || 'Manual';
            const orgId = opt?.dataset?.assigned || '';

            document.getElementById('gmLeadCodeBadge').textContent = code;
            document.getElementById('gmClientName').value = contact || comp;
            document.getElementById('gmCompanyName').value = comp;
            document.getElementById('gmClientWhatsapp').value = wa;
            document.getElementById('gmClientEmail').value = email;
            document.getElementById('gmLeadSource').value = src;
            if (orgId && document.getElementById('gmOrganizer')) {
                const orgEl = document.getElementById('gmOrganizer');
                if (Array.from(orgEl.options).some(o => o.value === String(orgId))) {
                    orgEl.value = String(orgId);
                    const repOpt = orgEl.options[orgEl.selectedIndex];
                    document.getElementById('gmLeadAssignedRep').value = repOpt ? repOpt.text.split(' (')[0] : '';
                }
            }
            this.refreshDefaultTitle();
        },

        refreshDefaultTitle: function () {
            const comp = document.getElementById('gmCompanyName')?.value?.trim() || '';
            const mType = document.getElementById('gmType')?.value || 'Meeting';
            const titleEl = document.getElementById('gmTitle');
            if (titleEl && comp && (!titleEl.value || titleEl.dataset.auto === '1')) {
                titleEl.value = mType + ' - ' + comp;
                titleEl.dataset.auto = '1';
            }
        },

        toggleModeFields: function () {
            const mode = document.getElementById('gmMode')?.value || 'Google Meet';
            document.getElementById('gmLocationRow')?.classList.toggle('d-none', mode !== 'Offline');
            document.getElementById('gmGoogleAccRow')?.classList.toggle('d-none', mode !== 'Google Meet');
        },

        toggleCustomDuration: function () {
            const val = document.getElementById('gmDuration')?.value;
            document.getElementById('gmCustomDurWrap')?.classList.toggle('d-none', val !== 'custom');
        },

        getDurationMinutes: function () {
            const val = document.getElementById('gmDuration')?.value;
            if (val === 'custom') return parseInt(document.getElementById('gmCustomDur')?.value || '30', 10) || 30;
            return parseInt(val || '30', 10) || 30;
        },

        recalcEndTime: function () {
            const st = document.getElementById('gmStartTime')?.value;
            const endEl = document.getElementById('gmEndTime');
            if (st && endEl) endEl.value = addMinutesToTime(st, this.getDurationMinutes());
        },

        checkAvailability: async function () {
            const orgId = document.getElementById('gmOrganizer')?.value;
            const date = document.getElementById('gmDate')?.value;
            const time = document.getElementById('gmStartTime')?.value;
            const dur = this.getDurationMinutes();
            const tz = document.getElementById('gmTimezone')?.value || 'Asia/Kolkata';
            const stEl = document.getElementById('gmAvailStatus');
            const slotsEl = document.getElementById('gmSuggestedSlots');
            const ovWrap = document.getElementById('gmOverrideWrap');
            if (!orgId || !date || !time || !stEl) return;

            stEl.innerHTML = '<span class="text-secondary">Checking organizer &amp; calendar availability...</span>';
            slotsEl.classList.add('d-none');
            slotsEl.innerHTML = '';

            const qs = new URLSearchParams({ organizer_id: orgId, date, time, duration: dur, timezone: tz });
            const res = await Glopixcel.apiFetch('/api/meetings/availability?' + qs.toString());
            if (!res.ok || !res.data?.success) {
                stEl.innerHTML = '<span class="text-danger">Unable to check availability.</span>';
                return;
            }
            const d = res.data.data || {};
            if (d.available) {
                stEl.innerHTML = '<span class="text-success fw-medium">&#10003; Available</span> <span class="text-muted">(' + Glopixcel.escapeHtml(d.calendar_source || 'CRM') + ')</span>';
                ovWrap?.classList.add('d-none');
            } else {
                const reason = (d.reasons && d.reasons.length) ? d.reasons.join(' ') : 'Slot busy';
                stEl.innerHTML = '<span class="text-danger fw-medium">&#9888; Not Available:</span> ' + Glopixcel.escapeHtml(reason);
                ovWrap?.classList.remove('d-none');
                if (d.suggested_slots && d.suggested_slots.length) {
                    slotsEl.classList.remove('d-none');
                    slotsEl.classList.add('d-flex');
                    slotsEl.innerHTML = '<span class="text-muted me-1">Suggested:</span>' +
                        d.suggested_slots.map(s =>
                            '<button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 gm-slot-pick" data-time="' + s.start + '" style="height:22px;font-size:11px;">' + Glopixcel.escapeHtml(s.label) + '</button>'
                        ).join('');
                    slotsEl.querySelectorAll('.gm-slot-pick').forEach(btn => {
                        btn.addEventListener('click', () => {
                            document.getElementById('gmStartTime').value = btn.dataset.time;
                            this.recalcEndTime();
                            this.checkAvailability();
                        });
                    });
                }
            }
        },

        submitSchedule: async function (actionType) {
            const payload = {
                idempotency_key: document.getElementById('gmIdempotencyKey')?.value,
                lead_id: document.getElementById('gmLeadSelect')?.value,
                client_whatsapp: document.getElementById('gmClientWhatsapp')?.value,
                client_email: document.getElementById('gmClientEmail')?.value,
                meeting_title: document.getElementById('gmTitle')?.value,
                meeting_type: document.getElementById('gmType')?.value,
                meeting_mode: document.getElementById('gmMode')?.value,
                google_account_id: document.getElementById('gmGoogleAccountId')?.value || null,
                meeting_location: document.getElementById('gmLocation')?.value,
                meeting_date: document.getElementById('gmDate')?.value,
                start_time: document.getElementById('gmStartTime')?.value,
                end_time: document.getElementById('gmEndTime')?.value,
                duration_minutes: this.getDurationMinutes(),
                timezone: document.getElementById('gmTimezone')?.value,
                organizer_id: document.getElementById('gmOrganizer')?.value,
                additional_participants: document.getElementById('gmParticipants')?.value,
                meeting_agenda: document.getElementById('gmAgenda')?.value,
                internal_notes: document.getElementById('gmInternalNotes')?.value,
                ignore_conflicts: document.getElementById('gmIgnoreConflicts')?.checked ? 1 : 0,
                is_draft: actionType === 'draft' ? 1 : 0,
                send_google_invite: actionType === 'schedule_send' && document.getElementById('gmSendGCal')?.checked ? 1 : 0,
                send_whatsapp_confirmation: actionType === 'schedule_send' && document.getElementById('gmSendWhatsApp')?.checked ? 1 : 0,
                send_email_confirmation: actionType === 'schedule_send' && document.getElementById('gmSendEmail')?.checked ? 1 : 0,
                enable_reminders: document.getElementById('gmEnableReminders')?.checked ? 1 : 0,
                notify_assigned_employee: document.getElementById('gmNotifyEmp')?.checked ? 1 : 0
            };

            const btn = document.getElementById('btnGmScheduleSend');
            Glopixcel.setLoading(btn, true, 'Scheduling...');
            const res = await Glopixcel.apiFetch('/api/meetings', { method: 'POST', body: JSON.stringify(payload) });
            Glopixcel.setLoading(btn, false);

            if (!res.ok || !res.data?.success) {
                Glopixcel.toast(res.data?.message || 'Unable to schedule meeting.', 'error');
                if (res.data?.data?.google_auth_error || res.data?.errors?.google_auth_error) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Google Meet Not Connected',
                        text: res.data?.message || 'Connect Google OAuth or Workspace Service Account to generate real Google Meet links.',
                        showCancelButton: true,
                        confirmButtonText: 'Open Google Meet Settings',
                        confirmButtonColor: '#9224CC'
                    }).then(r => { if (r.isConfirmed) window.location.href = '/integrations/google-meet'; });
                }
                return;
            }

            const mt = res.data.data || {};
            Glopixcel.toast(actionType === 'draft' ? 'Meeting draft saved.' : ('Meeting ' + (mt.meeting_number || '') + ' scheduled.'), 'success');
            this.drawer?.hide();
            if (typeof this.onSavedCallback === 'function') {
                this.onSavedCallback(mt);
            } else {
                setTimeout(() => window.location.reload(), 650);
            }
        },

        openReschedule: function (id, date, time, dur) {
            document.getElementById('gmResId').value = id;
            document.getElementById('gmResDate').value = date || new Date().toISOString().slice(0, 10);
            document.getElementById('gmResTime').value = (time || '10:30').slice(0, 5);
            document.getElementById('gmResDuration').value = dur || 30;
            this.resModal?.show();
        },

        submitReschedule: async function () {
            const id = document.getElementById('gmResId').value;
            const btn = document.getElementById('btnGmResSubmit');
            Glopixcel.setLoading(btn, true, 'Saving...');
            const res = await Glopixcel.apiFetch('/api/meetings/' + id + '/reschedule', {
                method: 'POST',
                body: JSON.stringify({
                    meeting_date: document.getElementById('gmResDate').value,
                    start_time: document.getElementById('gmResTime').value,
                    duration_minutes: document.getElementById('gmResDuration').value,
                    timezone: document.getElementById('gmResTz').value,
                    reason: document.getElementById('gmResReason').value,
                    send_notifications: document.getElementById('gmResNotifyWa').checked ? 1 : 0
                })
            });
            Glopixcel.setLoading(btn, false);
            if (!res.ok || !res.data?.success) {
                Glopixcel.toast(res.data?.message || 'Reschedule failed.', 'error');
                return;
            }
            Glopixcel.toast('Meeting rescheduled.', 'success');
            this.resModal?.hide();
            setTimeout(() => window.location.reload(), 600);
        },

        openCancel: function (id) {
            document.getElementById('gmCancelId').value = id;
            document.getElementById('gmCancelReason').value = '';
            this.cancelModal?.show();
        },

        submitCancel: async function () {
            const id = document.getElementById('gmCancelId').value;
            const btn = document.getElementById('btnGmCancelSubmit');
            Glopixcel.setLoading(btn, true, 'Cancelling...');
            const res = await Glopixcel.apiFetch('/api/meetings/' + id + '/cancel', {
                method: 'POST',
                body: JSON.stringify({
                    reason: document.getElementById('gmCancelReason').value,
                    send_notifications: document.getElementById('gmCancelNotify').checked ? 1 : 0
                })
            });
            Glopixcel.setLoading(btn, false);
            if (!res.ok || !res.data?.success) {
                Glopixcel.toast(res.data?.message || 'Cancel failed.', 'error');
                return;
            }
            Glopixcel.toast('Meeting cancelled.', 'success');
            this.cancelModal?.hide();
            setTimeout(() => window.location.reload(), 600);
        },

        openOutcome: function (id, dur) {
            document.getElementById('gmOutId').value = id;
            document.getElementById('gmOutActualMin').value = dur || 30;
            this.outcomeModal?.show();
        },

        submitOutcome: async function () {
            const id = document.getElementById('gmOutId').value;
            const btn = document.getElementById('btnGmOutSubmit');
            Glopixcel.setLoading(btn, true, 'Saving...');
            const res = await Glopixcel.apiFetch('/api/meetings/' + id + '/complete', {
                method: 'POST',
                body: JSON.stringify({
                    meeting_status: document.getElementById('gmOutStatus').value,
                    meeting_outcome: document.getElementById('gmOutOutcome').value,
                    actual_duration_minutes: document.getElementById('gmOutActualMin').value,
                    next_action_date: document.getElementById('gmOutNextDate').value,
                    outcome_summary: document.getElementById('gmOutSummary').value
                })
            });
            Glopixcel.setLoading(btn, false);
            if (!res.ok || !res.data?.success) {
                Glopixcel.toast(res.data?.message || 'Failed to save outcome.', 'error');
                return;
            }
            Glopixcel.toast('Outcome & follow-up saved.', 'success');
            this.outcomeModal?.hide();
            setTimeout(() => window.location.reload(), 600);
        },

        sendWhatsApp: async function (id) {
            const res = await Glopixcel.apiFetch('/api/meetings/' + id + '/send-whatsapp', { method: 'POST', body: JSON.stringify({}) });
            Glopixcel.toast(res.data?.message || (res.ok ? 'WhatsApp notification sent.' : 'WhatsApp failed.'), res.ok && res.data?.success ? 'success' : 'error');
        },

        sendEmail: async function (id) {
            const res = await Glopixcel.apiFetch('/api/meetings/' + id + '/send-email', { method: 'POST', body: JSON.stringify({}) });
            Glopixcel.toast(res.data?.message || (res.ok ? 'Email invitation sent.' : 'Email failed.'), res.ok && res.data?.success ? 'success' : 'error');
        }
    };

    window.GlopixcelGMeet = GlopixcelGMeet;
})(window);
