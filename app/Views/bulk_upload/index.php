<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Bulk Upload</h1>
        <p class="glx-page-subtitle">Import leads from Excel (.xlsx/.xls) or CSV with strict row-level validation and duplicate detection.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="/bulk-upload/template/xlsx" class="btn btn-outline-secondary">
            <i data-lucide="file-spreadsheet"></i> Download Excel Template
        </a>
        <a href="/bulk-upload/template/csv" class="btn btn-outline-secondary">
            <i data-lucide="file-text"></i> Download CSV Template
        </a>
    </div>
</div>

<!-- 3-Step Indicator -->
<div class="glx-card mb-3">
    <div class="glx-card-body py-2 px-3">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-3">
                <span class="glx-badge glx-badge-primary" id="stepPill1">1. Upload File</span>
                <span class="glx-helper-text">&rarr;</span>
                <span class="glx-badge glx-badge-neutral" id="stepPill2">2. Validate Preview</span>
                <span class="glx-helper-text">&rarr;</span>
                <span class="glx-badge glx-badge-neutral" id="stepPill3">3. Confirm Import</span>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="btnResetBulk">Start Over</button>
        </div>
    </div>
</div>

<!-- Step 1: Upload -->
<div class="glx-card mb-3" id="bulkStep1">
    <div class="glx-card-header">
        <h2 class="glx-section-title">Step 1 — Select or Drop Spreadsheet</h2>
        <span class="glx-helper-text">Max file size: 5 MB &middot; Formats: .xlsx, .xls, .csv</span>
    </div>
    <div class="glx-card-body">
        <div class="glx-dropzone" id="bulkDropzone">
            <i data-lucide="upload-cloud" style="width:28px;height:28px;color:var(--glx-primary);" class="mb-2"></i>
            <div class="fw-semibold" style="font-size:13px;">Drag and drop your Excel or CSV file here</div>
            <div class="glx-helper-text mb-2">or click to browse from your computer</div>
            <input type="file" id="bulkFileInput" class="d-none" accept=".xlsx,.xls,.csv">
            <button type="button" class="btn btn-soft-primary btn-sm" id="btnBrowseFile">Select File</button>
            <div class="mt-2 fw-medium d-none" id="bulkSelectedFile" style="font-size:12px;color:var(--glx-primary);"></div>
        </div>
        <div class="mt-3 d-flex justify-content-end">
            <button type="button" class="btn btn-primary" id="btnValidateUpload" disabled>
                <i data-lucide="shield-check"></i> Validate Records
            </button>
        </div>
    </div>
</div>

<!-- Step 2 & 3: Validation Preview & Confirm -->
<div class="glx-card mb-3 d-none" id="bulkStep2">
    <div class="glx-card-header">
        <div>
            <h2 class="glx-section-title">Step 2 &amp; 3 — Validation Preview &amp; Confirmation</h2>
            <div class="glx-helper-text" id="bulkFileSummary"></div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="#" id="btnDownloadErrors" class="btn btn-outline-danger btn-sm d-none">
                <i data-lucide="download"></i> Error Report (CSV)
            </a>
            <button type="button" class="btn btn-primary" id="btnConfirmImport">
                <i data-lucide="check-circle"></i> Confirm Import (<span id="confirmValidCnt">0</span>)
            </button>
        </div>
    </div>

    <!-- Summary Bar -->
    <div class="px-3 py-2 bg-light border-bottom d-flex flex-wrap gap-3">
        <div><span class="glx-helper-text">Total Records:</span> <strong id="sumTotal">0</strong></div>
        <div><span class="glx-helper-text">Valid Records:</span> <strong class="text-success" id="sumValid">0</strong></div>
        <div><span class="glx-helper-text">Invalid Records:</span> <strong class="text-danger" id="sumInvalid">0</strong></div>
        <div><span class="glx-helper-text">Duplicate Records:</span> <strong class="text-warning" id="sumDuplicate">0</strong></div>
    </div>

    <div class="glx-table-wrap" style="max-height:380px;">
        <table class="table table-hover align-middle glx-sticky-table">
            <thead>
                <tr>
                    <th>Row</th>
                    <th>Status</th>
                    <th>Company Name</th>
                    <th>Phone</th>
                    <th>State</th>
                    <th>District</th>
                    <th>Lead Type</th>
                    <th>Product</th>
                    <th>Validation Issues</th>
                </tr>
            </thead>
            <tbody id="bulkPreviewTbody"></tbody>
        </table>
    </div>
