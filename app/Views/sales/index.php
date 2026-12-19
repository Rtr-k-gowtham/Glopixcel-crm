<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Sales Orders &amp; Billing</h1>
        <p class="glx-page-subtitle">Track closed-won deals, advance payments, balance due, and invoices.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/quotations" class="btn btn-outline-secondary"><i data-lucide="file-spreadsheet"></i> Quotations</a>
        <a href="/invoices" class="btn btn-outline-secondary"><i data-lucide="file-text"></i> All Invoices</a>
        <a href="/deals" class="btn btn-outline-secondary"><i data-lucide="briefcase"></i> Deals Pipeline</a>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newSalesOrderModal"><i data-lucide="plus"></i> New Sales Order</button>
    </div>
</div>

<!-- KPI Summary -->
<div class="row g-2 mb-3">
    <div class="col-6 col-lg-3">
        <?= view('components/kpi_card', ['id' => 'soKpiTotal', 'label' => 'Total Sales Value', 'value' => crm_format_inr($kpis['total_value']), 'icon' => 'indian-rupee', 'iconBg' => '#F5EDFC', 'iconColor' => '#9224CC']) ?>
    </div>
    <div class="col-6 col-lg-3">
        <?= view('components/kpi_card', ['id' => 'soKpiPaid', 'label' => 'Amount Received', 'value' => crm_format_inr($kpis['total_paid']), 'icon' => 'check-circle-2', 'iconBg' => '#F0FDF4', 'iconColor' => '#16A34A']) ?>
    </div>
    <div class="col-6 col-lg-3">
        <?= view('components/kpi_card', ['id' => 'soKpiDue', 'label' => 'Balance Due', 'value' => crm_format_inr($kpis['total_due']), 'icon' => 'clock-4', 'iconBg' => '#FFFBEB', 'iconColor' => '#D97706']) ?>
    </div>
    <div class="col-6 col-lg-3">
        <?= view('components/kpi_card', ['id' => 'soKpiDone', 'label' => 'Completed Orders', 'value' => $kpis['completed'] . ' / ' . $kpis['total_orders'], 'icon' => 'award', 'iconBg' => '#EFF6FF', 'iconColor' => '#2563EB']) ?>
    </div>
</div>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Order Code</th>
                    <th>Company</th>
                    <th>Deal</th>
                    <th>PO Number</th>
                    <th>Final Value</th>
                    <th>Paid</th>
                    <th>Balance Due</th>
                    <th>Status</th>
                    <th>Invoice</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($orders === []): ?>
                    <tr><td colspan="10" class="text-center glx-helper-text py-4">No sales orders yet. Click <strong>+ New Sales Order</strong> above or mark a deal as Closed Won.</td></tr>
                <?php else: foreach ($orders as $o):
                    $stCls = $o['status'] === 'completed' ? 'glx-badge-success' : ($o['status'] === 'partially_paid' ? 'glx-badge-info' : ($o['status'] === 'cancelled' ? 'glx-badge-error' : 'glx-badge-warning'));
                ?>
                <tr>
                    <td><a href="/sales/view/<?= (int) $o['id'] ?>" class="fw-semibold"><?= esc($o['order_code']) ?></a></td>
                    <td><?= esc($o['company_name']) ?></td>
                    <td><?php if (! empty($o['deal_id'])): ?><a href="/deals/view/<?= (int) $o['deal_id'] ?>"><?= esc($o['deal_code'] ?? ('#' . $o['deal_id'])) ?></a><?php else: ?>-<?php endif; ?></td>
                    <td><?= esc($o['po_number'] ?: '-') ?></td>
                    <td class="fw-semibold"><?= esc(crm_format_inr($o['final_deal_value'])) ?></td>
                    <td class="text-success"><?= esc(crm_format_inr($o['advance_amount'])) ?></td>
                    <td class="text-danger fw-semibold"><?= esc(crm_format_inr($o['balance_due'])) ?></td>
                    <td><span class="glx-badge <?= $stCls ?>"><?= esc(strtoupper(str_replace('_', ' ', (string) $o['status']))) ?></span></td>
                    <td>
                        <?php if (! empty($o['invoice_id'])): ?>
                            <a href="/invoices/view/<?= (int) $o['invoice_id'] ?>" class="glx-badge glx-badge-primary"><?= esc($o['invoice_number']) ?></a>
                        <?php else: ?>
                            <span class="glx-helper-text">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="/sales/view/<?= (int) $o['id'] ?>" class="btn btn-outline-secondary btn-xs">Manage</a>
                        <button type="button" class="btn btn-outline-danger btn-xs" onclick="deleteSalesOrder(<?= (int) $o['id'] ?>)">Delete</button>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Sales Order Modal -->
