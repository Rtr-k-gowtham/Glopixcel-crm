<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header"><div><h1 class="glx-page-title">HR Settings &amp; Intelligent Bulk Import</h1><p class="glx-page-subtitle">Configure HR policies, payslip branding, biometric adapter mode &amp; Excel/CSV bulk importer</p></div></div>
<div class="row g-3">
    <div class="col-lg-5"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">General &amp; Payslip Configuration</h2></div><div class="glx-card-body">
        <form id="hrSettingsForm">
            <div class="mb-2"><label class="form-label">Employee ID Prefix</label><input type="text" name="employee_id_prefix" class="form-control form-control-sm" value="<?= esc($settingsMap['employee_id_prefix'] ?? 'GLX-EMP') ?>"></div>
            <div class="mb-2"><label class="form-label">Payslip Company Name</label><input type="text" name="payslip_company_name" class="form-control form-control-sm" value="<?= esc($settingsMap['payslip_company_name'] ?? '') ?>"></div>
            <div class="mb-2"><label class="form-label">Payslip Address</label><input type="text" name="payslip_company_address" class="form-control form-control-sm" value="<?= esc($settingsMap['payslip_company_address'] ?? '') ?>"></div>
            <div class="mb-2"><label class="form-label">Biometric Adapter Status</label><input type="text" name="biometric_adapter" class="form-control form-control-sm" value="<?= esc($settingsMap['biometric_adapter'] ?? 'manual_or_import') ?>"><div class="glx-helper-text">Hardware integration requires external device webhook/API configuration.</div></div>
            <button type="submit" class="btn btn-primary btn-sm mt-2">Save Settings</button>
        </form>
    </div></div></div>
    <div class="col-lg-7" id="importPanel"><div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">Intelligent HRM Bulk Import (CSV / XLS / XLSX)</h2></div><div class="glx-card-body">
        <div class="row g-2 mb-2">
            <div class="col-4"><select id="hrImpType" class="form-select form-select-sm"><option value="employees">Employees</option><option value="attendance">Attendance</option><option value="leave_balances">Leave Balances</option><option value="holidays">Holidays</option><option value="salaries">Salary Assignments</option></select></div>
            <div class="col-4"><select id="hrImpMode" class="form-select form-select-sm"><option value="create">Create Only</option><option value="update">Create &amp; Update</option></select></div>
            <div class="col-4"><input type="file" id="hrImpFile" class="form-control form-control-sm" accept=".csv,.xls,.xlsx"></div>
        </div>
        <div id="hrImpMapBox" class="d-none mb-2"></div>
        <button type="button" class="btn btn-primary btn-sm d-none mb-3" id="hrImpConfirmBtn">Confirm Import</button>
        <h6>Recent Import History</h6>
        <table class="table table-sm mb-0"><thead><tr><th>Type</th><th>File</th><th>Created/Updated/Failed</th></tr></thead><tbody>
        <?php foreach ($batches as $b): ?><tr><td><?= esc($b['import_type']) ?></td><td><?= esc($b['file_name']) ?></td><td><?= (int) $b['inserted_rows'] ?> / <?= (int) $b['updated_rows'] ?> / <?= (int) $b['failed_rows'] ?></td></tr><?php endforeach; ?>
        </tbody></table>
    </div></div></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('#hrSettingsForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.apiFetch('/hr/settings', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) Glopixcel.toast('Settings saved', 'success'); });
let hrImpToken = '', hrImpOrig = '';
$('#hrImpFile').on('change', async function () {
    const f = this.files[0]; if (!f) return;
    const fd = new FormData();
    fd.append('file', f); fd.append('import_type', $('#hrImpType').val());
    fd.append($('meta[name="csrf-token-name"]').attr('content'), $('meta[name="csrf-token-value"]').attr('content'));
    const r = await fetch('/hr/import/preview', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    const res = await r.json();
    if (res.csrf_token) $('meta[name="csrf-token-value"]').attr('content', res.csrf_token);
    if (!res.success) return Glopixcel.toast(res.message, 'error');
    hrImpToken = res.data.token; hrImpOrig = res.data.original_name;
    let html = `<div class="glx-helper-text mb-2">Header row #${res.data.header_row}, ${res.data.total_rows} rows</div><div class="row g-2">`;
    res.data.headers.forEach((h, i) => {
        const def = res.data.suggested_map[i] || '';
        html += `<div class="col-4"><label class="form-label mb-1">${Glopixcel.escapeHtml(h)}</label><select class="form-select form-select-sm hr-imp-col" data-idx="${i}"><option value="">-- Skip --</option>`;
        res.data.targets.forEach(t => { html += `<option value="${t}" ${t === def ? 'selected' : ''}>${t}</option>`; });
        html += `</select></div>`;
    });
    $('#hrImpMapBox').html(html + '</div>').removeClass('d-none');
    $('#hrImpConfirmBtn').removeClass('d-none');
});
$('#hrImpConfirmBtn').on('click', async function () {
    const map = {}; $('.hr-imp-col').each(function () { map[$(this).data('idx')] = $(this).val(); });
    const res = await Glopixcel.apiFetch('/hr/import/confirm', { method: 'POST', body: { token: hrImpToken, original_name: hrImpOrig, import_type: $('#hrImpType').val(), mode: $('#hrImpMode').val(), column_map: map } });
    if (res.success) { Glopixcel.toast(res.message, 'success'); window.location.reload(); }
});
</script>
<?= $this->endSection() ?>