</div>

<!-- Import History -->
<div class="glx-card">
    <div class="glx-card-header">
        <h2 class="glx-section-title">Import History</h2>
    </div>
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>File Name</th>
                    <th>Total</th>
                    <th>Valid</th>
                    <th>Invalid</th>
                    <th>Duplicates</th>
                    <th>Imported</th>
                    <th>Status</th>
                    <th>Uploaded By</th>
                    <th>Date</th>
                    <th class="text-end">Errors</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($history)): ?>
                    <tr><td colspan="10" class="text-center glx-helper-text py-4">No import batches recorded yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($history as $h): ?>
                    <tr>
                        <td class="fw-medium"><?= esc($h['file_name']) ?></td>
                        <td><?= (int) $h['total_rows'] ?></td>
                        <td class="text-success"><?= (int) $h['valid_rows'] ?></td>
                        <td class="text-danger"><?= (int) $h['invalid_rows'] ?></td>
                        <td class="text-warning"><?= (int) $h['duplicate_rows'] ?></td>
                        <td class="fw-semibold"><?= (int) $h['imported_rows'] ?></td>
                        <td>
                            <?php $stBadge = $h['status'] === 'completed' ? 'success' : ($h['status'] === 'failed' ? 'error' : 'info'); ?>
                            <span class="glx-badge glx-badge-<?= $stBadge ?>"><?= esc(ucfirst($h['status'])) ?></span>
                        </td>
                        <td><?= esc($h['uploaded_by_name'] ?? '-') ?></td>
                        <td class="text-nowrap"><?= esc(crm_format_date($h['created_at'], 'd M Y, h:i A')) ?></td>
                        <td class="text-end">
                            <?php if (! empty($h['error_report_path'])): ?>
                                <a href="/bulk-upload/errors/<?= esc($h['batch_token']) ?>" class="btn btn-outline-secondary btn-xs">
                                    <i data-lucide="download"></i> CSV
                                </a>
                            <?php else: ?>
                                <span class="glx-helper-text">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    const dropzone = document.getElementById('bulkDropzone');
    const fileInput = document.getElementById('bulkFileInput');
    const browseBtn = document.getElementById('btnBrowseFile');
    const selectedLabel = document.getElementById('bulkSelectedFile');
    const validateBtn = document.getElementById('btnValidateUpload');
    const confirmBtn = document.getElementById('btnConfirmImport');
    const resetBtn = document.getElementById('btnResetBulk');

    let selectedFile = null;
    let currentBatchToken = '';

    function setFile(file) {
        if (!file) return;
        selectedFile = file;
        selectedLabel.textContent = file.name + ' (' + (file.size / 1024).toFixed(1) + ' KB)';
        selectedLabel.classList.remove('d-none');
        validateBtn.disabled = false;
    }

    browseBtn.addEventListener('click', () => fileInput.click());
    dropzone.addEventListener('click', (e) => { if (e.target !== browseBtn) fileInput.click(); });
    fileInput.addEventListener('change', () => setFile(fileInput.files[0]));

    dropzone.addEventListener('dragover', (e) => { e.preventDefault(); dropzone.classList.add('dragover'); });
    dropzone.addEventListener('dragleave', () => dropzone.classList.remove('dragover'));
    dropzone.addEventListener('drop', (e) => {
        e.preventDefault();
        dropzone.classList.remove('dragover');
        if (e.dataTransfer.files.length) setFile(e.dataTransfer.files[0]);
    });

    validateBtn.addEventListener('click', async function () {
        if (!selectedFile) return;
        validateBtn.disabled = true;
        validateBtn.textContent = 'Validating...';

        const fd = new FormData();
        fd.append('file', selectedFile);

        const res = await Glopixcel.apiFetch('/api/import/validate', { method: 'POST', body: fd });
        validateBtn.disabled = false;
        validateBtn.innerHTML = '<i data-lucide="shield-check"></i> Validate Records';
        Glopixcel.refreshIcons();

        if (!res.ok || !res.data?.success) {
            Glopixcel.toast(res.data?.message || 'Validation failed.', 'error');
            return;
        }

        const d = res.data.data;
        currentBatchToken = d.batch_token;
        document.getElementById('bulkStep1').classList.add('d-none');
        document.getElementById('bulkStep2').classList.remove('d-none');
        resetBtn.classList.remove('d-none');

        document.getElementById('stepPill1').className = 'glx-badge glx-badge-success';
        document.getElementById('stepPill2').className = 'glx-badge glx-badge-primary';
        document.getElementById('stepPill3').className = 'glx-badge glx-badge-primary';

        document.getElementById('bulkFileSummary').textContent = 'File: ' + d.file_name;
        document.getElementById('sumTotal').textContent = d.total_rows;
        document.getElementById('sumValid').textContent = d.valid_rows;
        document.getElementById('sumInvalid').textContent = d.invalid_rows;
        document.getElementById('sumDuplicate').textContent = d.duplicate_rows;
        document.getElementById('confirmValidCnt').textContent = d.valid_rows;
        confirmBtn.disabled = d.valid_rows === 0;

        const errBtn = document.getElementById('btnDownloadErrors');
        if (d.has_error_report) {
            errBtn.href = '/bulk-upload/errors/' + d.batch_token;
            errBtn.classList.remove('d-none');
        } else {
            errBtn.classList.add('d-none');
        }

        const tbody = document.getElementById('bulkPreviewTbody');
        tbody.innerHTML = d.preview.map(r => {
            const cls = r.status === 'invalid' ? 'table-danger' : (r.status === 'duplicate' ? 'table-warning' : '');
            const badge = r.status === 'valid'
                ? '<span class="glx-badge glx-badge-success">Valid</span>'
                : (r.status === 'duplicate'
                    ? '<span class="glx-badge glx-badge-warning">Duplicate</span>'
                    : '<span class="glx-badge glx-badge-error">Invalid</span>');

            return '<tr class="' + cls + '">' +
                '<td>' + r.row_number + '</td>' +
                '<td>' + badge + '</td>' +
                '<td class="fw-medium">' + Glopixcel.escapeHtml(r.company_name || '-') + '</td>' +
                '<td>' + Glopixcel.escapeHtml(r.phone_number || '-') + '</td>' +
                '<td>' + Glopixcel.escapeHtml(r.state || '-') + '</td>' +
                '<td>' + Glopixcel.escapeHtml(r.district || '-') + '</td>' +
                '<td>' + Glopixcel.escapeHtml(r.lead_type || '-') + '</td>' +
                '<td>' + Glopixcel.escapeHtml(r.product || '-') + '</td>' +
                '<td style="font-size:11.5px;">' + Glopixcel.escapeHtml((r.errors || []).join('; ') || 'Ready') + '</td>' +
            '</tr>';
        }).join('');
    });

    confirmBtn.addEventListener('click', async function () {
        if (!currentBatchToken) return;
        confirmBtn.disabled = true;
        const res = await Glopixcel.apiFetch('/api/import/confirm', {
            method: 'POST',
            body: JSON.stringify({ batch_token: currentBatchToken })
        });
        if (res.ok && res.data?.success) {
            Glopixcel.toast(res.data.message, 'success');
            setTimeout(() => window.location.reload(), 600);
        } else {
            confirmBtn.disabled = false;
            Glopixcel.toast(res.data?.message || 'Import failed.', 'error');
        }
    });

    resetBtn.addEventListener('click', () => window.location.reload());
})();
</script>
<?= $this->endSection() ?>