<div class="modal fade" id="newSalesOrderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create Sales Order</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="newSalesOrderForm">
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label">Link Client (from Client Master)</label>
                            <select id="soClientSelect" class="form-select">
                                <option value="">-- Select Client --</option>
                                <?php foreach ($clients ?? [] as $cl): ?>
                                    <option value="<?= (int) $cl['id'] ?>"
                                        data-company="<?= esc($cl['company_name']) ?>"
                                        data-contact="<?= esc($cl['contact_person'] ?? '') ?>"
                                        data-phone="<?= esc($cl['phone_number'] ?? '') ?>"
                                        data-email="<?= esc($cl['email'] ?? '') ?>"
                                        data-lead="<?= (int) ($cl['source_lead_id'] ?? 0) ?>">
                                        <?= esc($cl['client_code'] . ' — ' . $cl['company_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Link Existing Lead (Optional)</label>
                            <select name="lead_id" id="soLeadSelect" class="form-select">
                                <option value="">-- Standalone / Walk-in Customer --</option>
                                <?php foreach ($leads ?? [] as $l): ?>
                                    <option value="<?= (int) $l['id'] ?>"
                                        data-company="<?= esc($l['company_name']) ?>"
                                        data-contact="<?= esc($l['contact_person'] ?? '') ?>"
                                        data-phone="<?= esc($l['phone_number'] ?? '') ?>"
                                        data-email="<?= esc($l['email'] ?? '') ?>"
                                        data-product="<?= (int) ($l['product_id'] ?? 0) ?>">
                                        <?= esc($l['lead_code'] . ' — ' . $l['company_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" name="company_name" id="soCompany" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contact Person</label>
                            <input type="text" name="contact_person" id="soContact" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone Number</label>
                            <input type="text" name="phone_number" id="soPhone" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email ID</label>
                            <input type="email" name="email" id="soEmail" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Product / Service</label>
                            <select name="product_id" id="soProduct" class="form-select">
                                <option value="">-- Select Product --</option>
                                <?php foreach ($products ?? [] as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>"><?= esc($p['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Order Value (₹) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="1" name="final_deal_value" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Advance Received (₹)</label>
                            <input type="number" step="0.01" min="0" name="advance_amount" class="form-control" value="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Payment Mode</label>
                            <select name="payment_mode" class="form-select">
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="UPI">UPI</option>
                                <option value="Cash">Cash</option>
                                <option value="Cheque">Cheque</option>
                                <option value="Card">Card</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">PO / Reference Number</label>
                            <input type="text" name="po_number" class="form-control" placeholder="e.g. PO-2026-101">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Order Date</label>
                            <input type="date" name="actual_close_date" class="form-control" value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Owner</label>
                            <select name="owner_id" class="form-select">
                                <?php $curUid = (int) auth('session')->id(); foreach ($users ?? [] as $u): ?>
                                    <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === $curUid ? 'selected' : '' ?>><?= esc($u['full_name'] ?: $u['username']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSaveSalesOrder">Create Sales Order</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.getElementById('soClientSelect')?.addEventListener('change', function () {
    const opt = this.options[this.selectedIndex];
    if (!opt || !opt.value) return;
    document.getElementById('soCompany').value = opt.dataset.company || '';
    document.getElementById('soContact').value = opt.dataset.contact || '';
    document.getElementById('soPhone').value   = opt.dataset.phone || '';
    document.getElementById('soEmail').value   = opt.dataset.email || '';
    if (opt.dataset.lead && opt.dataset.lead !== '0') {
        document.getElementById('soLeadSelect').value = opt.dataset.lead;
    }
});

function fillSoLead(opt) {
    if (!opt || !opt.value) return;
    document.getElementById('soCompany').value = opt.dataset.company || '';
    document.getElementById('soContact').value = opt.dataset.contact || '';
    document.getElementById('soPhone').value   = opt.dataset.phone || '';
    document.getElementById('soEmail').value   = opt.dataset.email || '';
    if (opt.dataset.product && opt.dataset.product !== '0') {
        if (window.jQuery) jQuery('#soProduct').val(opt.dataset.product).trigger('change');
        else document.getElementById('soProduct').value = opt.dataset.product;
    }
}
if (window.jQuery) {
    jQuery('#soLeadSelect').on('change', function () {
        fillSoLead(this.options[this.selectedIndex]);
    });
} else {
    document.getElementById('soLeadSelect')?.addEventListener('change', function () {
        fillSoLead(this.options[this.selectedIndex]);
    });
}

document.getElementById('newSalesOrderForm')?.addEventListener('submit', async function (e) {
    e.preventDefault();
    const btn = document.getElementById('btnSaveSalesOrder');
    btn.disabled = true;
    const data = Object.fromEntries(new FormData(this).entries());
    try {
        const json = await Glopixcel.callJson('/api/sales', {
            method: 'POST',
            body: data
        });
        if (!json.success) {
            alert(json.message || 'Failed to create Sales Order.');
            btn.disabled = false;
            return;
        }
        window.location.href = '/sales/view/' + json.data.order.id;
    } catch (err) {
        alert('Network error creating Sales Order.');
        btn.disabled = false;
    }
});

async function deleteSalesOrder(id) {
    if (!confirm('Delete this Sales Order and its payment history?')) return;
    const res = await Glopixcel.apiFetch('/api/sales/' + id, { method: 'DELETE' });
    if (res.ok && res.data?.success) {
        window.location.reload();
    } else {
        alert(res.data?.message || 'Failed to delete Sales Order.');
    }
}
</script>
<?= $this->endSection() ?>
