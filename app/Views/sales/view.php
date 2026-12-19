<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="glx-page-title"><?= esc($order['order_code']) ?> — <?= esc($order['company_name']) ?></h1>
            <span class="glx-badge glx-badge-primary"><?= esc(crm_format_inr($order['final_deal_value'])) ?></span>
            <span class="glx-badge <?= $order['status'] === 'completed' ? 'glx-badge-success' : 'glx-badge-warning' ?>"><?= esc(strtoupper(str_replace('_', ' ', (string) $order['status']))) ?></span>
        </div>
        <p class="glx-page-subtitle">
            Closed on <?= esc(crm_format_date($order['actual_close_date'])) ?>
            <?php if (! empty($order['deal_id'])): ?>
                &middot; Deal <a href="/deals/view/<?= (int) $order['deal_id'] ?>"><?= esc($order['deal_code'] ?? ('#' . $order['deal_id'])) ?></a>
            <?php endif; ?>
        </p>
    </div>

    <div class="d-flex gap-2 flex-wrap">
        <a href="/sales" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> All Sales</a>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#recordPaymentModal"><i data-lucide="indian-rupee"></i> Record Payment</button>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#genInvoiceModal"><i data-lucide="file-plus"></i> Generate Invoice</button>
        <button type="button" class="btn btn-outline-danger" id="btnDeleteSalesOrder"><i data-lucide="trash-2"></i> Delete Order</button>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <!-- Payment History -->
        <div class="glx-card mb-3">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Payment Collection History</h2>
                <span class="glx-badge glx-badge-neutral"><?= count($payments) ?> payment(s)</span>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Amount</th>
                            <th>Mode</th>
                            <th>Reference</th>
                            <th>Notes</th>
                            <th>Recorded By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($payments === []): ?>
                            <tr><td colspan="6" class="text-center glx-helper-text py-3">No additional payments recorded yet.</td></tr>
                        <?php else: foreach ($payments as $pm): ?>
                            <tr>
                                <td><?= esc(crm_format_date($pm['payment_date'])) ?></td>
                                <td class="fw-semibold text-success"><?= esc(crm_format_inr($pm['amount'])) ?></td>
                                <td><?= esc($pm['payment_mode']) ?></td>
                                <td><?= esc($pm['reference_no'] ?: '-') ?></td>
                                <td><?= esc($pm['notes'] ?: '-') ?></td>
                                <td><?= esc($pm['recorded_by_name'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Linked Invoices -->
        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Invoices</h2>
            </div>
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead>
                        <tr>
                            <th>Invoice #</th>
                            <th>Date</th>
                            <th>Grand Total</th>
                            <th>Paid</th>
                            <th>Balance</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($invoices === []): ?>
                            <tr><td colspan="7" class="text-center glx-helper-text py-3">No invoices generated yet. Click Generate Invoice above.</td></tr>
                        <?php else: foreach ($invoices as $inv): ?>
                            <tr>
                                <td><a href="/invoices/view/<?= (int) $inv['id'] ?>" class="fw-semibold"><?= esc($inv['invoice_number']) ?></a></td>
                                <td><?= esc(crm_format_date($inv['invoice_date'])) ?></td>
                                <td class="fw-semibold"><?= esc(crm_format_inr($inv['grand_total'])) ?></td>
                                <td class="text-success"><?= esc(crm_format_inr($inv['amount_paid'])) ?></td>
                                <td class="text-danger"><?= esc(crm_format_inr($inv['balance_due'])) ?></td>
                                <td><span class="glx-badge glx-badge-info"><?= esc($inv['status']) ?></span></td>
                                <td class="text-end text-nowrap">
                                    <a href="/invoices/view/<?= (int) $inv['id'] ?>" class="btn btn-outline-secondary btn-xs">View</a>
                                    <a href="/invoices/pdf/<?= (int) $inv['id'] ?>" class="btn btn-primary btn-xs">PDF</a>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="glx-card">
            <div class="glx-card-header"><h2 class="glx-section-title">Order Summary</h2></div>
            <div class="glx-card-body">
                <div class="glx-kv-row"><span class="glx-kv-label">Company</span><span class="glx-kv-value"><?= esc($order['company_name']) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Contact</span><span class="glx-kv-value"><?= esc($order['contact_person'] ?: '-') ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Phone</span><span class="glx-kv-value"><?= esc($order['phone_number'] ?: '-') ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">PO Number</span><span class="glx-kv-value"><?= esc($order['po_number'] ?: '-') ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Final Value</span><span class="glx-kv-value fw-bold"><?= esc(crm_format_inr($order['final_deal_value'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Total Received</span><span class="glx-kv-value text-success fw-semibold"><?= esc(crm_format_inr($order['advance_amount'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Balance Due</span><span class="glx-kv-value text-danger fw-bold"><?= esc(crm_format_inr($order['balance_due'])) ?></span></div>
                <div class="mt-3">
                    <label class="form-label">Update Order Status</label>
                    <select id="soStatusSelect" class="form-select form-select-sm">
                        <?php foreach (['pending_billing' => 'Pending Billing', 'in_progress' => 'In Progress', 'partially_paid' => 'Partially Paid', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $k => $lbl): ?>
                            <option value="<?= esc($k) ?>" <?= $order['status'] === $k ? 'selected' : '' ?>><?= esc($lbl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Record Payment Modal -->
<div class="modal fade glx-modal-compact" id="recordPaymentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Record Payment</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form id="recordPaymentForm">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Amount (&#8377;) <span class="text-danger">*</span></label>
                        <input type="number" name="amount" class="form-control" step="0.01" min="0.01" value="<?= esc((string) $order['balance_due']) ?>" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Payment Date</label>
                            <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Mode</label>
                            <select name="payment_mode" class="form-select">
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="UPI">UPI</option>
                                <option value="NEFT/RTGS">NEFT/RTGS</option>
                                <option value="Cheque">Cheque</option>
                                <option value="Cash">Cash</option>
                                <option value="Card">Card</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">UTR / Reference No.</label>
                        <input type="text" name="reference_no" class="form-control" placeholder="Transaction ID">
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Notes</label>
                        <input type="text" name="notes" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Generate Invoice Modal -->
<div class="modal fade glx-modal-compact" id="genInvoiceModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Generate Invoice</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form id="genInvoiceForm">
                <div class="modal-body">
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Invoice Date</label>
                            <input type="date" name="invoice_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Due Date</label>
                            <input type="date" name="due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+15 days')) ?>">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Customer GSTIN (Optional)</label>
                        <input type="text" name="gstin" class="form-control" placeholder="e.g. 33AABCG1234F1Z5">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Billing Address</label>
                        <textarea name="billing_address" class="form-control" style="min-height:60px;" placeholder="Street, City, State, PIN"></textarea>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Terms &amp; Conditions</label>
                        <input type="text" name="terms" class="form-control" value="Payment due within 15 days from invoice date.">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Generate Invoice</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    const orderId = <?= (int) $order['id'] ?>;

    document.getElementById('soStatusSelect').addEventListener('change', async function () {
        const res = await Glopixcel.apiFetch('/api/sales/' + orderId + '/status', {
            method: 'POST',
            body: JSON.stringify({ status: this.value })
        });
        if (res.ok && res.data?.success) Glopixcel.toast(res.data.message, 'success');
        else Glopixcel.toast(res.data?.message || 'Update failed', 'error');
    });

    document.getElementById('recordPaymentForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(this).entries());
        const res = await Glopixcel.apiFetch('/api/sales/' + orderId + '/payments', {
            method: 'POST',
            body: JSON.stringify(payload)
        });
        if (res.ok && res.data?.success) {
            Glopixcel.toast(res.data.message, 'success');
            window.location.reload();
        } else {
            Glopixcel.toast(res.data?.message || 'Failed to record payment', 'error');
        }
    });

    document.getElementById('genInvoiceForm').addEventListener('submit', async function (e) {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(this).entries());
        const res = await Glopixcel.apiFetch('/api/sales/' + orderId + '/invoice', {
            method: 'POST',
            body: JSON.stringify(payload)
        });
        if (res.ok && res.data?.success && res.data.data?.invoice?.id) {
            window.location.href = '/invoices/view/' + res.data.data.invoice.id;
        } else {
            Glopixcel.toast(res.data?.message || 'Failed to generate invoice', 'error');
        }
    });

    document.getElementById('btnDeleteSalesOrder')?.addEventListener('click', async function () {
        if (!confirm('Delete this Sales Order and its payment history?')) return;
        const res = await Glopixcel.apiFetch('/api/sales/' + orderId, { method: 'DELETE' });
        if (res.ok && res.data?.success) {
            window.location.href = '/sales';
        } else {
            Glopixcel.toast(res.data?.message || 'Failed to delete Sales Order', 'error');
        }
    });
})();
</script>
<?= $this->endSection() ?>
