<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= view('components/page_header', [
    'pageTitle'     => 'Volume Master',
    'pageSubtitle'  => 'Define deal size and deployment volume tiers.',
    'headerActions' => '<button type="button" class="btn btn-primary" id="btnAddMaster"><i data-lucide="plus"></i> Add Volume</button>',
]) ?>

<div class="glx-card">
    <div class="glx-filter-bar d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <input type="text" id="masterSearch" class="form-control" style="width:220px;" placeholder="Search volume...">
            <select id="masterStatusFilter" class="form-select" style="width:140px;">
                <option value="">All Statuses</option>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>
        </div>
        <span class="glx-helper-text">Referenced volumes cannot be deleted; deactivate to hide from new entries.</span>
    </div>
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Volume Name</th>
                    <th>Description</th>
                    <th>Order</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="volumesTbody">
                <tr><td colspan="5" class="text-center glx-helper-text py-4">Loading...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade glx-modal-compact" id="volumeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="volumeModalTitle">Add Volume</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="volumeForm">
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <div class="row g-2 mb-2">
                        <div class="col-8">
                            <label class="form-label">Volume Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" placeholder="e.g. Enterprise" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label">Order</label>
                            <input type="number" name="sort_order" class="form-control" value="0">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" style="min-height:64px;" placeholder="Optional tier criteria"></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" id="volActive" checked>
                        <label class="form-check-label" for="volActive" style="font-size:12.5px;">Active</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveMaster">Save Volume</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/masters.js"></script>
<script>
GlopixcelMasters.init({
    apiUrl: '/api/masters/volumes',
    tbodyId: 'volumesTbody',
    modalId: 'volumeModal',
    modalTitleId: 'volumeModalTitle',
    formId: 'volumeForm',
    addTitle: 'Add Volume',
    editTitle: 'Edit Volume',
    colCount: 5,
    fillForm: function (form, item) {
        form.querySelector('[name="id"]').value = item.id;
        form.querySelector('[name="name"]').value = item.name;
        form.querySelector('[name="sort_order"]').value = item.sort_order || 0;
        form.querySelector('[name="description"]').value = item.description || '';
        form.querySelector('[name="is_active"]').checked = Number(item.is_active) === 1;
    },
    renderRow: function (r) {
        const active = Number(r.is_active) === 1;
        const badge = active ? '<span class="glx-badge glx-badge-success">Active</span>' : '<span class="glx-badge glx-badge-neutral">Inactive</span>';
        const toggleLabel = active ? 'Deactivate' : 'Activate';
        return '<tr>' +
            '<td class="fw-semibold">' + Glopixcel.escapeHtml(r.name) + '</td>' +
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
