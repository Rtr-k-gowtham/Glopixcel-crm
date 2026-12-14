/* Glopixcel Smart Import 7-Step Wizard JS */
(function (window, $) {
    'use strict';

    const boot = window.SMART_IMPORT_BOOT || {};
    let sessionId = boot.resumeSession ? Number(boot.resumeSession.id) : 0;
    let currentStep = 1;
    let columnsData = [];
    let currentRecordTab = 'all';
    let currentRecordPage = 1;
    let currentRecords = [];
    let txSteps = [];

    function goToStep(step) {
        currentStep = step;
        document.querySelectorAll('.glx-step-panel').forEach((el, idx) => {
            el.classList.toggle('d-none', (idx + 1) !== step);
        });
        document.querySelectorAll('#smartStepper .glx-step-item').forEach(btn => {
            const s = Number(btn.dataset.step);
            btn.classList.toggle('active', s === step);
            btn.classList.toggle('done', s < step);
        });
        Glopixcel.refreshIcons();
    }

    document.querySelectorAll('#smartStepper .glx-step-item').forEach(btn => {
        btn.addEventListener('click', function () {
            const target = Number(this.dataset.step);
            if (target > 1 && !sessionId) {
                Glopixcel.toast('Upload a file first to start an import session.', 'warning');
                return;
            }
            goToStep(target);
        });
    });

    // Toggle History View
    document.getElementById('btnToggleHistoryView').addEventListener('click', function () {
        document.getElementById('smartImportWizardWrap').classList.add('d-none');
        document.getElementById('smartImportHistoryWrap').classList.remove('d-none');
        loadHistory();
    });
    document.getElementById('btnBackToWizard').addEventListener('click', function () {
        document.getElementById('smartImportHistoryWrap').classList.add('d-none');
        document.getElementById('smartImportWizardWrap').classList.remove('d-none');
    });

    // STEP 1: Upload
    const dropzone = document.getElementById('siDropzone');
    const fileInput = document.getElementById('siFileInput');
    const browseBtn = document.getElementById('siBrowseBtn');
    const uploadNextBtn = document.getElementById('siUploadNextBtn');
    const cancelUploadBtn = document.getElementById('siCancelUploadBtn');
    let selectedFile = null;
    let uploadXhr = null;

    function selectFile(file) {
        if (!file) return;
        selectedFile = file;
        const info = document.getElementById('siSelectedFileInfo');
        info.textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
        info.classList.remove('d-none');
        uploadNextBtn.disabled = false;
    }

    browseBtn.addEventListener('click', () => fileInput.click());
    dropzone.addEventListener('click', (e) => { if (e.target !== browseBtn) fileInput.click(); });
    fileInput.addEventListener('change', () => selectFile(fileInput.files[0]));
    dropzone.addEventListener('dragover', (e) => { e.preventDefault(); dropzone.classList.add('dragover'); });
    dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
    dropzone.addEventListener('drop', (e) => {
        e.preventDefault();
        dropzone.classList.remove('dragover');
        if (e.dataTransfer.files.length) selectFile(e.dataTransfer.files[0]);
    });

    cancelUploadBtn.addEventListener('click', function () {
        if (uploadXhr) uploadXhr.abort();
        document.getElementById('siUploadProgressWrap').classList.add('d-none');
        cancelUploadBtn.classList.add('d-none');
        uploadNextBtn.disabled = false;
    });

    uploadNextBtn.addEventListener('click', function () {
        if (!selectedFile) return;
        const fd = new FormData();
        fd.append('file', selectedFile);

        const csrf = Glopixcel.getCsrf();
        const progWrap = document.getElementById('siUploadProgressWrap');
        const progBar = document.getElementById('siUploadBar');
        const progPct = document.getElementById('siUploadPct');
        progWrap.classList.remove('d-none');
        cancelUploadBtn.classList.remove('d-none');
        uploadNextBtn.disabled = true;

        uploadXhr = new XMLHttpRequest();
        uploadXhr.open('POST', '/api/import/upload');
        uploadXhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        uploadXhr.setRequestHeader('X-CSRF-TOKEN', csrf.hash);

        uploadXhr.upload.onprogress = function (e) {
            if (e.lengthComputable) {
                const pct = Math.round((e.loaded / e.total) * 100);
                progBar.style.width = pct + '%';
                progPct.textContent = pct + '%';
            }
        };

        uploadXhr.onload = async function () {
            cancelUploadBtn.classList.add('d-none');
            progWrap.classList.add('d-none');
            uploadNextBtn.disabled = false;
            let json = {};
            try { json = JSON.parse(uploadXhr.responseText); } catch (e) {}
            if (json.csrf) Glopixcel.updateCsrf(json.csrf);

            if (uploadXhr.status >= 200 && uploadXhr.status < 300 && json.success) {
                sessionId = Number(json.data.id);
                Glopixcel.toast(json.message, 'success');
                await runAnalyze();
            } else {
                Glopixcel.toast(json.message || 'Upload failed.', 'error');
            }
        };

        uploadXhr.onerror = function () {
            cancelUploadBtn.classList.add('d-none');
            progWrap.classList.add('d-none');
            uploadNextBtn.disabled = false;
            Glopixcel.toast('Network error during upload.', 'error');
        };

        uploadXhr.send(fd);
    });

    // Resume Session Buttons
    document.querySelectorAll('.si-resume-btn').forEach(btn => {
        btn.addEventListener('click', () => resumeSession(Number(btn.dataset.id)));
    });

    async function resumeSession(id) {
        sessionId = id;
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/progress');
        if (!res.ok || !res.data?.success) return;
        const sess = res.data.data.session;
        if (sess.status === 'completed' || sess.status === 'completed_with_errors' || sess.status === 'rolled_back') {
            renderSummary(sess);
            goToStep(7);
        } else {
            await loadWorksheets();
            await loadColumns();
            goToStep(3);
        }
    }

    // STEP 2: Analyze
    async function runAnalyze() {
        const overrides = {
            header_row: document.getElementById('ovHeaderRow').value || null,
            data_start_row: document.getElementById('ovDataStartRow').value || null,
            data_end_row: document.getElementById('ovDataEndRow').value || null,
            delimiter: document.getElementById('ovDelimiter').value || null,
            encoding: document.getElementById('ovEncoding').value || null,
            include_hidden: document.getElementById('ovIncludeHidden').checked ? 1 : 0
        };
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/analyze', {
            method: 'POST',
            body: JSON.stringify(overrides)
        });
        if (!res.ok || !res.data?.success) {
            Glopixcel.toast(res.data?.message || 'Analysis failed.', 'error');
            return;
        }
        const { session, analysis, compatible_profiles } = res.data.data;
        renderAnalysis(session, analysis);
        renderProfileSuggestion(compatible_profiles || []);
        await loadColumns();
        goToStep(2);
    }

    async function loadWorksheets() {
        const prog = await Glopixcel.apiFetch('/api/import/' + sessionId + '/progress');
        const wsRes = await Glopixcel.apiFetch('/api/import/' + sessionId + '/worksheets');
        if (prog.ok && wsRes.ok) {
            const s = prog.data.data.session;
            renderAnalysis(s, {
                encoding: s.detected_encoding,
                delimiter: s.detected_delimiter,
                worksheets: wsRes.data.data.worksheets
            });
        }
    }

    function renderAnalysis(session, analysis) {
        const sheets = analysis.worksheets || [];
        document.getElementById('siFileMetaSummary').textContent =
            session.original_file_name + ' · ' + (session.file_size / 1024).toFixed(1) + ' KB · ' +
            session.file_type.toUpperCase() + ' · Encoding: ' + (analysis.encoding || 'UTF-8') +
            ' · Delimiter: ' + (analysis.delimiter || 'Auto') + ' · Session: ' + session.import_code;

        const tbody = document.getElementById('siWorksheetsTbody');
        tbody.innerHTML = sheets.map((ws, idx) => {
            const notes = [];
            if (ws.leading_title_rows?.length) notes.push('Title rows: ' + ws.leading_title_rows.join(','));
            if (ws.trailing_summary_rows?.length) notes.push('Summary rows: ' + ws.trailing_summary_rows.join(','));
            if (ws.duplicate_headers?.length) notes.push('Dup headers: ' + ws.duplicate_headers.join(', '));
            if (ws.merged_header_cells?.length) notes.push('Merged cells: ' + ws.merged_header_cells.length);
            if (ws.hidden_rows?.length) notes.push('Hidden rows: ' + ws.hidden_rows.length);
            const qualCls = ws.estimated_quality === 'High' ? 'success' : (ws.estimated_quality === 'Medium' ? 'warning' : 'neutral');

            return '<tr>' +
                '<td><input type="checkbox" class="form-check-input si-ws-chk" value="' + Glopixcel.escapeHtml(ws.name) + '" ' + (idx === 0 ? 'checked' : '') + '></td>' +
                '<td class="fw-semibold">' + Glopixcel.escapeHtml(ws.name) + '</td>' +
                '<td>' + Number(ws.estimated_rows) + '</td>' +
                '<td>' + Number(ws.column_count) + '</td>' +
                '<td>Row ' + Number(ws.header_row) + ' (' + Number(ws.confidence) + '% conf.)</td>' +
                '<td><span class="glx-badge glx-badge-' + qualCls + '">' + Glopixcel.escapeHtml(ws.estimated_quality) + '</span></td>' +
                '<td style="font-size:11.5px;">' + Glopixcel.escapeHtml(notes.join(' | ') || 'Clean table layout') + '</td>' +
            '</tr>';
        }).join('');

        // Sample table from first sheet
        const first = sheets[0];
        const wrap = document.getElementById('siAnalysisSampleWrap');
        if (first && first.headers?.length) {
            const ths = first.headers.map(h => '<th>' + Glopixcel.escapeHtml(h) + '</th>').join('');
            const trs = (first.sample_rows || []).slice(0, 5).map(r =>
                '<tr>' + first.headers.map((_, cIdx) => '<td>' + Glopixcel.escapeHtml(r[cIdx] ?? '') + '</td>').join('') + '</tr>'
            ).join('');
            wrap.innerHTML = '<table class="table table-sm mb-0"><thead><tr>' + ths + '</tr></thead><tbody>' + trs + '</tbody></table>';
        } else {
            wrap.innerHTML = '<div class="p-3 glx-helper-text">No sample rows detected.</div>';
        }
    }

    document.getElementById('siReanalyzeBtn').addEventListener('click', runAnalyze);
    document.getElementById('siStep2NextBtn').addEventListener('click', async function () {
        const selectedSheets = Array.from(document.querySelectorAll('.si-ws-chk:checked')).map(c => c.value);
        if (!selectedSheets.length) {
            Glopixcel.toast('Select at least one worksheet.', 'warning');
            return;
        }
        const overrides = {
            header_row: document.getElementById('ovHeaderRow').value || null,
            data_start_row: document.getElementById('ovDataStartRow').value || null,
            data_end_row: document.getElementById('ovDataEndRow').value || null,
            delimiter: document.getElementById('ovDelimiter').value || null,
            encoding: document.getElementById('ovEncoding').value || null,
            include_hidden: document.getElementById('ovIncludeHidden').checked ? 1 : 0
        };
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/worksheet-selection', {
            method: 'POST',
            body: JSON.stringify({ selected_sheets: selectedSheets, overrides })
        });
        if (res.ok && res.data?.success) {
            columnsData = res.data.data.columns || [];
            renderMappingTable();
            goToStep(3);
        } else {
            Glopixcel.toast(res.data?.message || 'Unable to stage worksheets.', 'error');
        }
    });

    // STEP 3: Map Columns
    function renderProfileSuggestion(profiles) {
        const banner = document.getElementById('siProfileSuggestBanner');
        const best = profiles.find(p => p.is_compatible);
        if (!best) {
            banner.classList.add('d-none');
            return;
        }
        banner.classList.remove('d-none');
        document.getElementById('siProfileSuggestText').innerHTML =
            'Compatible mapping profile detected: <strong>' + Glopixcel.escapeHtml(best.profile_name) +
            '</strong> (' + best.compatibility_score + '% match)';
        document.getElementById('btnApplySuggestedProfile').dataset.profileId = best.id;
    }

    document.getElementById('btnApplySuggestedProfile').addEventListener('click', async function () {
        const pid = this.dataset.profileId;
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/apply-profile/' + pid, { method: 'POST' });
        if (res.ok && res.data?.success) {
            columnsData = res.data.data.columns || [];
            renderMappingTable();
            Glopixcel.toast(res.data.message, 'success');
        }
    });

    async function loadColumns() {
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/columns');
        if (res.ok && res.data?.success) {
            columnsData = res.data.data || [];
            renderMappingTable();
        }
    }

    function updateMappingStats() {
        let auto = 0, review = 0, unmapped = 0;
        const mappedFields = new Set();
        document.querySelectorAll('#siMappingTbody tr').forEach(tr => {
            const sel = tr.querySelector('.si-dest-select');
            const val = sel ? sel.value : '';
            const st = tr.dataset.status;
            if (!val) unmapped++;
            else {
                mappedFields.add(val);
                if (st === 'review') review++;
                else auto++;
            }
        });

        const missing = (boot.fieldRegistry || [])
            .filter(f => f.required && !mappedFields.has(f.key))
            .map(f => f.label);

        document.getElementById('mpSrcCount').textContent = columnsData.length;
        document.getElementById('mpAutoCount').textContent = auto;
        document.getElementById('mpReviewCount').textContent = review;
        document.getElementById('mpUnmappedCount').textContent = unmapped;

        const missBadge = document.getElementById('mpMissingReqBadge');
        if (missing.length) {
            missBadge.classList.remove('d-none');
            document.getElementById('mpMissingReqList').textContent = missing.join(', ');
        } else {
            missBadge.classList.add('d-none');
        }
    }

    function renderMappingTable() {
        const tbody = document.getElementById('siMappingTbody');
        const fields = boot.fieldRegistry || [];

        tbody.innerHTML = columnsData.map(col => {
            const samples = JSON.parse(col.sample_values || '[]');
            const tx = JSON.parse(col.transformation_config || '[]');
            const ignored = Number(col.is_ignored) === 1;
            const score = Number(col.matching_score || 0);
            const st = ignored ? 'ignored' : (col.mapping_status || 'unmapped');

            const badgeCls = st === 'strong' || st === 'manual' ? 'success'
                : (st === 'suggested' ? 'primary' : (st === 'review' ? 'warning' : 'neutral'));

            const opts = '<option value="">-- Ignore / Unmapped --</option>' + fields.map(f =>
                '<option value="' + f.key + '" ' + (col.destination_field === f.key && !ignored ? 'selected' : '') + '>' +
                Glopixcel.escapeHtml(f.label) + (f.required ? ' *' : '') + '</option>'
            ).join('');

            return '<tr data-col-id="' + col.id + '" data-status="' + st + '">' +
                '<td><div class="fw-semibold">' + Glopixcel.escapeHtml(col.source_header) + '</div><div class="glx-helper-text">' + Glopixcel.escapeHtml(col.worksheet_name) + '</div></td>' +
                '<td style="max-width:190px;font-size:11.5px;" class="text-truncate" title="' + Glopixcel.escapeHtml(samples.join(', ')) + '">' + Glopixcel.escapeHtml(samples.slice(0, 3).join(' | ') || '(empty)') + '</td>' +
                '<td><span class="glx-badge glx-badge-neutral">' + Glopixcel.escapeHtml(col.detected_data_type) + '</span></td>' +
                '<td><select class="form-select si-dest-select">' + opts + '</select></td>' +
                '<td><strong>' + score + '%</strong></td>' +
                '<td style="max-width:220px;"><span class="glx-badge glx-badge-' + badgeCls + '">' + Glopixcel.escapeHtml(st.toUpperCase()) + '</span><div class="glx-helper-text text-wrap">' + Glopixcel.escapeHtml(col.mapping_reason || '') + '</div></td>' +
                '<td><button type="button" class="btn btn-outline-secondary btn-xs si-open-tx" data-col-id="' + col.id + '"><i data-lucide="wand-2"></i> ' + (tx.length ? tx.length + ' step(s)' : 'Add') + '</button></td>' +
                '<td class="text-end text-nowrap">' +
                    '<input type="text" class="form-control form-control-sm d-inline-block si-default-inp me-1" style="width:90px;height:26px;font-size:11px;" placeholder="Default" value="' + Glopixcel.escapeHtml(col.default_value || '') + '">' +
                    '<label class="form-check-label glx-helper-text me-1" title="Save as learned alias"><input type="checkbox" class="form-check-input si-learn-chk"> Learn</label>' +
                '</td>' +
            '</tr>';
        }).join('');

        $('.si-dest-select').select2({ theme: 'bootstrap-5', width: '100%' }).on('change', updateMappingStats);
        updateMappingStats();
        Glopixcel.refreshIcons();
    }

    document.getElementById('btnAutoMapAll').addEventListener('click', async function () {
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/auto-map', { method: 'POST' });
        if (res.ok && res.data?.success) {
            columnsData = res.data.data || [];
            renderMappingTable();
            Glopixcel.toast('Re-evaluated column mappings.', 'success');
        }
    });

    document.getElementById('btnResetMapping').addEventListener('click', function () {
        $('.si-dest-select').val('').trigger('change');
    });

    document.getElementById('siStep3NextBtn').addEventListener('click', async function () {
        const mappings = [];
        document.querySelectorAll('#siMappingTbody tr').forEach(tr => {
            const colId = Number(tr.dataset.colId);
            const dest = tr.querySelector('.si-dest-select').value;
            const defVal = tr.querySelector('.si-default-inp').value;
            const learn = tr.querySelector('.si-learn-chk').checked;
            mappings.push({
                id: colId,
                destination_field: dest || null,
                is_ignored: dest ? 0 : 1,
                default_value: defVal,
                save_alias: learn ? 1 : 0,
                alias_scope: boot.canAliases ? 'global' : 'personal'
            });
        });

        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/mapping', {
            method: 'POST',
            body: JSON.stringify({ mappings })
        });
        if (res.ok && res.data?.success) {
            columnsData = res.data.data || [];
            Glopixcel.toast('Mappings saved.', 'success');
            await runValidationAndLoadConflicts(4);
        } else {
            Glopixcel.toast(res.data?.message || 'Mapping validation failed.', 'error');
        }
    });

    // Transformation Drawer
    const txDrawer = new bootstrap.Offcanvas(document.getElementById('siTransformDrawer'));
    document.getElementById('siMappingTbody').addEventListener('click', async function (e) {
        const btn = e.target.closest('.si-open-tx');
        if (!btn) return;
        const colId = Number(btn.dataset.colId);
        const col = columnsData.find(c => Number(c.id) === colId);
        if (!col) return;
        document.getElementById('txColId').value = colId;
        document.getElementById('txColHeader').textContent = col.source_header;
        txSteps = JSON.parse(col.transformation_config || '[]');
        renderTxSteps();
        await previewTx();
        txDrawer.show();
    });

    document.getElementById('txOpSelect').addEventListener('change', function () {
        const op = this.value;
        const box = document.getElementById('txParamBox');
        if (op === 'find_replace') {
            box.innerHTML = '<div class="row g-1"><div class="col-6"><input id="txP1" class="form-control" placeholder="Find"></div><div class="col-6"><input id="txP2" class="form-control" placeholder="Replace"></div></div>';
        } else if (op === 'prefix' || op === 'suffix' || op === 'default_value') {
            box.innerHTML = '<input id="txP1" class="form-control" placeholder="Value">';
        } else if (op === 'split_delimiter') {
            box.innerHTML = '<div class="row g-1"><div class="col-6"><input id="txP1" class="form-control" value="," placeholder="Delimiter"></div><div class="col-6"><input id="txP2" type="number" class="form-control" value="0" placeholder="Index"></div></div>';
        } else if (op === 'merge_columns') {
            const opts = columnsData.map(c => '<option value="' + Glopixcel.escapeHtml(c.source_header) + '">' + Glopixcel.escapeHtml(c.source_header) + '</option>').join('');
            box.innerHTML = '<select id="txP1" class="form-select">' + opts + '</select>';
        } else if (op === 'conditional_map') {
            box.innerHTML = '<div class="row g-1"><div class="col-6"><input id="txP1" class="form-control" placeholder="When equals (e.g. HIGH)"></div><div class="col-6"><input id="txP2" class="form-control" placeholder="Then (e.g. Hot)"></div></div>';
        } else {
            box.innerHTML = '';
        }
    });

    document.getElementById('btnAddTxStep').addEventListener('click', function () {
        const op = document.getElementById('txOpSelect').value;
        const p1 = document.getElementById('txP1')?.value || '';
        const p2 = document.getElementById('txP2')?.value || '';
        let params = {};
        if (op === 'find_replace') params = { find: p1, replace: p2 };
        else if (op === 'prefix' || op === 'suffix' || op === 'default_value') params = { value: p1 };
        else if (op === 'split_delimiter') params = { delimiter: p1, index: Number(p2) };
        else if (op === 'merge_columns') params = { columns: [p1], separator: ' ' };
        else if (op === 'conditional_map') params = { map: [{ when: p1, then: p2 }] };
        txSteps.push({ op, params });
        renderTxSteps();
        previewTx();
    });

    function renderTxSteps() {
        const wrap = document.getElementById('txStepsList');
        if (!txSteps.length) {
            wrap.innerHTML = '<span class="glx-helper-text">No transformations configured yet.</span>';
            return;
        }
        wrap.innerHTML = txSteps.map((s, idx) =>
            '<span class="glx-badge glx-badge-primary me-1 mb-1">' + Glopixcel.escapeHtml(s.op) +
            ' <a href="#" class="text-danger ms-1 si-rm-tx" data-idx="' + idx + '">&times;</a></span>'
        ).join('');
    }

    document.getElementById('txStepsList').addEventListener('click', function (e) {
        const rm = e.target.closest('.si-rm-tx');
        if (!rm) return;
        e.preventDefault();
        txSteps.splice(Number(rm.dataset.idx), 1);
        renderTxSteps();
        previewTx();
    });

    async function previewTx() {
        const colId = Number(document.getElementById('txColId').value);
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/transform', {
            method: 'POST',
            body: JSON.stringify({ column_id: colId, transformations: txSteps, preview_only: true })
        });
        if (res.ok && res.data?.success) {
            document.getElementById('txPreviewTbody').innerHTML = (res.data.data.preview || []).map(p =>
                '<tr><td><code>' + Glopixcel.escapeHtml(p.original) + '</code></td><td><strong>' + Glopixcel.escapeHtml(p.transformed) + '</strong></td></tr>'
            ).join('');
        }
    }
    document.getElementById('btnPreviewTx').addEventListener('click', previewTx);
    document.getElementById('btnSaveTx').addEventListener('click', async function () {
        const colId = Number(document.getElementById('txColId').value);
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/transform', {
            method: 'POST',
            body: JSON.stringify({ column_id: colId, transformations: txSteps, preview_only: false })
        });
        if (res.ok && res.data?.success) {
            txDrawer.hide();
            await loadColumns();
            Glopixcel.toast('Transformation sequence applied.', 'success');
        }
    });

    // STEP 4 & 5: Validate & Master Resolution
    async function runValidationAndLoadConflicts(targetStep = null) {
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/validate', {
            method: 'POST',
            body: JSON.stringify({
                import_mode: document.getElementById('siImportMode').value,
                matching_key: document.getElementById('siMatchingKey').value,
                duplicate_strategy: document.getElementById('siDuplicateStrategy').value,
                date_format_hint: document.getElementById('siDateFormatHint').value || null
            })
        });
        if (!res.ok || !res.data?.success) {
            Glopixcel.toast(res.data?.message || 'Validation failed.', 'error');
            return;
        }
        const d = res.data.data;
        renderMasterConflicts(d.unknown_masters || []);
        renderValidationSummary(d.counts, d.error_groups || []);
        if (targetStep === 4) goToStep(4);
        else if (targetStep === 5) {
            await loadRecords();
            goToStep(5);
        }
    }

    function renderMasterConflicts(conflicts) {
        const tbody = document.getElementById('siMasterConflictsTbody');
        if (!conflicts.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center text-success py-3">All master and location values match CRM records cleanly.</td></tr>';
            return;
        }
        tbody.innerHTML = conflicts.map((c, idx) => {
            const cat = (boot.masterCatalog && boot.masterCatalog[c.master_type]) || (c.master_type === 'states' ? boot.states : []);
            const opts = cat.map(m => '<option value="' + Glopixcel.escapeHtml(m.name) + '" data-mid="' + m.id + '">' + Glopixcel.escapeHtml(m.name) + '</option>').join('');
            const canCreate = boot.canCreateMaster && ['products', 'lead_types', 'volumes'].includes(c.master_type);

            return '<tr data-idx="' + idx + '" data-mtype="' + c.master_type + '" data-field="' + c.field + '" data-src="' + Glopixcel.escapeHtml(c.value) + '">' +
                '<td><span class="glx-badge glx-badge-neutral">' + Glopixcel.escapeHtml(c.master_type) + '</span></td>' +
                '<td class="fw-semibold">' + Glopixcel.escapeHtml(c.value) + '</td>' +
                '<td><span class="glx-badge glx-badge-warning">' + c.count + ' row(s)</span></td>' +
                '<td><select class="form-select si-res-action" style="height:28px;font-size:12px;">' +
                    '<option value="map">Map to Existing</option>' +
                    (canCreate ? '<option value="create">Create New Master</option>' : '') +
                    '<option value="empty">Leave Empty</option>' +
                    '<option value="skip">Exclude Affected Rows</option>' +
                '</select></td>' +
                '<td>' + (opts ? '<select class="form-select si-res-target" style="height:28px;font-size:12px;">' + opts + '</select>' : '<input type="text" class="form-control si-res-target" style="height:28px;font-size:12px;" placeholder="Target name">') + '</td>' +
                '<td><input type="checkbox" class="form-check-input si-res-alias" checked></td>' +
            '</tr>';
        }).join('');
    }

    document.getElementById('btnApplyMasterResolutions').addEventListener('click', async function () {
        const resolutions = [];
        document.querySelectorAll('#siMasterConflictsTbody tr[data-field]').forEach(tr => {
            const targetEl = tr.querySelector('.si-res-target');
            const selectedOpt = targetEl.tagName === 'SELECT' ? targetEl.options[targetEl.selectedIndex] : null;
            resolutions.push({
                master_type: tr.dataset.mtype,
                field: tr.dataset.field,
                source_value: tr.dataset.src,
                action: tr.querySelector('.si-res-action').value,
                target_value: targetEl.value,
                target_master_id: selectedOpt?.dataset?.mid || null,
                save_alias: tr.querySelector('.si-res-alias').checked ? 1 : 0
            });
        });
        if (!resolutions.length) return;
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/resolve-masters', {
            method: 'POST',
            body: JSON.stringify({ resolutions })
        });
        if (res.ok && res.data?.success) {
            Glopixcel.toast(res.data.message, 'success');
            await runValidationAndLoadConflicts(4);
        } else {
            Glopixcel.toast(res.data?.message || 'Unable to apply resolutions.', 'error');
        }
    });

    document.getElementById('siStep4NextBtn').addEventListener('click', () => runValidationAndLoadConflicts(5));
    document.getElementById('siRevalidateBtn').addEventListener('click', () => runValidationAndLoadConflicts(5));

    function renderValidationSummary(counts, errorGroups) {
        document.getElementById('tabCntAll').textContent = counts.total || 0;
        document.getElementById('tabCntValid').textContent = (counts.valid || 0) - (counts.warning || 0);
        document.getElementById('tabCntWarn').textContent = counts.warning || 0;
        document.getElementById('tabCntInvalid').textContent = counts.invalid || 0;
        document.getElementById('tabCntDup').textContent = counts.duplicate || 0;

        document.getElementById('siDownloadErrBtn').href = '/api/import/' + sessionId + '/error-report?format=csv';

        const card = document.getElementById('siGroupedErrorsCard');
        const list = document.getElementById('siGroupedErrorsList');
        if (errorGroups.length) {
            card.classList.remove('d-none');
            list.innerHTML = '<span class="fw-semibold" style="font-size:11.5px;">Top Issues:</span>' +
                errorGroups.slice(0, 6).map(g => '<span class="glx-badge glx-badge-error">' + Glopixcel.escapeHtml(g.message) + ' (' + g.count + ')</span>').join('');
        } else {
            card.classList.add('d-none');
        }
    }

    async function loadRecords() {
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/records?tab=' + currentRecordTab + '&page=' + currentRecordPage + '&limit=25');
        if (!res.ok || !res.data?.success) return;
        const { items, total, page, limit } = res.data.data;
        currentRecords = items || [];

        const tbody = document.getElementById('siRecordsTbody');
        if (!currentRecords.length) {
            tbody.innerHTML = '<tr><td colspan="12" class="text-center glx-helper-text py-4">No records in this tab.</td></tr>';
        } else {
            tbody.innerHTML = currentRecords.map(r => {
                const m = r.mapped_data || {};
                const n = r.normalized_data || {};
                const errs = r.validation_errors || [];
                const warns = r.warnings || [];
                const stCls = r.validation_status === 'invalid' ? 'error' : (r.validation_status === 'warning' ? 'warning' : 'success');
                const dupTag = r.duplicate_status !== 'new' ? ' <span class="glx-badge glx-badge-primary">' + Glopixcel.escapeHtml(r.duplicate_status) + '</span>' : '';

                return '<tr class="' + (r.validation_status === 'invalid' ? 'table-danger' : '') + '">' +
                    '<td><strong>' + r.source_row_number + '</strong><div class="glx-helper-text">' + Glopixcel.escapeHtml(r.worksheet_name) + '</div></td>' +
                    '<td>' + Glopixcel.escapeHtml(n.company_name || m.company_name || '-') + '</td>' +
                    '<td>' + Glopixcel.escapeHtml(n.phone_number || m.phone_number || '-') + '</td>' +
                    '<td>' + Glopixcel.escapeHtml(n.contact_person || m.contact_person || '-') + '</td>' +
                    '<td>' + Glopixcel.escapeHtml(n.email || m.email || '-') + '</td>' +
                    '<td>' + Glopixcel.escapeHtml((n.state_name || m.state_id || '-') + ' / ' + (n.district_name || m.district_id || '-')) + '</td>' +
                    '<td>' + Glopixcel.escapeHtml(n.lead_type_name || m.lead_type_id || '-') + '</td>' +
                    '<td>' + Glopixcel.escapeHtml(n.product_name || m.product_id || '-') + '</td>' +
                    '<td><span class="glx-badge glx-badge-' + stCls + '">' + Glopixcel.escapeHtml(r.validation_status) + '</span>' + dupTag + '</td>' +
                    '<td><span class="glx-badge glx-badge-neutral">' + Glopixcel.escapeHtml(r.selected_action) + '</span></td>' +
                    '<td style="max-width:220px;font-size:11.5px;">' + Glopixcel.escapeHtml(errs.concat(warns).join('; ') || 'Clean') + '</td>' +
                    '<td class="text-end text-nowrap">' +
                        '<button type="button" class="btn btn-outline-secondary btn-xs me-1 si-edit-row" data-row-id="' + r.id + '" title="Edit Row"><i data-lucide="pencil"></i></button>' +
                        (r.selected_action !== 'exclude' ? '<button type="button" class="btn btn-outline-secondary btn-xs si-exclude-row" data-row-id="' + r.id + '" title="Exclude Row"><i data-lucide="ban"></i></button>' : '') +
                    '</td>' +
                '</tr>';
            }).join('');
        }

        document.getElementById('siRecordsPageInfo').textContent = 'Page ' + page + ' · Total ' + total + ' record(s)';
        document.getElementById('siPrevPageBtn').disabled = page <= 1;
        document.getElementById('siNextPageBtn').disabled = (page * limit) >= total;
        Glopixcel.refreshIcons();
    }

    document.querySelectorAll('#siRecordTabs .nav-link').forEach(btn => {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#siRecordTabs .nav-link').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            currentRecordTab = this.dataset.tab;
            currentRecordPage = 1;
            document.getElementById('siDupControlsCard').classList.toggle('d-none', currentRecordTab !== 'duplicates');
            loadRecords();
        });
    });

    document.getElementById('siPrevPageBtn').addEventListener('click', () => { if (currentRecordPage > 1) { currentRecordPage--; loadRecords(); } });
    document.getElementById('siNextPageBtn').addEventListener('click', () => { currentRecordPage++; loadRecords(); });

    document.querySelectorAll('.si-dup-bulk').forEach(btn => {
        btn.addEventListener('click', async function () {
            const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/resolve-duplicates', {
                method: 'POST',
                body: JSON.stringify({ bulk_action: this.dataset.action })
            });
            if (res.ok && res.data?.success) {
                Glopixcel.toast(res.data.message, 'success');
                loadRecords();
            }
        });
    });

    // Inline Row Edit
    const rowEditModal = new bootstrap.Modal(document.getElementById('siRowEditModal'));
    const rowEditForm = document.getElementById('siRowEditForm');
    document.getElementById('btnBulkFillLeadType')?.addEventListener('click', async function () {
        const val = document.getElementById('siBulkFillLeadType').value;
        if (!val) return;
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/bulk-correction', {
            method: 'POST',
            body: JSON.stringify({ field: 'lead_type_id', find_value: '', replace_value: val })
        });
        if (res.ok && res.data?.success) {
            Glopixcel.toast('Filled empty Lead Type cells with "' + val + '" and revalidated.', 'success');
            await runValidationAndLoadConflicts(5);
        }
    });

    document.getElementById('btnExcludeInvalidRows')?.addEventListener('click', async function () {
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/bulk-correction', {
            method: 'POST',
            body: JSON.stringify({ mode: 'exclude_invalid' })
        });
        if (res.ok && res.data?.success) {
            Glopixcel.toast(res.data.message, 'success');
            loadRecords();
        }
    });

    document.getElementById('siRecordsTbody').addEventListener('click', async function (e) {
        const exBtn = e.target.closest('.si-exclude-row');
        if (exBtn) {
            const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/records/' + exBtn.dataset.rowId, {
                method: 'PATCH',
                body: JSON.stringify({ selected_action: 'exclude' })
            });
            if (res.ok && res.data?.success) {
                Glopixcel.toast('Row excluded from import.', 'success');
                loadRecords();
            }
            return;
        }
        const btn = e.target.closest('.si-edit-row');
        if (!btn) return;
        const row = currentRecords.find(r => Number(r.id) === Number(btn.dataset.rowId));
        if (!row) return;
        const m = row.mapped_data || {};
        rowEditForm.querySelector('[name="row_id"]').value = row.id;
        document.getElementById('editRowNumLabel').textContent = '#' + row.source_row_number;
        ['company_name', 'phone_number', 'contact_person', 'email', 'state_id', 'district_id', 'lead_type_id', 'product_id', 'volume_id'].forEach(f => {
            rowEditForm.querySelector('[name="' + f + '"]').value = m[f] || '';
        });
        rowEditForm.querySelector('[name="selected_action"]').value = row.selected_action || 'insert';
        rowEditModal.show();
    });

    rowEditForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const rowId = rowEditForm.querySelector('[name="row_id"]').value;
        const payload = Object.fromEntries(new FormData(rowEditForm).entries());
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/records/' + rowId, {
            method: 'PATCH',
            body: JSON.stringify(payload)
        });
        if (res.ok && res.data?.success) {
            rowEditModal.hide();
            Glopixcel.toast('Row updated and revalidated.', 'success');
            loadRecords();
        }
    });

    // STEP 6: Preview & Execute
    document.getElementById('siStep5NextBtn').addEventListener('click', async function () {
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/preview');
        if (!res.ok || !res.data?.success) {
            Glopixcel.toast(res.data?.message || 'Unable to load preview.', 'error');
            return;
        }
        const { summary, diff_samples } = res.data.data;
        document.getElementById('siDownloadCleanedBtn').href = '/api/import/' + sessionId + '/report?kind=cleaned&format=xlsx';

        const cards = [
            ['Total Source', summary.total, 'neutral'],
            ['New Leads', summary.new_leads, 'success'],
            ['To Update', summary.to_update, 'primary'],
            ['Skip Duplicates', summary.skip_duplicate, 'warning'],
            ['Invalid (Blocked)', summary.invalid, 'error'],
            ['Excluded / Review', summary.excluded + summary.manual_review, 'neutral']
        ];
        document.getElementById('siPreviewCards').innerHTML = cards.map(([lbl, val]) =>
            '<div class="col-6 col-md-2"><div class="p-2 border rounded bg-white text-center"><div class="glx-helper-text">' + lbl + '</div><div class="fw-bold fs-5">' + val + '</div></div></div>'
        ).join('');

        const diffTbody = document.getElementById('siDiffPreviewTbody');
        if (!diff_samples.length) {
            diffTbody.innerHTML = '<tr><td colspan="4" class="text-center glx-helper-text py-3">No existing CRM leads will be overwritten in this import.</td></tr>';
        } else {
            diffTbody.innerHTML = diff_samples.map(d =>
                '<tr><td>#' + d.source_row_number + '</td><td><strong>' + Glopixcel.escapeHtml(d.lead_code) + '</strong> ' + Glopixcel.escapeHtml(d.company_name) + '</td><td><span class="glx-badge glx-badge-primary">' + Glopixcel.escapeHtml(d.action) + '</span></td><td>' +
                d.changes.map(c => '<div><small><strong>' + Glopixcel.escapeHtml(c.field) + ':</strong> ' + Glopixcel.escapeHtml(c.before) + ' &rarr; ' + Glopixcel.escapeHtml(c.after) + '</small></div>').join('') +
                '</td></tr>'
            ).join('');
        }
        goToStep(6);
    });

    let pollTimer = null;
    document.getElementById('siConfirmExecuteBtn').addEventListener('click', async function () {
        this.disabled = true;
        document.getElementById('siExecProgressBox').classList.remove('d-none');
        document.getElementById('siExecProgressBar').style.width = '5%';
        document.getElementById('siExecProgressPct').textContent = '5%';

        clearInterval(pollTimer);
        pollTimer = setInterval(pollProgress, 1200);

        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/confirm', { method: 'POST' });
        this.disabled = false;
        if (!res.ok || !res.data?.success) {
            clearInterval(pollTimer);
            Glopixcel.toast(res.data?.message || 'Import execution failed.', 'error');
            return;
        }
        const d = res.data.data;
        if (!d.async) {
            clearInterval(pollTimer);
            document.getElementById('siExecProgressBar').style.width = '100%';
            document.getElementById('siExecProgressPct').textContent = '100%';
            document.getElementById('siExecProgressBox').classList.add('d-none');
            renderSummary(d.session);
            goToStep(7);
        }
    });

    async function pollProgress() {
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/progress');
        if (!res.ok || !res.data?.success) return;
        const { session, job } = res.data.data;
        const pct = job ? Number(job.progress || 0) : 0;
        document.getElementById('siExecProgressBar').style.width = pct + '%';
        document.getElementById('siExecProgressPct').textContent = pct + '%';

        if (['completed', 'completed_with_errors', 'failed', 'cancelled'].includes(session.status)) {
            clearInterval(pollTimer);
            document.getElementById('siExecProgressBox').classList.add('d-none');
            renderSummary(session);
            goToStep(7);
        }
    }

    document.getElementById('siCancelExecBtn').addEventListener('click', async function () {
        clearInterval(pollTimer);
        await Glopixcel.apiFetch('/api/import/' + sessionId + '/cancel', { method: 'POST' });
        Glopixcel.toast('Import cancelled.', 'warning');
    });

    // STEP 7: Summary, Retry, Rollback
    function renderSummary(sess) {
        document.getElementById('sumImpCode').textContent = sess.import_code;
        document.getElementById('sumImpMeta').textContent = sess.original_file_name + ' · Mode: ' + sess.import_mode;
        document.getElementById('sumImpStatus').textContent = String(sess.status).toUpperCase();
        document.getElementById('sumImpTotal').textContent = sess.total_rows || 0;
        document.getElementById('sumImpIns').textContent = sess.inserted_rows || 0;
        document.getElementById('sumImpUpd').textContent = sess.updated_rows || 0;
        document.getElementById('sumImpSkip').textContent = sess.skipped_rows || 0;
        document.getElementById('sumImpFail').textContent = sess.failed_rows || 0;

        if (sess.started_at && sess.completed_at) {
            const sec = Math.max(1, Math.round((new Date(sess.completed_at) - new Date(sess.started_at)) / 1000));
            document.getElementById('sumImpDur').textContent = sec + 's';
        } else {
            document.getElementById('sumImpDur').textContent = '<1s';
        }

        document.getElementById('sumSuccessRptBtn').href = '/api/import/' + sess.id + '/report?kind=success&format=xlsx';
        document.getElementById('sumErrorRptBtn').href = '/api/import/' + sess.id + '/error-report?format=csv';
        document.getElementById('sumCleanedRptBtn').href = '/api/import/' + sess.id + '/report?kind=cleaned&format=xlsx';
    }

    document.getElementById('sumRetryBtn').addEventListener('click', async function () {
        const res = await Glopixcel.apiFetch('/api/import/' + sessionId + '/retry', { method: 'POST' });
        if (res.ok && res.data?.success) {
            renderSummary(res.data.data.session);
            Glopixcel.toast('Retry finished.', 'success');
        }
    });

    document.getElementById('sumRollbackBtn')?.addEventListener('click', () => triggerRollback(sessionId));

    async function triggerRollback(targetId) {
        const prev = await Glopixcel.apiFetch('/api/import/' + targetId + '/rollback-preview');
        if (!prev.ok || !prev.data?.success) {
            Glopixcel.toast(prev.data?.message || 'Unable to inspect rollback.', 'error');
            return;
        }
        const p = prev.data.data;
        const conf = await Swal.fire({
            title: 'Confirm Safe Rollback?',
            html: 'Eligible inserts to revert: <b>' + p.eligible_inserts + '</b><br>' +
                  'Eligible updates to restore: <b>' + p.eligible_updates + '</b><br>' +
                  'Protected conflicts (preserved): <b>' + (p.conflicts?.length || 0) + '</b>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#DC2626',
            confirmButtonText: 'Execute Rollback',
            heightAuto: false
        });
        if (!conf.isConfirmed) return;

        const res = await Glopixcel.apiFetch('/api/import/' + targetId + '/rollback', { method: 'POST' });
        if (res.ok && res.data?.success) {
            Glopixcel.toast(res.data.message, 'success');
            if (targetId === sessionId) {
                const pRes = await Glopixcel.apiFetch('/api/import/' + targetId + '/progress');
                if (pRes.ok) renderSummary(pRes.data.data.session);
            }
            loadHistory();
        } else {
            Glopixcel.toast(res.data?.message || 'Rollback failed.', 'error');
        }
    }

    // Save Mapping Profile
    const profileModal = new bootstrap.Modal(document.getElementById('siSaveProfileModal'));
    const profileForm = document.getElementById('siSaveProfileForm');
    document.getElementById('btnSaveProfileModal').addEventListener('click', () => profileModal.show());
    document.getElementById('sumSaveProfileBtn').addEventListener('click', () => profileModal.show());
    profileForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const body = Object.fromEntries(new FormData(profileForm).entries());
        body.import_session_id = sessionId;
        const res = await Glopixcel.apiFetch('/api/import/profiles', { method: 'POST', body: JSON.stringify(body) });
        if (res.ok && res.data?.success) {
            profileModal.hide();
            profileForm.reset();
            Glopixcel.toast(res.data.message, 'success');
        } else {
            Glopixcel.toast(res.data?.message || 'Unable to save profile.', 'error');
        }
    });

    // History Loader
    async function loadHistory() {
        const params = new URLSearchParams({
            status: document.getElementById('histFilterStatus').value || '',
            import_mode: document.getElementById('histFilterMode').value || '',
            date_from: document.getElementById('histDateFrom').value || '',
            date_to: document.getElementById('histDateTo').value || ''
        });
        const res = await Glopixcel.apiFetch('/api/import/history?' + params.toString());
        if (!res.ok || !res.data?.success) return;
        const rows = res.data.data || [];
        const tbody = document.getElementById('siHistoryTbody');
        if (!rows.length) {
            tbody.innerHTML = '<tr><td colspan="12" class="text-center glx-helper-text py-4">No import sessions recorded.</td></tr>';
            return;
        }
        tbody.innerHTML = rows.map(r => {
            const stCls = r.status === 'completed' ? 'success' : (r.status === 'failed' || r.status === 'rolled_back' ? 'error' : 'info');
            return '<tr>' +
                '<td class="fw-semibold">' + Glopixcel.escapeHtml(r.import_code) + '</td>' +
                '<td>' + Glopixcel.escapeHtml(r.original_file_name) + '</td>' +
                '<td>' + Glopixcel.escapeHtml(r.user_name || '-') + '</td>' +
                '<td>' + Number(r.total_rows) + '</td>' +
                '<td class="text-success fw-semibold">' + Number(r.inserted_rows) + '</td>' +
                '<td class="text-primary">' + Number(r.updated_rows) + '</td>' +
                '<td class="text-danger">' + Number(r.failed_rows) + '</td>' +
                '<td>' + Number(r.skipped_rows) + '</td>' +
                '<td><span class="glx-badge glx-badge-neutral">' + Glopixcel.escapeHtml(r.import_mode) + '</span></td>' +
                '<td><span class="glx-badge glx-badge-' + stCls + '">' + Glopixcel.escapeHtml(r.status) + '</span></td>' +
                '<td class="text-nowrap">' + Glopixcel.escapeHtml((r.created_at || '').slice(0, 16)) + '</td>' +
                '<td class="text-end text-nowrap">' +
                    '<button class="btn btn-outline-secondary btn-xs me-1 hist-view" data-id="' + r.id + '">Open</button>' +
                    '<a href="/api/import/' + r.id + '/report?kind=all&format=xlsx" class="btn btn-outline-secondary btn-xs me-1">Report</a>' +
                    (boot.canRollback && ['completed', 'completed_with_errors'].includes(r.status) ? '<button class="btn btn-outline-danger btn-xs hist-rollback" data-id="' + r.id + '">Rollback</button>' : '') +
                '</td>' +
            '</tr>';
        }).join('');
    }
    document.getElementById('btnFilterHistory').addEventListener('click', loadHistory);
    document.getElementById('siHistoryTbody').addEventListener('click', function (e) {
        const v = e.target.closest('.hist-view');
        const rb = e.target.closest('.hist-rollback');
        if (v) {
            document.getElementById('smartImportHistoryWrap').classList.add('d-none');
            document.getElementById('smartImportWizardWrap').classList.remove('d-none');
            resumeSession(Number(v.dataset.id));
        }
        if (rb) triggerRollback(Number(rb.dataset.id));
    });

    // Alias Dictionary Modal (Admin)
    if (boot.canAliases) {
        const aliasModal = new bootstrap.Modal(document.getElementById('siAliasesModal'));
        document.getElementById('btnOpenAliasesModal').addEventListener('click', () => { loadAliases(); aliasModal.show(); });
        async function loadAliases() {
            const res = await Glopixcel.apiFetch('/api/import/aliases');
            if (!res.ok || !res.data?.success) return;
            document.getElementById('siAliasesTbody').innerHTML = (res.data.data || []).map(a =>
                '<tr><td>' + Glopixcel.escapeHtml(a.source_alias) + '</td><td><code>' + Glopixcel.escapeHtml(a.destination_field) + '</code></td><td>' + Glopixcel.escapeHtml(a.language) + '</td><td>' + Glopixcel.escapeHtml(a.scope) + '</td><td>' + a.approval_count + '</td><td><button class="btn btn-outline-danger btn-xs si-del-alias" data-id="' + a.id + '">&times;</button></td></tr>'
            ).join('');
        }
        document.getElementById('siAliasAddForm').addEventListener('submit', async function (e) {
            e.preventDefault();
            const body = Object.fromEntries(new FormData(this).entries());
            const res = await Glopixcel.apiFetch('/api/import/aliases', { method: 'POST', body: JSON.stringify(body) });
            if (res.ok && res.data?.success) {
                this.reset();
                loadAliases();
                Glopixcel.toast('Alias saved.', 'success');
            }
        });
        document.getElementById('siAliasesTbody').addEventListener('click', async function (e) {
            const d = e.target.closest('.si-del-alias');
            if (!d) return;
            await Glopixcel.apiFetch('/api/import/aliases/' + d.dataset.id, { method: 'DELETE' });
            loadAliases();
        });
    }

    if (boot.resumeSession) {
        resumeSession(Number(boot.resumeSession.id));
    }
})(window, window.jQuery);
