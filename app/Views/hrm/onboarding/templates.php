<?= $this->extend('layouts/app') ?>
<?= $this->section('content') ?>
<div class="glx-page-header">
    <div><h1 class="glx-page-title">Onboarding Templates</h1><p class="glx-page-subtitle">Reusable checklists synced automatically with CRM Task Manager</p></div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newObTplModal">New Template</button>
</div>
<div class="row g-3">
<?php foreach ($templates as $t): ?>
<div class="col-md-6"><div class="glx-card h-100">
    <div class="glx-card-header"><h2 class="glx-section-title"><?= esc($t['name']) ?></h2></div>
    <div class="glx-card-body p-2">
        <?php foreach ($t['tasks'] as $tk): ?>
        <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;"><span><?= esc($tk['title']) ?></span><span class="glx-helper-text"><?= esc($tk['assigned_role']) ?> · +<?= (int) $tk['due_offset_days'] ?>d</span></div>
        <?php endforeach; ?>
    </div>
</div></div>
<?php endforeach; ?>
</div>
<div class="modal fade" id="newObTplModal" tabindex="-1"><div class="modal-dialog"><form class="modal-content" id="newObTplForm">
<div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">New Onboarding Template</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
<div class="modal-body p-3">
    <div class="mb-2"><label class="form-label">Name</label><input type="text" name="name" class="form-control" required></div>
    <div class="mb-2"><label class="form-label">Checklist Items (One per line)</label><textarea name="lines" class="form-control" rows="4" required></textarea></div>
</div>
<div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Save Template</button></div>
</form></div></div>
<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
$('#newObTplForm').on('submit', async function (e) {
    e.preventDefault();
    const tasks = $(this).find('[name="lines"]').val().split('\n').map((s, i) => ({ title: s.trim(), due_offset_days: i + 1 })).filter(x => x.title);
    const res = await Glopixcel.apiFetch('/hr/onboarding/templates', { method: 'POST', body: { name: $(this).find('[name="name"]').val(), tasks } });
    if (res.success) window.location.reload();
});
</script>
<?= $this->endSection() ?>
