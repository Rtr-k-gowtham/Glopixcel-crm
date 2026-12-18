<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Company Holidays (<?= (int) $year ?>)</h1><p class="glx-page-subtitle">Integrated automatically with Attendance, Leave Calculations &amp; Payroll</p></div>
    <?php if (crm_current_user()?->can('hr.configure')): ?>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="hrCopyHolidays()">Copy to <?= (int) $year + 1 ?></button>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newHolidayModal">Add Holiday</button>
    </div>
    <?php endif; ?>
</div>
<div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
<thead><tr><th>Date</th><th>Holiday Name</th><th>Type</th><th>Group</th><th>Optional</th></tr></thead>
<tbody>
<?php foreach ($holidays as $h): ?>
<tr><td class="fw-semibold"><?= esc($h['holiday_date']) ?></td><td><?= esc($h['name']) ?></td><td><?= esc($h['holiday_type']) ?></td><td><?= esc($h['group_name'] ?: 'All') ?></td><td><?= (int) $h['is_optional'] === 1 ? 'Yes' : 'Mandatory' ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<div class="modal fade" id="newHolidayModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" id="newHolidayForm">
<div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Add Company Holiday</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
<div class="modal-body p-3">
    <div class="mb-2"><label class="form-label">Name</label><input type="text" name="name" class="form-control" required></div>
    <div class="row g-2 mb-2">
        <div class="col-6"><label class="form-label">Date</label><input type="date" name="holiday_date" class="form-control" required></div>
        <div class="col-6"><label class="form-label">Type</label><select name="holiday_type" class="form-select"><option>National</option><option>Regional</option><option>Festival</option><option>Company</option><option>Optional</option></select></div>
    </div>
</div>
<div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>
</form></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('#newHolidayForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.callJson('/hr/holidays', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) window.location.reload(); else Glopixcel.toast(res.message, 'error'); });
async function hrCopyHolidays() { const res = await Glopixcel.callJson('/hr/holidays/copy', { method: 'POST', body: { from_year: <?= (int) $year ?>, to_year: <?= (int) $year + 1 ?> } }); if (res.success) Glopixcel.toast(res.message, 'success'); }
</script>
<?= $this->endSection() ?>
