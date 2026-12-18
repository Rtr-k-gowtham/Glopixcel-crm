<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">HR Masters</h1><p class="glx-page-subtitle">Manage designations &amp; employment types alongside shared CRM departments</p></div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Designations</h2></div>
            <div class="glx-card-body">
                <form class="row g-2 mb-3 hr-master-form">
                    <input type="hidden" name="kind" value="designation">
                    <div class="col-3"><input type="text" name="code" class="form-control form-control-sm" placeholder="Code" required></div>
                    <div class="col-5"><input type="text" name="name" class="form-control form-control-sm" placeholder="Designation Title" required></div>
                    <div class="col-2"><input type="text" name="level_grade" class="form-control form-control-sm" placeholder="L3"></div>
                    <div class="col-2"><button type="submit" class="btn btn-primary btn-sm w-100">Add</button></div>
                </form>
                <?php foreach ($designations as $g): ?>
                <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><strong><?= esc($g['code']) ?></strong> · <?= esc($g['name']) ?></span><span class="glx-helper-text"><?= esc($g['level_grade'] ?: '-') ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="glx-card h-100">
            <div class="glx-card-header"><h2 class="glx-section-title">Employment Types</h2></div>
            <div class="glx-card-body">
                <form class="row g-2 mb-3 hr-master-form">
                    <input type="hidden" name="kind" value="employment_type">
                    <div class="col-3"><input type="text" name="code" class="form-control form-control-sm" placeholder="Code" required></div>
                    <div class="col-6"><input type="text" name="name" class="form-control form-control-sm" placeholder="Type Name" required></div>
                    <div class="col-3"><button type="submit" class="btn btn-primary btn-sm w-100">Add</button></div>
                </form>
                <?php foreach ($employmentTypes as $et): ?>
                <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><strong><?= esc($et['code']) ?></strong> · <?= esc($et['name']) ?></span><span class="glx-badge glx-badge-success"><?= esc($et['status']) ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('.hr-master-form').on('submit', async function (e) {
    e.preventDefault();
    const res = await Glopixcel.apiFetch('/hr/masters', { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) window.location.reload();
});
</script>
<?= $this->endSection() ?>
