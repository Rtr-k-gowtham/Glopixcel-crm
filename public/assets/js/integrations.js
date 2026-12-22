(function (window) {
    'use strict';

    window.GlopixcelIntegrations = {
        init: function (options) {
            const crmFields = options.crmFields || {};
            let accountsCache = [];
            let activeAccount = null;
            let activeSourceId = null;
            let activeExternalHeaders = [];

            const cfgModalEl = document.getElementById('intConfigModal');
            const cfgModal = cfgModalEl ? bootstrap.Modal.getOrCreateInstance(cfgModalEl) : null;

            // Category filter
            document.querySelectorAll('.glx-cat-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    document.querySelectorAll('.glx-cat-btn').forEach(b => {
                        b.classList.remove('btn-soft-primary', 'active');
                        b.classList.add('btn-outline-secondary');
                    });
                    this.classList.add('btn-soft-primary', 'active');
                    this.classList.remove('btn-outline-secondary');
                    const cat = this.dataset.cat;
                    document.querySelectorAll('.glx-int-card-col').forEach(function (col) {
                        col.style.display = (cat === 'All' || col.dataset.category === cat) ? '' : 'none';
                    });
                });
            });

            // OAuth Connect Buttons
            document.querySelectorAll('.glx-btn-connect').forEach(function (btn) {
                btn.addEventListener('click', async function () {
                    const provider = this.dataset.provider;
                    if (provider === 'google_meet') {
                        window.location.href = '/integrations/google-meet';
                        return;
                    }
                    if (provider === 'whatsapp_cloud') {
                        window.location.href = '/integrations/google-meet#waSection';
                        return;
                    }
                    const endpoint = provider === 'meta_lead_ads'
                        ? '/api/integrations/meta/connect'
                        : '/api/integrations/google/connect';
                    const res = await Glopixcel.apiFetch(endpoint, { method: 'POST' });
                    if (res.ok && res.data?.success && res.data.data?.auth_url) {
                        window.location.href = res.data.data.auth_url;
                    } else {
                        Glopixcel.toast(res.data?.message || 'Unable to start OAuth flow. Check .env credentials.', 'error');
                    }
                });
            });

            document.querySelectorAll('.glx-btn-open-accounts').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const tabBtn = document.querySelector('[data-bs-target="#tabIntAccounts"]');
                    if (tabBtn) bootstrap.Tab.getOrCreateInstance(tabBtn).show();
                });
            });

            document.getElementById('btnIntRefresh')?.addEventListener('click', function () {
                loadAccounts();
                loadLogs();
            });

            async function loadAccounts() {
                const res = await Glopixcel.apiFetch('/api/integrations/accounts');
                if (!res.ok || !res.data?.success) return;
                accountsCache = res.data.data || [];
                document.getElementById('intAccBadge').textContent = accountsCache.length;
                renderAccounts();
            }

            function renderAccounts() {
                const tbody = document.getElementById('intAccountsTbody');
                if (!accountsCache.length) {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center glx-helper-text py-4">No external accounts connected yet. Use the Marketplace tab to connect Meta or Google Sheets.</td></tr>';
                    return;
                }
                tbody.innerHTML = accountsCache.map(function (a) {
                    const statusBadge = a.connection_status === 'connected'
                        ? '<span class="glx-badge glx-badge-success">Connected</span>'
                        : '<span class="glx-badge glx-badge-error">' + Glopixcel.escapeHtml(a.connection_status) + '</span>';
                    const srcCount = (a.sources || []).length;
                    return '<tr>' +
                        '<td class="fw-medium"><span class="d-inline-flex align-items-center gap-2"><img src="/assets/images/integrations/' + Glopixcel.escapeHtml(a.provider) + '.svg" alt="" style="width:20px;height:20px;object-fit:contain;">' + Glopixcel.escapeHtml(a.integration_name) + '</span></td>' +
                        '<td>' + Glopixcel.escapeHtml(a.account_name) + '</td>' +
                        '<td>' + statusBadge + '</td>' +
                        '<td>' + (Number(a.sync_enabled) === 1 ? ('Every ' + (a.sync_frequency || 15) + 'm') : 'Paused') + '</td>' +
                        '<td><span class="glx-badge glx-badge-neutral">' + srcCount + ' source(s)</span></td>' +
                        '<td>' + Glopixcel.escapeHtml(a.last_synced_at || '-') + '</td>' +
                        '<td class="text-end"><div class="d-inline-flex gap-1">' +
                        '<button type="button" class="btn btn-primary btn-xs glx-acc-cfg" data-id="' + a.id + '">Configure</button>' +
                        '<button type="button" class="btn btn-outline-secondary btn-xs glx-acc-rename" data-id="' + a.id + '">Rename</button>' +
                        '<button type="button" class="btn btn-outline-danger btn-xs glx-acc-disc" data-id="' + a.id + '">Disconnect</button>' +
                        '</div></td>' +
                        '</tr>';
                }).join('');

                tbody.querySelectorAll('.glx-acc-cfg').forEach(btn => btn.addEventListener('click', () => openConfigure(Number(btn.dataset.id))));
                tbody.querySelectorAll('.glx-acc-rename').forEach(btn => btn.addEventListener('click', () => renameAccount(Number(btn.dataset.id))));
                tbody.querySelectorAll('.glx-acc-disc').forEach(btn => btn.addEventListener('click', () => disconnectAccount(Number(btn.dataset.id))));
            }

            async function renameAccount(id) {
                const acc = accountsCache.find(x => Number(x.id) === id);
                const { value: newName } = await Swal.fire({
                    title: 'Rename Connection',
                    input: 'text',
                    inputValue: acc ? acc.account_name : '',
                    showCancelButton: true,
                    heightAuto: false
                });
                if (!newName) return;
                const res = await Glopixcel.apiFetch('/api/integrations/accounts/' + id + '/rename', {
                    method: 'POST',
                    body: JSON.stringify({ account_name: newName })
                });
                if (res.ok && res.data?.success) {
                    Glopixcel.toast('Connection renamed.', 'success');
                    loadAccounts();
                }
            }

            async function disconnectAccount(id) {
                const conf = await Swal.fire({
                    title: 'Disconnect account?',
                    text: 'Stored OAuth tokens will be removed. Previously imported CRM leads remain intact.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#DC2626',
                    confirmButtonText: 'Disconnect',
                    heightAuto: false
                });
                if (!conf.isConfirmed) return;
                const res = await Glopixcel.apiFetch('/api/integrations/accounts/' + id + '/disconnect', { method: 'POST' });
                if (res.ok && res.data?.success) {
                    Glopixcel.toast(res.data.message, 'success');
                    loadAccounts();
                }
            }

            async function openConfigure(accountId) {
                activeAccount = accountsCache.find(x => Number(x.id) === accountId);
                if (!activeAccount || !cfgModal) return;

                document.getElementById('intConfigTitle').textContent = 'Configure ' + activeAccount.integration_name;
                document.getElementById('intConfigSubtitle').textContent = activeAccount.account_name;
                document.getElementById('cfgSyncFreq').value = String(activeAccount.sync_frequency || 15);
                document.getElementById('cfgSyncEnabled').checked = Number(activeAccount.sync_enabled) === 1;
                document.getElementById('cfgMappingSection').classList.add('d-none');

                const isMeta = activeAccount.provider === 'meta_lead_ads';
                document.getElementById('cfgMetaPicker').classList.toggle('d-none', !isMeta);
                document.getElementById('cfgGooglePicker').classList.toggle('d-none', isMeta);

                renderSources();
                cfgModal.show();

                if (isMeta) {
                    const pRes = await Glopixcel.apiFetch('/api/integrations/meta/pages?account_id=' + accountId);
                    const sel = document.getElementById('cfgMetaPage');
                    if (pRes.ok && pRes.data?.success) {
                        sel.innerHTML = (pRes.data.data || []).map(p => '<option value="' + Glopixcel.escapeHtml(p.id) + '">' + Glopixcel.escapeHtml(p.name) + '</option>').join('');
                        if (sel.value) loadMetaForms(accountId, sel.value);
                    } else {
                        sel.innerHTML = '<option value="">Unable to load pages</option>';
                    }
                } else {
                    const gRes = await Glopixcel.apiFetch('/api/integrations/google/spreadsheets?account_id=' + accountId);
                    const sel = document.getElementById('cfgGoogleSheet');
                    if (gRes.ok && gRes.data?.success) {
                        sel.innerHTML = (gRes.data.data || []).map(f => '<option value="' + Glopixcel.escapeHtml(f.id) + '">' + Glopixcel.escapeHtml(f.name) + '</option>').join('');
                        if (sel.value) loadGoogleTabs(accountId, sel.value);
                    } else {
                        sel.innerHTML = '<option value="">Unable to load spreadsheets</option>';
                    }
                }
            }

            async function loadMetaForms(accountId, pageId) {
                const res = await Glopixcel.apiFetch('/api/integrations/meta/forms?account_id=' + accountId + '&page_id=' + encodeURIComponent(pageId));
                const sel = document.getElementById('cfgMetaForm');
                if (res.ok && res.data?.success) {
                    sel.innerHTML = (res.data.data || []).map(f => '<option value="' + Glopixcel.escapeHtml(f.id) + '">' + Glopixcel.escapeHtml(f.name) + '</option>').join('');
                }
            }

            async function loadGoogleTabs(accountId, sheetId) {
                const res = await Glopixcel.apiFetch('/api/integrations/google/worksheets?account_id=' + accountId + '&spreadsheet_id=' + encodeURIComponent(sheetId));
                const sel = document.getElementById('cfgGoogleTab');
                if (res.ok && res.data?.success) {
                    const tabs = res.data.data.worksheets || [];
                    activeExternalHeaders = res.data.data.headers || [];
                    sel.innerHTML = tabs.map(t => '<option value="' + Glopixcel.escapeHtml(t) + '">' + Glopixcel.escapeHtml(t) + '</option>').join('');
                }
            }

            document.getElementById('cfgMetaPage')?.addEventListener('change', function () {
                if (activeAccount && this.value) loadMetaForms(activeAccount.id, this.value);
            });
            document.getElementById('cfgGoogleSheet')?.addEventListener('change', function () {
                if (activeAccount && this.value) loadGoogleTabs(activeAccount.id, this.value);
            });

            document.getElementById('btnSaveSyncSettings')?.addEventListener('click', async function () {
                if (!activeAccount) return;
                const res = await Glopixcel.apiFetch('/api/integrations/accounts/' + activeAccount.id + '/settings', {
                    method: 'POST',
                    body: JSON.stringify({
                        sync_frequency: Number(document.getElementById('cfgSyncFreq').value),
                        sync_enabled: document.getElementById('cfgSyncEnabled').checked ? 1 : 0
                    })
                });
                if (res.ok && res.data?.success) Glopixcel.toast('Sync schedule updated.', 'success');
            });

            document.getElementById('btnAddMetaSource')?.addEventListener('click', async function () {
                if (!activeAccount) return;
                const pageSel = document.getElementById('cfgMetaPage');
                const formSel = document.getElementById('cfgMetaForm');
                const res = await Glopixcel.apiFetch('/api/integrations/meta/configure', {
                    method: 'POST',
                    body: JSON.stringify({
                        account_id: activeAccount.id,
                        page_id: pageSel.value,
                        page_name: pageSel.options[pageSel.selectedIndex]?.text || '',
                        form_id: formSel.value,
                        form_name: formSel.options[formSel.selectedIndex]?.text || ''
                    })
                });
                if (res.ok && res.data?.success) {
                    Glopixcel.toast(res.data.message, 'success');
                    await loadAccounts();
                    activeAccount = accountsCache.find(x => Number(x.id) === Number(activeAccount.id));
                    renderSources();
                } else {
                    Glopixcel.toast(res.data?.message || 'Unable to add Meta form.', 'error');
                }
            });

            document.getElementById('btnAddGoogleSource')?.addEventListener('click', async function () {
                if (!activeAccount) return;
                const sheetSel = document.getElementById('cfgGoogleSheet');
                const tabSel = document.getElementById('cfgGoogleTab');
                const res = await Glopixcel.apiFetch('/api/integrations/google/configure', {
                    method: 'POST',
                    body: JSON.stringify({
                        account_id: activeAccount.id,
                        spreadsheet_id: sheetSel.value,
                        spreadsheet_name: sheetSel.options[sheetSel.selectedIndex]?.text || '',
                        worksheet_name: tabSel.value
                    })
                });
                if (res.ok && res.data?.success) {
                    Glopixcel.toast(res.data.message, 'success');
                    await loadAccounts();
                    activeAccount = accountsCache.find(x => Number(x.id) === Number(activeAccount.id));
                    renderSources();
                } else {
                    Glopixcel.toast(res.data?.message || 'Unable to add Google Sheet.', 'error');
                }
            });

            function renderSources() {
                const list = document.getElementById('cfgSourcesList');
                const sources = activeAccount?.sources || [];
                if (!sources.length) {
                    list.innerHTML = '<div class="glx-helper-text">No sources added yet. Select a Page/Form or Spreadsheet above.</div>';
                    return;
                }
                list.innerHTML = sources.map(function (s) {
                    return '<div class="p-2 border rounded d-flex justify-content-between align-items-center flex-wrap gap-2">' +
                        '<div><strong style="font-size:12.5px;">' + Glopixcel.escapeHtml(s.source_name) + '</strong> ' +
                        '<span class="glx-badge ' + (s.status === 'active' ? 'glx-badge-success' : 'glx-badge-warning') + '">' + Glopixcel.escapeHtml(s.status) + '</span></div>' +
                        '<div class="d-flex gap-1">' +
                        '<button type="button" class="btn btn-outline-secondary btn-xs glx-src-map" data-id="' + s.id + '" data-name="' + Glopixcel.escapeHtml(s.source_name) + '">Map Fields</button>' +
                        '<button type="button" class="btn btn-primary btn-xs glx-src-sync" data-id="' + s.id + '">Sync Now</button>' +
                        '</div></div>';
                }).join('');

                list.querySelectorAll('.glx-src-map').forEach(btn => btn.addEventListener('click', () => openMapping(Number(btn.dataset.id), btn.dataset.name)));
                list.querySelectorAll('.glx-src-sync').forEach(btn => btn.addEventListener('click', () => syncSource(Number(btn.dataset.id))));
            }

            async function syncSource(sourceId) {
                if (!activeAccount) return;
                const endpoint = activeAccount.provider === 'meta_lead_ads'
                    ? '/api/integrations/meta/sync'
                    : '/api/integrations/google/sync';
                const res = await Glopixcel.apiFetch(endpoint, {
                    method: 'POST',
                    body: JSON.stringify({ account_id: activeAccount.id, source_id: sourceId })
                });
                if (res.ok && res.data?.success) {
                    Glopixcel.toast(res.data.message, 'success');
                    loadAccounts();
                    loadLogs();
                } else {
                    Glopixcel.toast(res.data?.message || 'Sync failed.', 'error');
                }
            }

            async function openMapping(sourceId, sourceName) {
                activeSourceId = sourceId;
                document.getElementById('cfgMappingTitle').textContent = 'Field Mapping — ' + sourceName;
                document.getElementById('cfgMappingSection').classList.remove('d-none');

                const res = await Glopixcel.apiFetch('/api/integrations/field-mappings?source_id=' + sourceId);
                const saved = (res.ok && res.data?.success) ? (res.data.data.mappings || []) : [];
                const defaultExt = activeExternalHeaders.length
                    ? activeExternalHeaders
                    : ['full_name', 'phone_number', 'email', 'company_name', 'city', 'state', 'campaign_name'];

                const rows = saved.length ? saved : defaultExt.map(ext => ({ external_field: ext, crm_field: '', default_value: '', is_required: 0 }));
                const crmOpts = '<option value="">-- Ignore --</option>' + Object.keys(crmFields).map(k => '<option value="' + k + '">' + Glopixcel.escapeHtml(crmFields[k].label) + '</option>').join('');

                const tbody = document.getElementById('cfgMappingTbody');
                tbody.innerHTML = rows.map(function (r) {
                    return '<tr class="glx-map-row">' +
                        '<td><input type="text" class="form-control form-control-sm glx-map-ext" value="' + Glopixcel.escapeHtml(r.external_field) + '"></td>' +
                        '<td><select class="form-select form-select-sm glx-map-crm" data-val="' + Glopixcel.escapeHtml(r.crm_field) + '">' + crmOpts + '</select></td>' +
                        '<td><input type="text" class="form-control form-control-sm glx-map-def" value="' + Glopixcel.escapeHtml(r.default_value || '') + '"></td>' +
                        '<td><input type="checkbox" class="form-check-input glx-map-req" ' + (Number(r.is_required) === 1 ? 'checked' : '') + '></td>' +
                        '</tr>';
                }).join('');

                tbody.querySelectorAll('.glx-map-crm').forEach(sel => {
                    if (sel.dataset.val) sel.value = sel.dataset.val;
                });
            }

            document.getElementById('btnSaveMappings')?.addEventListener('click', async function () {
                if (!activeSourceId) return;
                const mappings = Array.from(document.querySelectorAll('#cfgMappingTbody .glx-map-row')).map(tr => ({
                    external_field: tr.querySelector('.glx-map-ext').value,
                    crm_field: tr.querySelector('.glx-map-crm').value,
                    default_value: tr.querySelector('.glx-map-def').value,
                    is_required: tr.querySelector('.glx-map-req').checked ? 1 : 0
                }));
                const res = await Glopixcel.apiFetch('/api/integrations/field-mappings', {
                    method: 'POST',
                    body: JSON.stringify({ source_id: activeSourceId, mappings })
                });
                if (res.ok && res.data?.success) Glopixcel.toast(res.data.message, 'success');
                else Glopixcel.toast(res.data?.message || 'Unable to save mappings.', 'error');
            });

            // Sync Logs
            async function loadLogs() {
                const params = new URLSearchParams({
                    provider: document.getElementById('logFilterProvider')?.value || '',
                    status: document.getElementById('logFilterStatus')?.value || '',
                    date_from: document.getElementById('logFilterFrom')?.value || '',
                    date_to: document.getElementById('logFilterTo')?.value || ''
                });
                document.getElementById('btnExportLogs').href = '/api/integrations/sync-logs/export?' + params.toString();
                const res = await Glopixcel.apiFetch('/api/integrations/sync-logs?' + params.toString());
                if (!res.ok || !res.data?.success) return;
                const logs = res.data.data || [];
                const tbody = document.getElementById('intLogsTbody');
                if (!logs.length) {
                    tbody.innerHTML = '<tr><td colspan="9" class="text-center glx-helper-text py-4">No sync logs recorded yet.</td></tr>';
                    return;
                }
                tbody.innerHTML = logs.map(function (l) {
                    const cls = l.status === 'success' ? 'glx-badge-success' : (l.status === 'failed' ? 'glx-badge-error' : 'glx-badge-warning');
                    return '<tr>' +
                        '<td>' + Glopixcel.escapeHtml(l.provider) + '</td>' +
                        '<td>' + Glopixcel.escapeHtml(l.account_name || '-') + '</td>' +
                        '<td>' + Glopixcel.escapeHtml(l.event_type) + '</td>' +
                        '<td><code>' + Glopixcel.escapeHtml(l.external_record_id || '-') + '</code></td>' +
                        '<td>' + (l.crm_record_id ? ('<a href="/leads/view/' + l.crm_record_id + '">Lead #' + l.crm_record_id + '</a>') : '-') + '</td>' +
                        '<td><span class="glx-badge ' + cls + '">' + Glopixcel.escapeHtml(l.status) + '</span>' + (l.error_message ? ('<div class="glx-helper-text text-danger">' + Glopixcel.escapeHtml(l.error_message) + '</div>') : '') + '</td>' +
                        '<td>' + (l.execution_time_ms || 0) + 'ms</td>' +
                        '<td>' + Glopixcel.escapeHtml(l.created_at || '') + '</td>' +
                        '<td class="text-end">' + (l.status === 'failed' ? ('<button type="button" class="btn btn-outline-primary btn-xs glx-log-retry" data-id="' + l.id + '">Retry</button>') : '-') + '</td>' +
                        '</tr>';
                }).join('');

                tbody.querySelectorAll('.glx-log-retry').forEach(btn => btn.addEventListener('click', async function () {
                    const r = await Glopixcel.apiFetch('/api/integrations/sync-logs/' + this.dataset.id + '/retry', { method: 'POST' });
                    if (r.ok && r.data?.success) {
                        Glopixcel.toast(r.data.message, 'success');
                        loadLogs();
                    } else {
                        Glopixcel.toast(r.data?.message || 'Retry failed.', 'error');
                    }
                }));
            }

            document.getElementById('btnLoadLogs')?.addEventListener('click', loadLogs);
            document.getElementById('btnTabIntLogs')?.addEventListener('shown.bs.tab', loadLogs);

            loadAccounts();
        }
    };
})(window);
