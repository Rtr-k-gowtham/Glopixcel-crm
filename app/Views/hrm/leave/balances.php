<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header"><div><h1 class="glx-page-title">Leave Balances &amp; Types (<?= (int) $year ?>)</h1><p class="glx-page-subtitle">Annual allocations, accruals, consumed &amp; available days</p></div></div>
<div class="row g-3">
    <div class="col-lg-8"><div class="glx-card"><div class="glx-table-wrap"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Employee</th><th>Type</th><th>Allocated</th><th>Accrued</th><th>Used</th><th>Balance</th></tr></thead>
    <tbody><?php foreach ($balances as $b): ?><tr><td><?= esc($b['employee_code'] . ' · ' . $b['full_name']) ?></td><td><?= esc($b['code'] . ' — ' . $b['leave_name']) ?></td><td><?= esc((string) $b['allocated']) ?></td><td><?= esc((string) $b['accrued']) ?></td><td><?= esc((string) $b['used']) ?></td><td class="fw-bold"><?= esc((string) $b['balance']) ?>d</td></tr><?php endforeach; ?></tbody>
    </table></div></div></div>
    <div class="col-lg-4"><div class="glx-card"><div class="glx-card-header"><h2 class="glx-section-title">Leave Types</h2></div><div class="glx-card-body">
        <form id="ltForm" class="row g-2 mb-3">
            <div class="col-4"><input type="text" name="code" class="form-control form-control-sm" placeholder="Code" required></div>
            <div class="col-5"><input type="text" name="name" class="form-control form-control-sm" placeholder="Name" required></div>
            <div class="col-3"><button type="submit" class="btn btn-primary btn-sm w-100">Add</button></div>
        </form>
        <?php foreach ($leaveTypes as $lt): ?><div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><strong><?= esc($lt['code']) ?></strong> · <?= esc($lt['name']) ?></span><span class="glx-helper-text"><?= $lt['is_paid'] ? 'Paid' : 'Unpaid' ?> (<?= (int) $lt['annual_allocation'] ?>d)</span></div><?php endforeach; ?>
    </div></div></div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>$('#ltForm').on('submit', async function (e) { e.preventDefault(); const res = await Glopixcel.apiFetch('/hr/leave/types', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) }); if (res.success) window.location.reload(); });</script>
<?= $this->endSection() ?>
