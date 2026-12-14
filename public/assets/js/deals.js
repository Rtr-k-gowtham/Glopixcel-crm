(function (window) {
    'use strict';

    function formatInr(amount) {
        const num = Math.round(Number(amount || 0));
        const neg = num < 0;
        const absStr = String(Math.abs(num));
        let formatted = absStr;
        if (absStr.length > 3) {
            const last3 = absStr.slice(-3);
            const rest = absStr.slice(0, -3).replace(/\B(?=(\d{2})+(?!\d))/g, ',');
            formatted = rest + ',' + last3;
        }
        return (neg ? '-' : '') + '₹' + formatted;
    }

    window.GlopixcelDeals = {
        formatInr: formatInr,

        bindCloseModals: function (onClosed) {
            const wonEl = document.getElementById('closeWonModal');
            const lostEl = document.getElementById('closeLostModal');
            const wonModal = wonEl ? bootstrap.Modal.getOrCreateInstance(wonEl) : null;
            const lostModal = lostEl ? bootstrap.Modal.getOrCreateInstance(lostEl) : null;

            window.GlopixcelDeals.openCloseWon = function (deal) {
                if (!wonModal) return;
                const form = document.getElementById('closeWonForm');
                form.reset();
                document.getElementById('wonDealId').value = deal.id;
                document.getElementById('wonFinalValue').value = Number(deal.deal_value || 0);
                document.getElementById('wonCloseDate').value = new Date().toISOString().slice(0, 10);
                document.getElementById('closeWonLabel').textContent = (deal.deal_code || '') + ' — ' + (deal.title || '');
                wonModal.show();
            };

            window.GlopixcelDeals.openCloseLost = function (deal) {
                if (!lostModal) return;
                const form = document.getElementById('closeLostForm');
                form.reset();
                document.getElementById('lostDealId').value = deal.id;
                document.getElementById('closeLostLabel').textContent = (deal.deal_code || '') + ' — ' + (deal.title || '');
                lostModal.show();
            };

            const wonForm = document.getElementById('closeWonForm');
            if (wonForm) {
                wonForm.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    const payload = Object.fromEntries(new FormData(wonForm).entries());
                    payload.outcome = 'won';
                    const res = await Glopixcel.apiFetch('/api/deals/' + payload.deal_id + '/close', {
                        method: 'POST',
                        body: JSON.stringify(payload)
                    });
                    if (res.ok && res.data?.success) {
                        wonModal.hide();
                        Glopixcel.toast(res.data.message, 'success');
                        if (typeof onClosed === 'function') onClosed(res.data.data);
                    } else {
                        Glopixcel.toast(res.data?.message || 'Unable to close deal.', 'error');
                    }
                });
            }

            const lostForm = document.getElementById('closeLostForm');
            if (lostForm) {
                lostForm.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    const payload = Object.fromEntries(new FormData(lostForm).entries());
                    payload.outcome = 'lost';
                    const res = await Glopixcel.apiFetch('/api/deals/' + payload.deal_id + '/close', {
                        method: 'POST',
                        body: JSON.stringify(payload)
                    });
                    if (res.ok && res.data?.success) {
                        lostModal.hide();
                        Glopixcel.toast(res.data.message, 'success');
                        if (typeof onClosed === 'function') onClosed(res.data.data);
                    } else {
                        Glopixcel.toast(res.data?.message || 'Unable to close deal.', 'error');
                    }
                });
            }
        },

        initIndex: function (options) {
            const canEdit = !!options.canEdit;
            let currentData = null;
            let draggedDealId = null;

            this.bindCloseModals(function () {
                loadDeals();
            });

            // View Switcher
            const btnKanban = document.getElementById('btnViewKanban');
            const btnList = document.getElementById('btnViewList');
            const kanbanSec = document.getElementById('dealsKanbanSection');
            const listSec = document.getElementById('dealsListSection');

            btnKanban.addEventListener('click', function () {
                btnKanban.classList.add('active', 'btn-soft-primary');
                btnList.classList.remove('active', 'btn-soft-primary');
                kanbanSec.classList.remove('d-none');
                listSec.classList.add('d-none');
            });

            btnList.addEventListener('click', function () {
                btnList.classList.add('active', 'btn-soft-primary');
                btnKanban.classList.remove('active', 'btn-soft-primary');
                listSec.classList.remove('d-none');
                kanbanSec.classList.add('d-none');
            });

            // Dependent State -> District in New Deal modal
            const newState = document.getElementById('newDealState');
            if (newState) {
                newState.addEventListener('change', function () {
                    Glopixcel.loadDistricts(this.value, '#newDealDistrict');
                });
            }

            // New Deal Form
            const newForm = document.getElementById('newDealForm');
            if (newForm) {
                newForm.addEventListener('submit', async function (e) {
                    e.preventDefault();
                    Glopixcel.clearFormErrors(newForm);
                    const payload = Object.fromEntries(new FormData(newForm).entries());
                    const res = await Glopixcel.apiFetch('/api/deals', {
                        method: 'POST',
                        body: JSON.stringify(payload)
                    });
                    if (res.ok && res.data?.success) {
                        bootstrap.Modal.getInstance(document.getElementById('newDealModal')).hide();
                        newForm.reset();
                        Glopixcel.toast(res.data.message, 'success');
                        loadDeals();
                    } else {
                        Glopixcel.showFormErrors(newForm, res.data?.errors);
                        Glopixcel.toast(res.data?.message || 'Unable to create deal.', 'error');
                    }
                });
            }

            // Filters
            let timer = null;
            document.getElementById('dlSearch').addEventListener('input', function () {
                clearTimeout(timer);
                timer = setTimeout(loadDeals, 250);
            });
            ['#dlOwner', '#dlProduct', '#dlDistrict', '#dlVolume', '#dlDateFrom'].forEach(function (sel) {
                const el = document.querySelector(sel);
                if (el) el.addEventListener('change', loadDeals);
            });
            document.getElementById('btnDlClear').addEventListener('click', function () {
                document.getElementById('dlSearch').value = '';
                document.getElementById('dlOwner').value = '';
                document.getElementById('dlProduct').value = '';
                document.getElementById('dlDistrict').value = '';
                document.getElementById('dlVolume').value = '';
                document.getElementById('dlDateFrom').value = '';
                loadDeals();
            });

            async function loadDeals() {
                const params = new URLSearchParams({
                    search: document.getElementById('dlSearch').value || '',
                    owner_id: document.getElementById('dlOwner').value || '',
                    product_id: document.getElementById('dlProduct').value || '',
                    district_id: document.getElementById('dlDistrict').value || '',
                    volume_id: document.getElementById('dlVolume').value || '',
                    date_from: document.getElementById('dlDateFrom').value || ''
                });
                const res = await Glopixcel.apiFetch('/api/deals?' + params.toString());
                if (!res.ok || !res.data?.success) return;
                currentData = res.data.data;
                renderKpis(currentData.kpis);
                renderKanban(currentData.stages);
                renderList(currentData.deals);
                Glopixcel.refreshIcons();
            }

            function renderKpis(kpis) {
                document.getElementById('kpiOpenPipeline').textContent = formatInr(kpis.open_pipeline);
                document.getElementById('kpiWeightedForecast').textContent = formatInr(kpis.weighted_forecast);
                document.getElementById('kpiClosedWon').textContent = formatInr(kpis.closed_won_revenue);
                document.getElementById('kpiWinRate').textContent = kpis.win_rate + '%';
                document.getElementById('kpiTotalDeals').textContent = kpis.total_count + ' total deals';
                document.getElementById('kpiWonCount').textContent = kpis.won_count + ' won deals';
                document.getElementById('kpiLostCount').textContent = kpis.lost_count + ' lost deals';
            }

            function renderKanban(stages) {
                const board = document.getElementById('dealsKanbanBoard');
                board.innerHTML = stages.map(function (col) {
                    const st = col.stage;
                    const cardsHtml = col.deals.length
                        ? col.deals.map(function (d) {
                            const locked = Number(d.is_locked) === 1;
                            const fuTitle = d.followup_status === 'overdue'
                                ? 'Follow-up Overdue (' + d.next_follow_up_date + ')'
                                : (d.followup_status === 'scheduled' ? 'Follow-up Scheduled (' + d.next_follow_up_date + ')' : 'No Follow-up Scheduled');
                            return '<div class="glx-deal-card ' + (locked ? 'is-locked' : '') + '" draggable="' + (!locked && canEdit ? 'true' : 'false') + '" data-deal-id="' + d.id + '">' +
                                '<div class="d-flex justify-content-between align-items-start gap-2 mb-1">' +
                                '<a href="/deals/view/' + d.id + '" class="fw-semibold text-truncate" style="font-size:12.5px;color:var(--glx-text);max-width:170px;" title="' + Glopixcel.escapeHtml(d.title) + '">' + Glopixcel.escapeHtml(d.title) + '</a>' +
                                '<span class="glx-badge glx-badge-primary">' + formatInr(d.deal_value) + '</span>' +
                                '</div>' +
                                '<div class="glx-helper-text text-truncate mb-1">' + Glopixcel.escapeHtml(d.company_name) + ' &middot; ' + Glopixcel.escapeHtml(d.deal_code) + '</div>' +
                                '<div class="d-flex flex-wrap gap-1 mb-2">' +
                                (d.product_name ? '<span class="glx-badge glx-badge-neutral">' + Glopixcel.escapeHtml(d.product_name) + '</span>' : '') +
                                (d.district_name ? '<span class="glx-badge glx-badge-neutral">' + Glopixcel.escapeHtml(d.district_name) + '</span>' : '') +
                                (locked ? '<span class="glx-badge ' + (d.status === 'won' ? 'glx-badge-success' : 'glx-badge-error') + '">' + d.status.toUpperCase() + '</span>' : '') +
                                '</div>' +
                                '<div class="d-flex justify-content-between align-items-center pt-1 border-top" style="font-size:11px;color:var(--glx-text-secondary);">' +
                                '<span class="d-inline-flex align-items-center gap-1" title="' + Glopixcel.escapeHtml(fuTitle) + '"><span class="glx-fu-dot ' + d.followup_status + '"></span>' + Glopixcel.escapeHtml(d.owner_name || d.owner_username || 'Unassigned') + '</span>' +
                                '<span class="d-inline-flex align-items-center gap-1">' + Glopixcel.quickContactHtml(d.phone_number, d.email) + '<span>' + (d.expected_close_date || '-') + '</span></span>' +
                                '</div>' +
                                '</div>';
                        }).join('')
                        : '<div class="text-center glx-helper-text py-3">No deals</div>';

                    return '<div class="glx-kanban-col" data-stage-id="' + st.id + '" data-is-won="' + st.is_won + '" data-is-lost="' + st.is_lost + '">' +
                        '<div class="glx-kanban-col-head" style="border-top:3px solid ' + Glopixcel.escapeHtml(st.color || '#9224CC') + ';">' +
                        '<div class="d-flex justify-content-between align-items-center mb-1">' +
                        '<span class="fw-semibold" style="font-size:12.5px;">' + Glopixcel.escapeHtml(st.name) + '</span>' +
                        '<span class="glx-badge glx-badge-neutral">' + col.count + '</span>' +
                        '</div>' +
                        '<div class="d-flex justify-content-between glx-helper-text">' +
                        '<strong>' + formatInr(col.total_value) + '</strong>' +
                        '<span>Wgt: ' + formatInr(col.weighted_value) + '</span>' +
                        '</div>' +
                        '</div>' +
                        '<div class="glx-kanban-col-body">' + cardsHtml + '</div>' +
                        '</div>';
                }).join('');

                bindDragAndDrop();
            }

            function bindDragAndDrop() {
                document.querySelectorAll('.glx-deal-card[draggable="true"]').forEach(function (card) {
                    card.addEventListener('dragstart', function (e) {
                        draggedDealId = Number(this.dataset.dealId);
                        this.classList.add('dragging');
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', String(draggedDealId));
                    });
                    card.addEventListener('dragend', function () {
                        this.classList.remove('dragging');
                        document.querySelectorAll('.glx-kanban-col').forEach(c => c.classList.remove('drag-over'));
                    });
                });

                document.querySelectorAll('.glx-kanban-col').forEach(function (col) {
                    col.addEventListener('dragover', function (e) {
                        e.preventDefault();
                        this.classList.add('drag-over');
                    });
                    col.addEventListener('dragleave', function () {
                        this.classList.remove('drag-over');
                    });
                    col.addEventListener('drop', async function (e) {
                        e.preventDefault();
                        this.classList.remove('drag-over');
                        const dealId = draggedDealId || Number(e.dataTransfer.getData('text/plain'));
                        if (!dealId || !currentData) return;

                        const deal = currentData.deals.find(x => Number(x.id) === dealId);
                        if (!deal || Number(deal.is_locked) === 1) return;

                        const targetStageId = Number(this.dataset.stageId);
                        if (Number(deal.stage_id) === targetStageId) return;

                        if (Number(this.dataset.isWon) === 1) {
                            window.GlopixcelDeals.openCloseWon(deal);
                            return;
                        }
                        if (Number(this.dataset.isLost) === 1) {
                            window.GlopixcelDeals.openCloseLost(deal);
                            return;
                        }

                        // Optimistic update
                        const targetStageObj = currentData.stages.find(s => Number(s.stage.id) === targetStageId)?.stage;
                        deal.stage_id = targetStageId;
                        if (targetStageObj) {
                            deal.probability = targetStageObj.probability;
                            deal.weighted_value = (Number(deal.deal_value) * Number(targetStageObj.probability)) / 100;
                        }

                        const res = await Glopixcel.apiFetch('/api/deals/' + dealId + '/stage', {
                            method: 'PATCH',
                            body: JSON.stringify({ stage_id: targetStageId })
                        });
                        if (res.ok && res.data?.success) {
                            Glopixcel.toast('Moved to ' + (targetStageObj?.name || 'new stage'), 'success');
                            loadDeals();
                        } else {
                            Glopixcel.toast(res.data?.message || 'Unable to move deal.', 'error');
                            loadDeals();
                        }
                    });
                });
            }

            function renderList(deals) {
                const tbody = document.getElementById('dealsListTbody');
                if (!deals.length) {
                    tbody.innerHTML = '<tr><td colspan="11" class="text-center glx-helper-text py-4">No deals match your filters.</td></tr>';
                    return;
                }
                tbody.innerHTML = deals.map(function (d) {
                    const statusBadge = d.status === 'won'
                        ? '<span class="glx-badge glx-badge-success">WON</span>'
                        : (d.status === 'lost' ? '<span class="glx-badge glx-badge-error">LOST</span>' : '<span class="glx-badge glx-badge-info">OPEN</span>');
                    return '<tr>' +
                        '<td><a href="/deals/view/' + d.id + '" class="fw-semibold">' + Glopixcel.escapeHtml(d.deal_code) + '</a></td>' +
                        '<td><a href="/deals/view/' + d.id + '" class="glx-cell-truncate" style="color:var(--glx-text);">' + Glopixcel.escapeHtml(d.title) + '</a></td>' +
                        '<td>' + Glopixcel.escapeHtml(d.company_name) + '</td>' +
                        '<td>' + Glopixcel.escapeHtml(d.product_name || '-') + '</td>' +
                        '<td><span class="glx-badge" style="background:' + (d.stage_color || '#9224CC') + '18;color:' + (d.stage_color || '#9224CC') + ';">' + Glopixcel.escapeHtml(d.stage_name) + ' (' + d.probability + '%)</span></td>' +
                        '<td class="fw-semibold">' + formatInr(d.deal_value) + '</td>' +
                        '<td>' + formatInr(d.weighted_value) + '</td>' +
                        '<td>' + Glopixcel.escapeHtml(d.expected_close_date || '-') + '</td>' +
                        '<td>' + Glopixcel.escapeHtml(d.owner_name || d.owner_username || '-') + '</td>' +
                        '<td>' + statusBadge + '</td>' +
                        '<td class="text-end"><div class="d-inline-flex align-items-center gap-1">' + Glopixcel.quickContactHtml(d.phone_number, d.email) + '<a href="/deals/view/' + d.id + '" class="btn btn-outline-secondary btn-xs">View</a></div></td>' +
                        '</tr>';
                }).join('');
            }

            loadDeals();
        }
    };
})(window);
