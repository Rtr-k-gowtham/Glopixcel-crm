<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Client Master</h1>
        <p class="glx-page-subtitle">Manage active clients converted from Leads/Deals or added directly, and link them to Projects.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/projects" class="btn btn-outline-secondary"><i data-lucide="folder-kanban"></i> Projects</a>
        <button type="button" class="btn btn-primary" onclick="openClientModal()"><i data-lucide="plus"></i> New Client</button>
    </div>
</div>

<!-- KPI Summary -->
<div class="row g-2 mb-3">
    <div class="col-4">
        <?= view('components/kpi_card', ['id' => 'clKpiTotal', 'label' => 'Total Clients', 'value' => $kpis['total'], 'icon' => 'building-2', 'iconBg' => '#F5EDFC', 'iconColor' => '#9224CC']) ?>
    </div>
    <div class="col-4">
        <?= view('components/kpi_card', ['id' => 'clKpiActive', 'label' => 'Active Clients', 'value' => $kpis['active'], 'icon' => 'check-circle-2', 'iconBg' => '#F0FDF4', 'iconColor' => '#16A34A']) ?>
    </div>
    <div class="col-4">
        <?= view('components/kpi_card', ['id' => 'clKpiProj', 'label' => 'Linked Projects', 'value' => $kpis['projects'], 'icon' => 'folder-kanban', 'iconBg' => '#EFF6FF', 'iconColor' => '#2563EB']) ?>
    </div>
</div>

<!-- Filters -->
<form method="get" action="/clients" class="glx-card mb-3">
    <div class="row g-2 align-items-center">
        <div class="col-md-5">
            <input type="text" name="search" class="form-control form-control-sm" value="<?= esc($filters['search'] ?? '') ?>" placeholder="Search client code, company, contact, phone, GSTIN...">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="">All Statuses</option>
                <option value="Active" <?= ($filters['status'] ?? '') === 'Active' ? 'selected' : '' ?>>Active</option>
                <option value="Inactive" <?= ($filters['status'] ?? '') === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="/clients" class="btn btn-outline-secondary btn-sm">Clear</a>
        </div>
    </div>
</form>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Client Code</th>
                    <th>Company Name</th>
                    <th>Contact</th>
                    <th>Location</th>
                    <th>GSTIN</th>
                    <th>Projects</th>
                    <th>Owner</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($clients === []): ?>
                    <tr><td colspan="9" class="text-center glx-helper-text py-4">No clients yet. Click <strong>+ New Client</strong> or convert any Lead / Deal into a Client.</td></tr>
                <?php else: foreach ($clients as $c): ?>
                <tr>
                    <td><a href="/clients/view/<?= (int) $c['id'] ?>" class="fw-semibold"><?= esc($c['client_code']) ?></a></td>
                    <td>
                        <a href="/clients/view/<?= (int) $c['id'] ?>" class="fw-medium text-decoration-none" style="color:var(--glx-text);"><?= esc($c['company_name']) ?></a>
                        <?php if (! empty($c['industry'])): ?><div class="glx-helper-text"><?= esc($c['industry']) ?></div><?php endif; ?>
                    </td>
                    <td>
                        <div><?= esc($c['contact_person'] ?: '-') ?></div>
                        <?php if (! empty($c['phone_number'])): ?><div class="glx-helper-text"><?= esc($c['phone_number']) ?></div><?php endif; ?>
                    </td>
                    <td><?= esc(trim(($c['district_name'] ?? '') . (! empty($c['state_name']) ? ', ' . $c['state_name'] : ''), ', ') ?: '-') ?></td>
                    <td><?= esc($c['gstin'] ?: '-') ?></td>
                    <td><span class="glx-badge glx-badge-info"><?= (int) ($c['project_count'] ?? 0) ?></span></td>
                    <td><?= esc($c['owner_name'] ?: '-') ?></td>
                    <td>
                        <span class="glx-badge <?= ($c['status'] ?? 'Active') === 'Active' ? 'glx-badge-success' : 'glx-badge-neutral' ?>">
                            <?= esc($c['status'] ?? 'Active') ?>
                        </span>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="/clients/view/<?= (int) $c['id'] ?>" class="btn btn-outline-secondary btn-xs">View</a>
                        <button type="button" class="btn btn-outline-secondary btn-xs" onclick='openClientModal(<?= json_encode($c, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>Edit</button>
                        <button type="button" class="btn btn-outline-danger btn-xs" onclick="deleteClient(<?= (int) $c['id'] ?>)">Delete</button>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Client Modal -->
