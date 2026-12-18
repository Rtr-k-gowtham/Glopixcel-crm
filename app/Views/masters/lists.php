<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">List Master</h1>
        <p class="glx-page-subtitle">Manage all CRM &amp; Sales dropdown lists — Lead Types, Volumes, Products, and States/Districts — in one place.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/sales" class="btn btn-outline-secondary"><i data-lucide="shopping-bag"></i> Sales Orders</a>
    </div>
</div>

<ul class="nav nav-tabs mb-3" id="listMasterTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabLmLeadTypes" type="button">Lead Types</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLmVolumes" type="button">Volumes</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLmProducts" type="button">Products</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLmLocations" type="button">States &amp; Districts (<?= count($districts) ?>)</button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLmClients" type="button">Clients (<?= count($clients ?? []) ?>)</button>
    </li>
</ul>

<div class="tab-content">
    <!-- Lead Types -->
    <div class="tab-pane fade show active" id="tabLmLeadTypes">
        <div class="glx-card">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h6 class="mb-0 fw-semibold">Lead Types</h6>
                <button type="button" class="btn btn-primary btn-sm" onclick="openLmModal('lead_type')"><i data-lucide="plus"></i> Add Lead Type</button>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead><tr><th>Name</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody id="lmLeadTypesBody"><tr><td colspan="3" class="text-center glx-helper-text py-3">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Volumes -->
    <div class="tab-pane fade" id="tabLmVolumes">
        <div class="glx-card">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h6 class="mb-0 fw-semibold">Volumes</h6>
                <button type="button" class="btn btn-primary btn-sm" onclick="openLmModal('volume')"><i data-lucide="plus"></i> Add Volume</button>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead><tr><th>Name</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody id="lmVolumesBody"><tr><td colspan="3" class="text-center glx-helper-text py-3">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Products -->
    <div class="tab-pane fade" id="tabLmProducts">
        <div class="glx-card">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h6 class="mb-0 fw-semibold">Products</h6>
                <button type="button" class="btn btn-primary btn-sm" onclick="openLmModal('product')"><i data-lucide="plus"></i> Add Product</button>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead><tr><th>Code</th><th>Name</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                    <tbody id="lmProductsBody"><tr><td colspan="4" class="text-center glx-helper-text py-3">Loading...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- States & Districts -->
    <div class="tab-pane fade" id="tabLmLocations">
        <div class="glx-card">
            <div class="row g-2 mb-3 align-items-center">
                <div class="col-md-4">
                    <select id="lmStateFilter" class="form-select form-select-sm">
                        <option value="">All States (<?= count($states) ?>)</option>
                        <?php foreach ($states as $s): ?>
                            <option value="<?= (int) $s['id'] ?>"><?= esc($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <input type="text" id="lmDistSearch" class="form-control form-control-sm" placeholder="Search district...">
                </div>
            </div>
            <div class="glx-table-wrap" style="max-height:460px;overflow:auto;">
                <table class="table table-sm table-hover align-middle">
                    <thead><tr><th>State / UT</th><th>District</th></tr></thead>
                    <tbody id="lmDistBody">
                        <?php foreach ($districts as $d): ?>
                            <tr data-state="<?= (int) $d['state_id'] ?>" data-name="<?= esc(strtolower((string) $d['name'])) ?>">
                                <td><?= esc($d['state_name']) ?></td>
                                <td><?= esc($d['name']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Clients -->
    <div class="tab-pane fade" id="tabLmClients">
        <div class="glx-card">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <h6 class="mb-0 fw-semibold">Clients Master</h6>
                    <input type="text" id="lmClientSearch" class="form-control form-control-sm" style="width:220px;" placeholder="Filter clients...">
                </div>
                <a href="/clients" class="btn btn-primary btn-sm"><i data-lucide="external-link"></i> Manage Clients</a>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead><tr><th>Code</th><th>Company</th><th>Contact</th><th>Location</th><th>GSTIN</th><th>Status</th><th class="text-end">View</th></tr></thead>
                    <tbody id="lmClientsBody">
                        <?php if (empty($clients)): ?>
                            <tr><td colspan="7" class="text-center glx-helper-text py-3">No clients yet. <a href="/clients">Add a Client in Client Master</a>.</td></tr>
                        <?php else: foreach ($clients as $cl): ?>
                            <tr data-cl-q="<?= esc(strtolower(trim(($cl['client_code'] ?? '') . ' ' . ($cl['company_name'] ?? '') . ' ' . ($cl['contact_person'] ?? '') . ' ' . ($cl['phone_number'] ?? '') . ' ' . ($cl['gstin'] ?? '')))) ?>">
                                <td class="fw-semibold"><a href="/clients/view/<?= (int) $cl['id'] ?>"><?= esc($cl['client_code']) ?></a></td>
                                <td><strong><?= esc($cl['company_name']) ?></strong><?php if (! empty($cl['industry'])): ?><div class="glx-helper-text"><?= esc($cl['industry']) ?></div><?php endif; ?></td>
                                <td><?= esc($cl['contact_person'] ?: '-') ?><?php if (! empty($cl['phone_number'])): ?><div class="glx-helper-text"><?= esc($cl['phone_number']) ?></div><?php endif; ?></td>
                                <td><?= esc(trim(($cl['district_name'] ?? '') . (! empty($cl['state_name']) ? ', ' . $cl['state_name'] : ''), ', ') ?: '-') ?></td>
                                <td><?= esc($cl['gstin'] ?: '-') ?></td>
                                <td><span class="glx-badge <?= ($cl['status'] ?? 'Active') === 'Active' ? 'glx-badge-success' : 'glx-badge-neutral' ?>"><?= esc($cl['status'] ?? 'Active') ?></span></td>
                                <td class="text-end"><a href="/clients/view/<?= (int) $cl['id'] ?>" class="btn btn-outline-secondary btn-xs">Open</a></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal fade" id="lmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="lmModalTitle">Add Item</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="lmForm">
                <input type="hidden" id="lmKind">
                <input type="hidden" id="lmId">
                <div class="modal-body">
                    <div class="mb-2 d-none" id="lmCodeWrap">
                        <label class="form-label">Product Code <span class="text-danger">*</span></label>
                        <input type="text" id="lmCode" class="form-control" placeholder="e.g. PRD-002">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Name <span class="text-danger">*</span></label>
                        <input type="text" id="lmName" class="form-control" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Description</label>
                        <input type="text" id="lmDesc" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="lmSaveBtn">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const LM_API = {
    lead_type: '/api/masters/lead-types',
    volume: '/api/masters/volumes',
    product: '/api/masters/products'
};
let lmCache = { lead_type: [], volume: [], product: [] };

async function loadLm(kind, tbodyId, cols) {
    const res = await fetch(LM_API[kind]);
    const json = await res.json();
    const rows = json.data || [];
    lmCache[kind] = rows;
    const tb = document.getElementById(tbodyId);
    if (!rows.length) {
        tb.innerHTML = `<tr><td colspan="${cols}" class="text-center glx-helper-text py-3">No items yet.</td></tr>`;
        return;
    }
    tb.innerHTML = rows.map(r => {
        const badge = Number(r.is_active) === 1
            ? '<span class="glx-badge glx-badge-success">Active</span>'
            : '<span class="glx-badge glx-badge-neutral">Inactive</span>';
        const codeTd = kind === 'product' ? `<td class="fw-semibold">${escHtml(r.product_code || '')}</td>` : '';
        return `<tr>
            ${codeTd}
            <td><strong>${escHtml(r.name)}</strong>${r.description ? `<div class="glx-helper-text">${escHtml(r.description)}</div>` : ''}</td>
            <td>${badge}</td>
            <td class="text-end text-nowrap">
                <button type="button" class="btn btn-outline-secondary btn-xs" onclick="openLmModal('${kind}', ${r.id})">Edit</button>
                <button type="button" class="btn btn-outline-danger btn-xs" onclick="deleteLm('${kind}', ${r.id})">Delete</button>
            </td>
        </tr>`;
    }).join('');
}

function escHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function openLmModal(kind, id = null) {
    document.getElementById('lmKind').value = kind;
    document.getElementById('lmId').value = id || '';
    document.getElementById('lmCodeWrap').classList.toggle('d-none', kind !== 'product');
    document.getElementById('lmCode').required = (kind === 'product');

    const row = id ? (lmCache[kind] || []).find(x => Number(x.id) === Number(id)) : null;
    document.getElementById('lmModalTitle').textContent = (row ? 'Edit ' : 'Add ') + (kind === 'lead_type' ? 'Lead Type' : kind === 'volume' ? 'Volume' : 'Product');
    document.getElementById('lmCode').value = row?.product_code || '';
    document.getElementById('lmName').value = row?.name || '';
    document.getElementById('lmDesc').value = row?.description || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('lmModal')).show();
}

document.getElementById('lmForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const kind = document.getElementById('lmKind').value;
    const id = document.getElementById('lmId').value;
    const payload = {
        name: document.getElementById('lmName').value.trim(),
        description: document.getElementById('lmDesc').value.trim()
    };
    if (kind === 'product') {
        payload.product_code = document.getElementById('lmCode').value.trim();
    }
    const url = id ? `${LM_API[kind]}/${id}` : LM_API[kind];
    const method = id ? 'PUT' : 'POST';
    const json = await Glopixcel.callJson(url, {
        method,
        body: payload
    });
    if (!json.success) {
        alert(json.message || 'Save failed.');
        return;
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById('lmModal')).hide();
    refreshAllLm();
});

