<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= view('components/page_header', [
    'pageTitle'    => 'Lead Type Master',
    'pageSubtitle' => 'Configure lead temperature classifications and badge colors.',
    'headerActions' => '<button type="button" class="btn btn-primary" id="btnAddMaster"><i data-lucide="plus"></i> Add Lead Type</button>',
]) ?>

<div class="glx-card">
    <div class="glx-filter-bar d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <input type="text" id="masterSearch" class="form-control" style="width:220px;" placeholder="Search lead type...">
            <select id="masterStatusFilter" class="form-select" style="width:140px;">
                <option value="">All Statuses</option>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>
        </div>
        <span class="glx-helper-text">Inactive records remain preserved on historical leads.</span>
    </div>
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Type Name</th>
                    <th>Display Color</th>
                    <th>Description</th>
                    <th>Order</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="leadTypesTbody">
                <tr><td colspan="6" class="text-center glx-helper-text py-4">Loading...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade glx-modal-compact" id="leadTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="leadTypeModalTitle">Add Lead Type</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="leadTypeForm">
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <div class="mb-2">
                        <label class="form-label">Type Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. Hot" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-7">
                            <label class="form-label">Display Color <span class="text-danger">*</span></label>
                            <div class="d-flex gap-2 align-items-center">
                                <input type="color" id="ltColorPicker" value="#DC2626" style="width:38px;height:34px;border:1px solid var(--glx-border);border-radius:4px;padding:2px;cursor:pointer;">
                                <input type="text" name="color" id="ltColorText" class="form-control" value="#DC2626" required>
                            </div>
                        </div>
                        <div class="col-5">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" class="form-control" value="0">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" style="min-height:64px;" placeholder="Optional description"></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" id="ltActive" checked>
                        <label class="form-check-label" for="ltActive" style="font-size:12.5px;">Active</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveMaster">Save Lead Type</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/masters.js"></script>
<script>
document.getElementById('ltColorPicker').addEventListener('input', function () {
    document.getElementById('ltColorText').value = this.value.toUpperCase();
});
document.getElementById('ltColorText').addEventListener('input', function () {
    if (/^#[0-9A-Fa-f]{6}$/.test(this.value)) {
        document.getElementById('ltColorPicker').value = this.value;
    }
});

GlopixcelMasters.init({
    apiUrl: '/api/masters/lead-types',
    tbodyId: 'leadTypesTbody',
    modalId: 'leadTypeModal',
    modalTitleId: 'leadTypeModalTitle',
    formId: 'leadTypeForm',
    addTitle: 'Add Lead Type',
    editTitle: 'Edit Lead Type',
    colCount: 6,
    onOpenCreate: function () {
        document.getElementById('ltColorPicker').value = '#9224CC';
        document.getElementById('ltColorText').value = '#9224CC';
    },
    fillForm: function (form, item) {
        form.querySelector('[name="id"]').value = item.id;
        form.querySelector('[name="name"]').value = item.name;
        form.querySelector('[name="color"]').value = item.color;
        document.getElementById('ltColorPicker').value = item.color;
        form.querySelector('[name="sort_order"]').value = item.sort_order || 0;
        form.querySelector('[name="description"]').value = item.description || '';
        form.querySelector('[name="is_active"]').checked = Number(item.is_active) === 1;
    },
    renderRow: function (r) {
        const active = Number(r.is_active) === 1;
        const badge = active ? '<span class="glx-badge glx-badge-success">Active</span>' : '<span class="glx-badge glx-badge-neutral">Inactive</span>';
        const toggleLabel = active ? 'Deactivate' : 'Activate';
        return '<tr>' +
            '<td><span class="glx-badge" style="background:' + r.color + '18;color:' + r.color + ';border:1px solid ' + r.color + '44;">' + Glopixcel.escapeHtml(r.name) + '</span></td>' +
            '<td><span class="d-inline-flex align-items-center gap-1"><span style="width:12px;height:12px;border-radius:3px;background:' + r.color + ';display:inline-block;"></span><code>' + Glopixcel.escapeHtml(r.color) + '</code></span></td>' +
            '<td>' + Glopixcel.escapeHtml(r.description || '-') + '</td>' +
            '<td>' + Glopixcel.escapeHtml(r.sort_order) + '</td>' +
            '<td>' + badge + '</td>' +
            '<td class="text-end text-nowrap">' +
                '<button class="btn btn-outline-secondary btn-xs me-1" data-action="edit" data-id="' + r.id + '"><i data-lucide="pencil"></i></button>' +
                '<button class="btn btn-outline-secondary btn-xs me-1" data-action="toggle" data-id="' + r.id + '">' + toggleLabel + '</button>' +
                (!r.in_use ? '<button class="btn btn-outline-danger btn-xs" data-action="delete" data-id="' + r.id + '"><i data-lucide="trash-2"></i></button>' : '') +
            '</td>' +
        '</tr>';
    }
});
</script>
<?= $this->endSection() ?>
