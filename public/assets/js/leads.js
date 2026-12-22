/* Glopixcel CRM Leads DataTable & Actions JS */
(function (window, $) {
    'use strict';

    window.GlopixcelLeads = {
        initIndex: function (options) {
            const tableEl = $('#glxLeadsTable');
            if (!tableEl.length) return;

            const canEdit = !!options.canEdit;
            const canDelete = !!options.canDelete;
            const defaultPageLen = Number(options.pageLength || 25);

            const filterIds = [
                '#fltSearch', '#fltState', '#fltDistrict', '#fltLeadType',
                '#fltMeetingType', '#fltVolume', '#fltProduct', '#fltAssignedUser',
                '#fltDateFrom', '#fltDateTo'
            ];

            // Dependent State -> District filter
            $('#fltState').on('change', function () {
                Glopixcel.loadDistricts(this.value, '#fltDistrict');
            });

            const dt = tableEl.DataTable({
                serverSide: true,
                processing: true,
                searching: false,
                autoWidth: false,
                pageLength: defaultPageLen,
                lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                order: [[1, 'desc']],
                ajax: {
                    url: '/api/leads',
                    type: 'GET',
                    data: function (d) {
                        d.search_text = $('#fltSearch').val();
                        d.state_id = $('#fltState').val();
                        d.district_id = $('#fltDistrict').val();
                        d.lead_type_id = $('#fltLeadType').val();
                        d.meeting_type = $('#fltMeetingType').val();
                        d.volume_id = $('#fltVolume').val();
                        d.product_id = $('#fltProduct').val();
                        d.assigned_user_id = $('#fltAssignedUser').val();
                        d.date_from = $('#fltDateFrom').val();
                        d.date_to = $('#fltDateTo').val();
                    },
                    dataSrc: function (json) {
                        $('#glxLeadsTotalBadge').text((json.recordsTotal || 0) + ' total');
                        return json.data || [];
                    }
                },
                language: {
                    emptyTable: 'No leads match your current filters.',
                    processing: 'Loading leads...'
                },
                columns: [
                    {
                        data: 'id',
                        orderable: false,
                        className: 'text-center',
                        render: function (val) {
                            return '<input type="checkbox" class="form-check-input glx-row-chk" value="' + val + '">';
                        }
                    },
                    {
                        data: 'lead_code',
                        className: 'text-nowrap fw-semibold',
                        render: function (val, type, row) {
                            return '<a href="/leads/view/' + row.id + '" style="color:var(--glx-primary);">' + Glopixcel.escapeHtml(val) + '</a>';
                        }
                    },
                    {
                        data: 'company_name',
                        className: 'fw-medium',
                        render: function (val, type, row) {
                            return '<a href="/leads/view/' + row.id + '" class="glx-cell-truncate" title="' + Glopixcel.escapeHtml(val) + '" style="color:var(--glx-text);">' + Glopixcel.escapeHtml(val) + '</a>';
                        }
                    },
                    {
                        data: 'phone_number',
                        className: 'text-nowrap',
                        render: val => Glopixcel.escapeHtml(val || '-')
                    },
                    {
                        data: 'contact_person',
                        render: val => '<span class="glx-cell-truncate" title="' + Glopixcel.escapeHtml(val || '-') + '">' + Glopixcel.escapeHtml(val || '-') + '</span>'
                    },
                    {
                        data: 'state_name',
                        className: 'text-nowrap',
                        render: val => Glopixcel.escapeHtml(val || '-')
                    },
                    {
                        data: 'district_name',
                        visible: false,
                        className: 'text-nowrap',
                        render: val => Glopixcel.escapeHtml(val || '-')
                    },
                    {
                        data: 'email',
                        visible: false,
                        className: 'text-nowrap',
                        render: val => Glopixcel.escapeHtml(val || '-')
                    },
                    {
                        data: 'lead_type_name',
                        className: 'text-nowrap',
                        render: function (val, type, row) {
                            const c = row.lead_type_color || '#9224CC';
                            return '<span class="glx-badge" style="background:' + c + '18;color:' + c + ';border:1px solid ' + c + '44;">' + Glopixcel.escapeHtml(val || '-') + '</span>';
                        }
                    },
                    {
                        data: 'meeting_type',
                        className: 'text-nowrap',
                        render: function (val) {
                            const cls = val === 'Online' ? 'glx-badge-info' : 'glx-badge-neutral';
                            return '<span class="glx-badge ' + cls + '">' + Glopixcel.escapeHtml(val || '-') + '</span>';
                        }
                    },
                    {
                        data: 'follow_up_count',
                        orderable: false,
                        className: 'text-center',
                        render: val => '<span class="glx-badge glx-badge-neutral">' + Number(val || 0) + '</span>'
                    },
                    {
                        data: 'latest_note',
                        visible: false,
                        orderable: false,
                        render: function (val) {
                            if (!val) return '<span class="glx-helper-text">-</span>';
                            const short = val.length > 42 ? val.substring(0, 42) + '…' : val;
                            return '<span title="' + Glopixcel.escapeHtml(val) + '">' + Glopixcel.escapeHtml(short) + '</span>';
                        }
                    },
                    {
                        data: 'volume_name',
                        visible: false,
                        className: 'text-nowrap',
                        render: val => '<span class="glx-badge glx-badge-neutral">' + Glopixcel.escapeHtml(val || '-') + '</span>'
                    },
                    {
                        data: 'product_name',
                        visible: false,
                        className: 'text-nowrap',
                        render: val => Glopixcel.escapeHtml(val || '-')
                    },
                    {
                        data: 'next_meeting_at',
                        orderable: false,
                        className: 'text-nowrap',
                        render: function (val, type, row) {
                            if (!val) return '<span class="glx-helper-text">—</span>';
                            const dt = String(val).slice(0, 16).replace('T', ' ');
                            let out = '<a href="/meetings/' + row.next_meeting_id + '" class="fw-medium text-decoration-none d-block" style="font-size:11.5px;">' + Glopixcel.escapeHtml(dt) + '</a>';
                            if (row.next_meeting_link) {
                                out += '<a href="' + Glopixcel.escapeHtml(row.next_meeting_link) + '" target="_blank" class="glx-badge glx-badge-primary text-decoration-none" style="font-size:10.5px;">Join Meet</a>';
                            } else {
                                out += '<span class="glx-badge glx-badge-info" style="font-size:10.5px;">' + Glopixcel.escapeHtml(row.next_meeting_status || 'Scheduled') + '</span>';
                            }
                            return out;
                        }
                    },
                    {
                        data: 'id',
                        orderable: false,
                        className: 'text-end text-nowrap',
                        render: function (id, type, row) {
                            let html = '<div class="d-inline-flex align-items-center gap-1">' +
                                Glopixcel.quickContactHtml(row.phone_number, row.email) +
                                '<a href="/leads/view/' + id + '" class="btn btn-outline-secondary btn-xs" title="View"><i data-lucide="eye"></i></a>';
                            if (canEdit) {
                                html += '<a href="/leads/edit/' + id + '" class="btn btn-outline-secondary btn-xs" title="Edit"><i data-lucide="pencil"></i></a>';
                            }
                            if (row.converted_deal_id) {
                                html += '<a href="/deals/view/' + row.converted_deal_id + '" class="btn btn-soft-primary btn-xs" title="View Deal"><i data-lucide="briefcase"></i></a>';
                            } else {
                                html += '<button type="button" class="btn btn-soft-primary btn-xs glx-act-convert" data-id="' + id + '" title="Convert to Deal"><i data-lucide="arrow-right-circle"></i></button>';
                            }
                            html += '<div class="dropdown d-inline-block">' +
                                '<button type="button" class="btn btn-outline-secondary btn-xs" data-bs-toggle="dropdown" title="More Actions"><i data-lucide="more-vertical"></i></button>' +
                                '<ul class="dropdown-menu dropdown-menu-end">';
                            if (row.converted_deal_id) {
                                html += '<li><a href="/deals/view/' + row.converted_deal_id + '" class="dropdown-item"><i data-lucide="briefcase"></i> View Deal</a></li>';
                            } else {
                                html += '<li><button type="button" class="dropdown-item glx-act-convert" data-id="' + id + '"><i data-lucide="arrow-right-circle"></i> Convert to Deal</button></li>';
                            }
                            html += '<li><button type="button" class="dropdown-item glx-act-followup" data-id="' + id + '" data-company="' + Glopixcel.escapeHtml(row.company_name) + '"><i data-lucide="clock-4"></i> Add Follow-up</button></li>' +
                                '<li><button type="button" class="dropdown-item glx-act-meeting" data-id="' + id + '" data-code="' + Glopixcel.escapeHtml(row.lead_code || '') + '" data-company="' + Glopixcel.escapeHtml(row.company_name || '') + '" data-contact="' + Glopixcel.escapeHtml(row.contact_person || '') + '" data-phone="' + Glopixcel.escapeHtml(row.whatsapp_number || row.phone_number || '') + '" data-email="' + Glopixcel.escapeHtml(row.email || '') + '" data-source="' + Glopixcel.escapeHtml(row.external_provider || 'Manual') + '"><i data-lucide="video"></i> Schedule Google Meet</button></li>';
                            if (row.next_meeting_id) {
                                if (row.next_meeting_link) {
                                    html += '<li><a href="' + Glopixcel.escapeHtml(row.next_meeting_link) + '" target="_blank" class="dropdown-item"><i data-lucide="external-link"></i> Join Google Meet</a></li>' +
                                        '<li><button type="button" class="dropdown-item" data-gm-copy="' + Glopixcel.escapeHtml(row.next_meeting_link) + '"><i data-lucide="copy"></i> Copy Meet Link</button></li>';
                                }
                                html += '<li><button type="button" class="dropdown-item" data-gm-whatsapp="' + row.next_meeting_id + '"><i data-lucide="message-circle"></i> Send Meet on WhatsApp</button></li>' +
                                    '<li><button type="button" class="dropdown-item" data-gm-reschedule="' + row.next_meeting_id + '"><i data-lucide="calendar-clock"></i> Reschedule Meeting</button></li>' +
                                    '<li><button type="button" class="dropdown-item text-danger" data-gm-cancel="' + row.next_meeting_id + '"><i data-lucide="x-circle"></i> Cancel Meeting</button></li>';
                            }
                            html += '<li><a href="/leads/view/' + id + '#tabMeetings" class="dropdown-item"><i data-lucide="history"></i> View Meeting History</a></li>';
                            if (canDelete) {
                                html += '<li><hr class="dropdown-divider my-1"></li>' +
                                    '<li><button type="button" class="dropdown-item text-danger glx-act-delete" data-id="' + id + '" data-code="' + Glopixcel.escapeHtml(row.lead_code) + '"><i data-lucide="trash-2"></i> Delete Lead</button></li>';
                            }
                            html += '</ul></div></div>';
                            return html;
                        }
                    }
                ],
                drawCallback: function () {
                    Glopixcel.refreshIcons();
                    $('#glxSelectAllLeads').prop('checked', false);
                    updateBulkBar();
                }
            });

            // Debounced filter reload
            let searchTimer = null;
            $('#fltSearch').on('input', function () {
                clearTimeout(searchTimer);
                searchTimer = setTimeout(() => dt.ajax.reload(), 260);
            });

            filterIds.slice(1).forEach(sel => {
                $(sel).on('change', () => dt.ajax.reload());
            });

            $('#btnClearFilters').on('click', function () {
                $('#fltSearch').val('');
                $('#fltState').val('').trigger('change');
                $('#fltLeadType, #fltMeetingType, #fltVolume, #fltProduct, #fltAssignedUser').val('').trigger('change');
                $('#fltDateFrom, #fltDateTo').val('');
                dt.ajax.reload();
            });

            // Column Visibility settings
            $('.glx-col-toggle').on('change', function () {
                const colIdx = Number(this.dataset.col);
                dt.column(colIdx).visible(this.checked);
            });

            // Export with active filters
            $('.glx-export-btn').on('click', function (e) {
                e.preventDefault();
                const params = new URLSearchParams({
                    format: this.dataset.format || 'xlsx',
                    search_text: $('#fltSearch').val() || '',
                    state_id: $('#fltState').val() || '',
                    district_id: $('#fltDistrict').val() || '',
                    lead_type_id: $('#fltLeadType').val() || '',
                    meeting_type: $('#fltMeetingType').val() || '',
                    volume_id: $('#fltVolume').val() || '',
                    product_id: $('#fltProduct').val() || '',
                    assigned_user_id: $('#fltAssignedUser').val() || '',
                    date_from: $('#fltDateFrom').val() || '',
                    date_to: $('#fltDateTo').val() || ''
                });
                window.location.href = '/leads/export?' + params.toString();
            });

            // Selection & Bulk actions
            function getSelectedIds() {
                return $('.glx-row-chk:checked').map(function () { return this.value; }).get();
            }

            function updateBulkBar() {
                const count = getSelectedIds().length;
                $('#glxBulkCount').text(count);
                $('#glxBulkBar').toggleClass('d-none', count === 0);
            }

            $('#glxSelectAllLeads').on('change', function () {
                $('.glx-row-chk').prop('checked', this.checked);
                updateBulkBar();
            });

            tableEl.on('change', '.glx-row-chk', updateBulkBar);

            $('#btnBulkDelete').on('click', async function () {
                const ids = getSelectedIds();
                if (!ids.length) return;
                const conf = await Swal.fire({
                    title: 'Delete ' + ids.length + ' lead(s)?',
                    text: 'Selected leads will be soft-deleted.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#DC2626',
                    confirmButtonText: 'Yes, Delete',
                    heightAuto: false
                });
                if (!conf.isConfirmed) return;

                const res = await Glopixcel.apiFetch('/api/leads/bulk', {
                    method: 'POST',
                    body: JSON.stringify({ action: 'delete', ids })
                });
                if (res.ok && res.data.success) {
                    Glopixcel.toast(res.data.message, 'success');
                    dt.ajax.reload(null, false);
                } else {
                    Glopixcel.toast(res.data.message || 'Bulk delete failed.', 'error');
                }
            });

            $('#btnBulkAssign').on('click', async function () {
                const ids = getSelectedIds();
                const assignedUserId = $('#bulkAssignUser').val();
                if (!ids.length || !assignedUserId) {
                    Glopixcel.toast('Select leads and an assignee first.', 'warning');
                    return;
                }
                const res = await Glopixcel.apiFetch('/api/leads/bulk', {
                    method: 'POST',
                    body: JSON.stringify({ action: 'assign', ids, assigned_user_id: assignedUserId })
                });
                if (res.ok && res.data.success) {
                    Glopixcel.toast(res.data.message, 'success');
                    dt.ajax.reload(null, false);
                } else {
                    Glopixcel.toast(res.data.message || 'Bulk assign failed.', 'error');
                }
            });

            // Row Delete
            tableEl.on('click', '.glx-act-delete', async function () {
                const id = this.dataset.id;
                const code = this.dataset.code;
                const conf = await Swal.fire({
                    title: 'Delete ' + code + '?',
                    text: 'This lead will be soft-deleted and archived from active lists.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#DC2626',
                    confirmButtonText: 'Delete Lead',
                    heightAuto: false
                });
                if (!conf.isConfirmed) return;

                const res = await Glopixcel.apiFetch('/api/leads/' + id, { method: 'DELETE' });
                if (res.ok && res.data.success) {
                    Glopixcel.toast(res.data.message, 'success');
                    dt.ajax.reload(null, false);
                } else {
                    Glopixcel.toast(res.data.message || 'Delete failed.', 'error');
                }
            });

            // Row Quick Follow-up Drawer
            const fuDrawerEl = document.getElementById('quickFollowUpDrawer');
            const fuDrawer = fuDrawerEl ? new bootstrap.Offcanvas(fuDrawerEl) : null;
            tableEl.on('click', '.glx-act-followup', function () {
                if (!fuDrawer) return;
                const form = document.getElementById('quickFollowUpForm');
                form.reset();
                Glopixcel.clearFormErrors(form);
                form.querySelector('[name="lead_id"]').value = this.dataset.id;
                document.getElementById('qfuCompanyLabel').textContent = this.dataset.company;
                fuDrawer.show();
            });

            const qfuForm = document.getElementById('quickFollowUpForm');
            if (qfuForm) {
                qfuForm.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    Glopixcel.clearFormErrors(qfuForm);
                    const payload = Object.fromEntries(new FormData(qfuForm).entries());
                    const res = await Glopixcel.apiFetch('/api/follow-ups', {
                        method: 'POST',
                        body: JSON.stringify(payload)
                    });
                    if (res.ok && res.data.success) {
                        fuDrawer.hide();
                        Glopixcel.toast(res.data.message, 'success');
                        dt.ajax.reload(null, false);
                    } else {
                        Glopixcel.showFormErrors(qfuForm, res.data.errors);
                        Glopixcel.toast(res.data.message || 'Unable to save follow-up.', 'error');
                    }
                });
            }

            // Row Schedule Google Meet Drawer (or fallback legacy modal)
            tableEl.on('click', '.glx-act-meeting', function () {
                if (window.GlopixcelGMeet && document.getElementById('glxMeetDrawer')) {
                    window.GlopixcelGMeet.openDrawer({
                        leadId: this.dataset.id,
                        leadCode: this.dataset.code || '',
                        companyName: this.dataset.company || '',
                        contactPerson: this.dataset.contact || '',
                        phone: this.dataset.phone || '',
                        email: this.dataset.email || '',
                        source: this.dataset.source || 'Manual'
                    });
                    return;
                }
            });

            $('#qmtMeetingType').on('change', function () {
                const online = this.value === 'Online';
                $('#qmtLinkGroup').toggleClass('d-none', !online);
                $('#qmtLocationGroup').toggleClass('d-none', online);
            });

            const qmtForm = document.getElementById('quickMeetingForm');
            if (qmtForm) {
                qmtForm.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    Glopixcel.clearFormErrors(qmtForm);
                    const payload = Object.fromEntries(new FormData(qmtForm).entries());
                    const res = await Glopixcel.apiFetch('/api/meetings', {
                        method: 'POST',
                        body: JSON.stringify(payload)
                    });
                    if (res.ok && res.data.success) {
                        mtModal.hide();
                        Glopixcel.toast(res.data.message, 'success');
                    } else {
                        Glopixcel.showFormErrors(qmtForm, res.data.errors);
                        Glopixcel.toast(res.data.message || 'Unable to schedule meeting.', 'error');
                    }
                });
            }

            // Convert to Deal
            tableEl.on('click', '.glx-act-convert', function () {
                const tr = $(this).closest('tr');
                const rowData = dt.row(tr).data();
                if (!rowData || !window.GlopixcelConvertLead) return;
                window.GlopixcelConvertLead(rowData, function () {
                    dt.ajax.reload(null, false);
                });
            });
        }
    };
})(window, window.jQuery);
