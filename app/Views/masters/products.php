<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= view('components/page_header', [
    'pageTitle'     => 'Product Master',
    'pageSubtitle'  => 'Manage product catalog codes and offerings available for leads.',
    'headerActions' => '<button type="button" class="btn btn-primary" id="btnAddMaster"><i data-lucide="plus"></i> Add Product</button>',
]) ?>

<div class="glx-card">
    <div class="glx-filter-bar d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <input type="text" id="masterSearch" class="form-control" style="width:240px;" placeholder="Search code or product...">
            <select id="masterStatusFilter" class="form-select" style="width:140px;">
                <option value="">All Statuses</option>
                <option value="1">Active</option>
                <option value="0">Inactive</option>
            </select>
        </div>
        <span class="glx-helper-text">Only active products appear in New Lead dropdowns.</span>
    </div>
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Product Code</th>
                    <th>Product Name</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="productsTbody">
                <tr><td colspan="5" class="text-center glx-helper-text py-4">Loading...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade glx-modal-compact" id="productModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="productModalTitle">Add Product</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="productForm">
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <div class="mb-2">
                        <label class="form-label">Product Code <span class="text-danger">*</span></label>
                        <input type="text" name="product_code" class="form-control" placeholder="e.g. GLX-CRM" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Product Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" placeholder="e.g. Glopixcel Enterprise CRM" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" style="min-height:64px;" placeholder="Product summary"></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" id="prodActive" checked>
                        <label class="form-check-label" for="prodActive" style="font-size:12.5px;">Active</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveMaster">Save Product</button>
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
    apiUrl: '/api/masters/products',
    tbodyId: 'productsTbody',
    modalId: 'productModal',
    modalTitleId: 'productModalTitle',
    formId: 'productForm',
    addTitle: 'Add Product',
    editTitle: 'Edit Product',
    colCount: 5,
    fillForm: function (form, item) {
        form.querySelector('[name="id"]').value = item.id;
        form.querySelector('[name="product_code"]').value = item.product_code;
        form.querySelector('[name="name"]').value = item.name;
        form.querySelector('[name="description"]').value = item.description || '';
        form.querySelector('[name="is_active"]').checked = Number(item.is_active) === 1;
    },
    renderRow: function (r) {
        const active = Number(r.is_active) === 1;
        const badge = active ? '<span class="glx-badge glx-badge-success">Active</span>' : '<span class="glx-badge glx-badge-neutral">Inactive</span>';
        const toggleLabel = active ? 'Deactivate' : 'Activate';
        return '<tr>' +
            '<td><code class="fw-semibold" style="color:var(--glx-primary);">' + Glopixcel.escapeHtml(r.product_code) + '</code></td>' +
            '<td class="fw-semibold">' + Glopixcel.escapeHtml(r.name) + '</td>' +
            '<td>' + Glopixcel.escapeHtml(r.description || '-') + '</td>' +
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
