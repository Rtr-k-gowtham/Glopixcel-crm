<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Invoices</h1>
        <p class="glx-page-subtitle">Manage customer tax invoices, print templates, and download PDFs.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="/sales" class="btn btn-outline-secondary"><i data-lucide="shopping-bag"></i> Sales Orders</a>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newInvoiceModal"><i data-lucide="plus"></i> New Invoice</button>
    </div>
</div>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Invoice #</th>
                    <th>Company</th>
                    <th>Sales Order</th>
                    <th>Invoice Date</th>
                    <th>Due Date</th>
                    <th>Grand Total</th>
                    <th>Balance Due</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($invoices === []): ?>
                    <tr><td colspan="9" class="text-center glx-helper-text py-4">No invoices generated yet.</td></tr>
                <?php else: foreach ($invoices as $inv): ?>
                    <tr>
                        <td><a href="/invoices/view/<?= (int) $inv['id'] ?>" class="fw-semibold"><?= esc($inv['invoice_number']) ?></a></td>
                        <td><?= esc($inv['company_name']) ?></td>
                        <td><?php if (! empty($inv['sales_order_id'])): ?><a href="/sales/view/<?= (int) $inv['sales_order_id'] ?>"><?= esc($inv['order_code'] ?? '-') ?></a><?php else: ?>-<?php endif; ?></td>
                        <td><?= esc(crm_format_date($inv['invoice_date'])) ?></td>
                        <td><?= esc(crm_format_date($inv['due_date'])) ?></td>
                        <td class="fw-semibold"><?= esc(crm_format_inr($inv['grand_total'])) ?></td>
                        <td class="text-danger fw-semibold"><?= esc(crm_format_inr($inv['balance_due'])) ?></td>
                        <td><span class="glx-badge <?= $inv['status'] === 'Paid' ? 'glx-badge-success' : 'glx-badge-info' ?>"><?= esc($inv['status']) ?></span></td>
                        <td class="text-end text-nowrap">
                            <a href="/invoices/view/<?= (int) $inv['id'] ?>" class="btn btn-outline-secondary btn-xs">View</a>
                            <a href="/invoices/pdf/<?= (int) $inv['id'] ?>" class="btn btn-primary btn-xs">PDF</a>
                            <button type="button" class="btn btn-outline-danger btn-xs" onclick="deleteInvoice(<?= (int) $inv['id'] ?>)">Delete</button>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- New Standalone Invoice Modal -->
<div class="modal fade" id="newInvoiceModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Create New Invoice</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form id="newInvoiceForm">
                <div class="modal-body">
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" name="company_name" class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Contact Person</label>
                            <input type="text" name="contact_person" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone_number" class="form-control">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label">Invoice Date</label>
                            <input type="date" name="invoice_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Due Date</label>
                            <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+15 days')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Customer GSTIN</label>
                            <input type="text" name="gstin" class="form-control">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Billing Address</label>
                        <input type="text" name="billing_address" class="form-control">
                    </div>
                    <div class="p-2 border rounded bg-light-subtle mb-2">
                        <div class="fw-semibold mb-1" style="font-size:12px;">Line Item</div>
                        <div class="row g-2">
                            <div class="col-md-5"><input type="text" id="niItemName" class="form-control form-control-sm" placeholder="Item / Service Name" required></div>
                            <div class="col-4 col-md-2"><input type="number" id="niQty" class="form-control form-control-sm" value="1" min="1" placeholder="Qty"></div>
                            <div class="col-4 col-md-3"><input type="number" id="niPrice" class="form-control form-control-sm" value="0" min="0" step="0.01" placeholder="Unit Price"></div>
                            <div class="col-4 col-md-2"><input type="number" id="niGst" class="form-control form-control-sm" value="18" min="0" max="100" placeholder="GST %"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Invoice</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.getElementById('newInvoiceForm')?.addEventListener('submit', async function (e) {
    e.preventDefault();
    const payload = Object.fromEntries(new FormData(this).entries());
    payload.items = [{
        item_name: document.getElementById('niItemName').value,
        quantity: Number(document.getElementById('niQty').value || 1),
        unit_price: Number(document.getElementById('niPrice').value || 0),
        discount_percent: 0,
        gst_percent: Number(document.getElementById('niGst').value || 18)
    }];
    const res = await Glopixcel.apiFetch('/api/invoices', { method: 'POST', body: JSON.stringify(payload) });
    if (res.ok && res.data?.success && res.data.data?.invoice?.id) {
        window.location.href = '/invoices/view/' + res.data.data.invoice.id;
    } else {
        Glopixcel.toast(res.data?.message || 'Unable to create invoice', 'error');
    }
});

async function deleteInvoice(id) {
    if (!confirm('Delete this Invoice permanently?')) return;
    const res = await Glopixcel.apiFetch('/api/invoices/' + id, { method: 'DELETE' });
    if (res.ok && res.data?.success) {
        window.location.reload();
    } else {
        Glopixcel.toast(res.data?.message || 'Failed to delete invoice', 'error');
    }
}
</script>
<?= $this->endSection() ?>
