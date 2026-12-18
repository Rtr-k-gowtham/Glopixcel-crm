<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header"><div><h1 class="glx-page-title">Shift Management &amp; Allocation</h1><p class="glx-page-subtitle">General, Morning, Night (cross-midnight), Flexible shifts &amp; effective allocations</p></div></div>
<div class="row g-3">
    <div class="col-lg-6">
        <div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">Configured Shifts</h2></div><div class="glx-card-body">
            <form id="shiftForm" class="row g-2 mb-3">
                <div class="col-3"><input type="text" name="code" class="form-control form-control-sm" placeholder="Code" required></div>
                <div class="col-4"><input type="text" name="name" class="form-control form-control-sm" placeholder="Shift Name" required></div>
                <div class="col-2"><input type="time" name="start_time" class="form-control form-control-sm" value="09:30"></div>
                <div class="col-2"><input type="time" name="end_time" class="form-control form-control-sm" value="18:30"></div>
                <div class="col-1"><button type="submit" class="btn btn-primary btn-sm px-2">+</button></div>
            </form>
            <?php foreach ($shifts as $s): ?>
            <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><strong><?= esc($s['code']) ?></strong> · <?= esc($s['name']) ?></span><span class="glx-helper-text"><?= esc($s['start_time'] . '-' . $s['end_time']) ?> <?= (int) $s['is_overnight'] === 1 ? '(Night)' : '' ?></span></div>
            <?php endforeach; ?>
        </div></div>
    </div>
    <div class="col-lg-6">
        <div class="glx-card h-100"><div class="glx-card-header"><h2 class="glx-section-title">Allocate Shift to Employee</h2></div><div class="glx-card-body">
            <form id="assignShiftForm" class="row g-2 mb-3">
                <div class="col-5"><select name="employee_id" class="form-select form-select-sm"><?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['employee_code'] . ' — ' . $e['full_name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-4"><select name="shift_id" class="form-select form-select-sm"><?php foreach ($shifts as $s): ?><option value="<?= (int) $s['id'] ?>"><?= esc($s['name']) ?></option><?php endforeach; ?></select></div>
                <div class="col-3"><button type="submit" class="btn btn-primary btn-sm w-100">Assign</button></div>
            </form>
            <?php foreach ($assignments as $a): ?>
            <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><?= esc($a['full_name'] ?? '-') ?></span><span class="glx-helper-text"><?= esc($a['shift_name']) ?> (from <?= esc($a['effective_from']) ?>)</span></div>
            <?php endforeach; ?>
        </div></div>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('#shiftForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.apiFetch('/hr/attendance/shifts', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) window.location.reload(); });
$('#assignShiftForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.apiFetch('/hr/attendance/shift-allocation', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) window.location.reload(); });
</script>
<?= $this->endSection() ?>