async function deleteLm(kind, id) {
    if (!confirm('Delete this item?')) return;
    const json = await Glopixcel.callJson(`${LM_API[kind]}/${id}`, { method: 'DELETE' });
    if (!json.success) {
        alert(json.message || 'Cannot delete item (may be in use).');
        return;
    }
    refreshAllLm();
}

function refreshAllLm() {
    loadLm('lead_type', 'lmLeadTypesBody', 3);
    loadLm('volume', 'lmVolumesBody', 3);
    loadLm('product', 'lmProductsBody', 4);
}

function filterDistricts() {
    const sid = document.getElementById('lmStateFilter').value;
    const q = document.getElementById('lmDistSearch').value.trim().toLowerCase();
    document.querySelectorAll('#lmDistBody tr').forEach(tr => {
        const okState = !sid || tr.dataset.state === sid;
        const okName  = !q || tr.dataset.name.includes(q);
        tr.style.display = (okState && okName) ? '' : 'none';
    });
}
document.getElementById('lmStateFilter').addEventListener('change', filterDistricts);
document.getElementById('lmDistSearch').addEventListener('input', filterDistricts);
document.getElementById('lmClientSearch')?.addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('#lmClientsBody tr[data-cl-q]').forEach(tr => {
        tr.style.display = (!q || tr.dataset.clQ.includes(q)) ? '' : 'none';
    });
});

refreshAllLm();
</script>
<?= $this->endSection() ?>
