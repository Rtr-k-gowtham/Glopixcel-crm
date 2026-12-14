<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Task &amp; Project Templates</h1>
        <p class="glx-page-subtitle">Reusable standard operating blueprints with relative deadlines &amp; checklists</p>
    </div>
    <?php if (crm_current_user()?->can('tm.templates')): ?>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newTplModal"><i data-lucide="plus"></i> New Template</button>
    <?php endif; ?>
</div>

<div class="row g-3">
    <?php foreach ($templates as $tpl): ?>
    <div class="col-md-6">
        <div class="glx-card h-100">
            <div class="glx-card-header d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="glx-section-title mb-0"><?= esc($tpl['name']) ?></h2>
                    <span class="glx-helper-text"><?= esc($tpl['category']) ?> &middot; <?= count($tpl['items']) ?> tasks</span>
                </div>
                <button type="button" class="btn btn-xs btn-primary" onclick="tmOpenApplyTpl(<?= (int) $tpl['id'] ?>, '<?= esc($tpl['name'], 'js') ?>')">Apply Blueprint</button>
            </div>
            <div class="glx-card-body p-2">
                <p class="glx-helper-text mb-2"><?= esc($tpl['description'] ?: '') ?></p>
                <?php foreach ($tpl['items'] as $it): ?>
                <div class="d-flex justify-content-between py-1 border-bottom" style="font-size:12px;">
                    <span><?= esc($it['title']) ?></span>
                    <span class="glx-helper-text">+<?= (int) $it['due_offset_days'] ?>d &middot; <?= esc((string) $it['estimated_hours']) ?>h</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Apply Template Modal -->
<div class="modal fade" id="applyTplModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="applyTplForm">
            <input type="hidden" id="applyTplId" value="">
            <div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold" id="applyTplTitle">Apply Template</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-3">
                <div class="mb-2">
                    <label class="form-label">Target Project (Optional)</label>
                    <select name="project_id" class="form-select">
                        <option value="">Independent Tasks</option>
                        <?php foreach ($projects as $p): ?><option value="<?= (int) $p['id'] ?>"><?= esc($p['project_code'] . ' · ' . $p['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label">Assign All Created Tasks To</label>
                    <select name="assignee_id" class="form-select">
                        <?php foreach ($employees as $e): ?><option value="<?= (int) $e['id'] ?>"><?= esc($e['full_name'] ?: $e['username']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2"><label class="form-label">Start Date Anchor</label><input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
            </div>
            <div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Generate Tasks</button></div>
        </form>
    </div>
</div>

<!-- Create Template Modal -->
<div class="modal fade" id="newTplModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" id="newTplForm">
            <div class="modal-header py-2 px-3"><h6 class="modal-title fw-semibold">Create Task Blueprint</h6><button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button></div>
            <div class="modal-body p-3">
                <div class="mb-2"><label class="form-label">Template Name</label><input type="text" name="name" class="form-control" required></div>
                <div class="mb-2"><label class="form-label">Category</label><input type="text" name="category" class="form-control" value="Operations"></div>
                <div class="mb-2"><label class="form-label">Task Titles (One per line)</label><textarea name="items_text" class="form-control" rows="4" placeholder="Kickoff Call&#10;Design Approval&#10;Deployment Verification" required></textarea></div>
            </div>
            <div class="modal-footer py-2 px-3"><button type="submit" class="btn btn-primary btn-sm">Save Template</button></div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
function tmOpenApplyTpl(id, name) {
    $('#applyTplId').val(id);
    $('#applyTplTitle').text('Apply: ' + name);
    bootstrap.Modal.getOrCreateInstance(document.getElementById('applyTplModal')).show();
}
$('#applyTplForm').on('submit', async function (e) {
    e.preventDefault();
    const id = $('#applyTplId').val();
    const res = await Glopixcel.apiFetch(`/tm/templates/${id}/apply`, { method: 'POST', body: Object.fromEntries(new FormData(this).entries()) });
    if (res.success) { Glopixcel.toast(res.message, 'success'); window.location.href = '/tasks'; }
});
$('#newTplForm').on('submit', async function (e) {
    e.preventDefault();
    const lines = $(this).find('[name="items_text"]').val().split('\n').map(s => s.trim()).filter(Boolean);
    const items = lines.map((t, i) => ({ title: t, priority: 'Medium', estimated_hours: 2, start_offset_days: i, due_offset_days: i + 2 }));
    const res = await Glopixcel.apiFetch('/tm/templates', {
        method: 'POST',
        body: { name: $(this).find('[name="name"]').val(), category: $(this).find('[name="category"]').val(), items }
    });
    if (res.success) window.location.reload();
});
</script>
<?= $this->endSection() ?>