<div class="modal fade" id="clientModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form class="modal-content" id="clientForm">
            <input type="hidden" name="id" id="clId">
            <div class="modal-header">
                <h5 class="modal-title" id="clientModalTitle">Add Client</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label">Company Name <span class="text-danger">*</span></label>
                        <input type="text" name="company_name" id="clCompany" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" id="clContact" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Phone Number</label>
                        <input type="text" name="phone_number" id="clPhone" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email ID</label>
                        <input type="email" name="email" id="clEmail" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">GSTIN</label>
                        <input type="text" name="gstin" id="clGstin" class="form-control" placeholder="e.g. 33AABCG1234F1Z5">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Industry</label>
                        <input type="text" name="industry" id="clIndustry" class="form-control" placeholder="e.g. Construction / ERP">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">State</label>
                        <select name="state_id" id="clState" class="form-select">
                            <option value="">-- Select State --</option>
                            <?php foreach ($states as $s): ?>
                                <option value="<?= (int) $s['id'] ?>"><?= esc($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">District</label>
                        <select name="district_id" id="clDistrict" class="form-select">
                            <option value="">-- Select District --</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Owner</label>
                        <select name="owner_id" id="clOwner" class="form-select">
                            <?php $uid = (int) auth('session')->id(); foreach ($users as $u): ?>
                                <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === $uid ? 'selected' : '' ?>><?= esc($u['full_name'] ?: $u['username']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Billing Address</label>
                        <input type="text" name="billing_address" id="clAddress" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Status</label>
                        <select name="status" id="clStatus" class="form-select">
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" id="clNotes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="btnSaveClient">Save Client</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
function openClientModal(row = null) {
    document.getElementById('clientModalTitle').textContent = row ? ('Edit Client — ' + row.client_code) : 'Add Client';
    document.getElementById('clId').value       = row?.id || '';
    document.getElementById('clCompany').value  = row?.company_name || '';
    document.getElementById('clContact').value  = row?.contact_person || '';
    document.getElementById('clPhone').value    = row?.phone_number || '';
    document.getElementById('clEmail').value    = row?.email || '';
    document.getElementById('clGstin').value    = row?.gstin || '';
    document.getElementById('clIndustry').value = row?.industry || '';
    document.getElementById('clState').value    = row?.state_id || '';
    if (window.Glopixcel?.loadDistricts) {
        Glopixcel.loadDistricts(row?.state_id || '', document.getElementById('clDistrict'), row?.district_id || '');
    }
    document.getElementById('clOwner').value    = row?.owner_id || '<?= (int) auth('session')->id() ?>';
    document.getElementById('clAddress').value  = row?.billing_address || '';
    document.getElementById('clStatus').value   = row?.status || 'Active';
    document.getElementById('clNotes').value    = row?.notes || '';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('clientModal')).show();
}

document.getElementById('clState')?.addEventListener('change', function () {
    if (window.Glopixcel?.loadDistricts) {
        Glopixcel.loadDistricts(this.value, document.getElementById('clDistrict'));
    }
});

document.getElementById('clientForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const btn = document.getElementById('btnSaveClient');
    btn.disabled = true;
    const data = Object.fromEntries(new FormData(this).entries());
    const id = data.id;
    const url = id ? ('/api/clients/' + id) : '/api/clients';
    const method = id ? 'PUT' : 'POST';
    try {
        const json = await Glopixcel.callJson(url, {
            method,
            body: data
        });
        if (!json.success) {
            Glopixcel.toast(json.message || 'Save failed.', 'error');
            btn.disabled = false;
            return;
        }
        Glopixcel.toast(json.message || 'Client saved.', 'success');
        setTimeout(() => window.location.reload(), 300);
    } catch (err) {
        Glopixcel.toast('Network error saving client.', 'error');
        btn.disabled = false;
    }
});

async function deleteClient(id) {
    if (!confirm('Delete this client?')) return;
    const json = await Glopixcel.callJson('/api/clients/' + id, { method: 'DELETE' });
    if (!json.success) {
        Glopixcel.toast(json.message || 'Failed to delete client.', 'error');
        return;
    }
    Glopixcel.toast('Client deleted.', 'success');
    setTimeout(() => window.location.reload(), 300);
}
</script>
<?= $this->endSection() ?>
