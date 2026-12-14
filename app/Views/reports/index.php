<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php $canExport = crm_current_user()?->can('crm.export') ?? false; ?>

<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Reports &amp; Analytics</h1>
        <p class="glx-page-subtitle">Generate operational CRM reports from live records and export to Excel, CSV, PDF, or Print.</p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap no-print">
        <?php if ($canExport): ?>
        <a href="#" id="rptExportXlsx" class="btn btn-outline-secondary"><i data-lucide="file-spreadsheet"></i> Excel</a>
        <a href="#" id="rptExportCsv" class="btn btn-outline-secondary"><i data-lucide="file-text"></i> CSV</a>
        <a href="#" id="rptExportPdf" class="btn btn-outline-secondary"><i data-lucide="file"></i> PDF</a>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i data-lucide="printer"></i> Print</button>
    </div>
</div>

<div class="glx-card mb-3 no-print">
    <div class="glx-card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Report Type</label>
                <select id="rptType" class="form-select glx-select2">
                    <?php foreach ($reportTypes as $key => $label): ?>
                        <option value="<?= esc($key) ?>"><?= esc($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Date From</label>
                <input type="text" id="rptDateFrom" class="form-control glx-datepicker" placeholder="YYYY-MM-DD">
            </div>
            <div class="col-md-2">
                <label class="form-label">Date To</label>
                <input type="text" id="rptDateTo" class="form-control glx-datepicker" placeholder="YYYY-MM-DD">
            </div>
            <div class="col-md-2">
                <label class="form-label">State</label>
                <select id="rptState" class="form-select glx-select2" data-allow-clear="true" data-placeholder="All States">
                    <option value="">All States</option>
                    <?php foreach ($states as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"><?= esc($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">District</label>
                <select id="rptDistrict" class="form-select glx-select2" data-allow-clear="true" data-placeholder="All Districts">
                    <option value="">All Districts</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Lead Type</label>
                <select id="rptLeadType" class="form-select glx-select2" data-allow-clear="true" data-placeholder="All Types">
                    <option value="">All</option>
                    <?php foreach ($leadTypes as $lt): ?>
                        <option value="<?= (int) $lt['id'] ?>"><?= esc($lt['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label">Volume</label>
                <select id="rptVolume" class="form-select glx-select2" data-allow-clear="true" data-placeholder="All Volumes">
                    <option value="">All</option>
                    <?php foreach ($volumes as $v): ?>
                        <option value="<?= (int) $v['id'] ?>"><?= esc($v['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Product</label>
                <select id="rptProduct" class="form-select glx-select2" data-allow-clear="true" data-placeholder="All Products">
                    <option value="">All</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"><?= esc($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Assigned User</label>
                <select id="rptUser" class="form-select glx-select2" data-allow-clear="true" data-placeholder="All Users">
                    <option value="">All Users</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u['id'] ?>"><?= esc($u['full_name'] ?: $u['username']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="button" class="btn btn-primary w-100" id="btnGenerateReport">Generate</button>
                <button type="button" class="btn btn-outline-secondary" id="btnResetReport" title="Reset"><i data-lucide="rotate-ccw"></i></button>
            </div>
        </div>
    </div>
</div>

<div class="glx-card">
    <div class="glx-card-header">
        <h2 class="glx-section-title" id="rptTitle">Lead Summary</h2>
        <span class="glx-badge glx-badge-neutral" id="rptCountBadge">0 rows</span>
    </div>
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards" id="rptTable">
            <thead id="rptThead"></thead>
            <tbody id="rptTbody">
                <tr><td class="text-center glx-helper-text py-4">Loading report...</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    function getParams() {
        return new URLSearchParams({
            report_type: $('#rptType').val() || 'lead_summary',
            date_from: $('#rptDateFrom').val() || '',
            date_to: $('#rptDateTo').val() || '',
            state_id: $('#rptState').val() || '',
            district_id: $('#rptDistrict').val() || '',
            lead_type_id: $('#rptLeadType').val() || '',
            volume_id: $('#rptVolume').val() || '',
            product_id: $('#rptProduct').val() || '',
            assigned_user_id: $('#rptUser').val() || ''
        });
    }

    function syncExportLinks(qs) {
        const xlsx = document.getElementById('rptExportXlsx');
        const csv = document.getElementById('rptExportCsv');
        const pdf = document.getElementById('rptExportPdf');
        if (xlsx) xlsx.href = '/reports/export/xlsx?' + qs;
        if (csv) csv.href = '/reports/export/csv?' + qs;
        if (pdf) pdf.href = '/reports/export/pdf?' + qs;
    }

    async function loadReport() {
        const qs = getParams().toString();
        syncExportLinks(qs);

        const res = await Glopixcel.apiFetch('/api/reports/data?' + qs);
        if (!res.ok || !res.data?.success) return;

        const r = res.data.data;
        document.getElementById('rptTitle').textContent = r.title;
        document.getElementById('rptCountBadge').textContent = r.rows.length + ' rows';

        document.getElementById('rptThead').innerHTML = '<tr>' + r.headers.map(h => '<th>' + Glopixcel.escapeHtml(h) + '</th>').join('') + '</tr>';

        if (!r.rows.length) {
            document.getElementById('rptTbody').innerHTML = '<tr><td colspan="' + r.headers.length + '" class="text-center glx-helper-text py-4">No records found for selected filters.</td></tr>';
        } else {
            document.getElementById('rptTbody').innerHTML = r.rows.map(row =>
                '<tr>' + row.map(cell => '<td>' + Glopixcel.escapeHtml(cell) + '</td>').join('') + '</tr>'
            ).join('');
        }
    }

    $('#rptState').on('change', function () {
        Glopixcel.loadDistricts(this.value, '#rptDistrict');
    });

    document.getElementById('btnGenerateReport').addEventListener('click', loadReport);
    $('#rptType').on('change', loadReport);

    document.getElementById('btnResetReport').addEventListener('click', function () {
        $('#rptDateFrom, #rptDateTo').val('');
        $('#rptState, #rptLeadType, #rptVolume, #rptProduct, #rptUser').val('').trigger('change');
        loadReport();
    });

    loadReport();
})();
</script>
<?= $this->endSection() ?>
