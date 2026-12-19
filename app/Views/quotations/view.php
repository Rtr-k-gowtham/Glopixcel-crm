<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
.glx-quote-sheet {
    font-family: 'Lexend', -apple-system, BlinkMacSystemFont, sans-serif;
    max-width: 880px;
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
}
.glx-qt-accent { height: 6px; background: linear-gradient(90deg, #9224CC 0%, #6D28D9 100%); }
.glx-qt-box { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; padding: 14px 16px; }
.glx-qt-label { font-size: 10.5px; font-weight: 600; letter-spacing: 0.08em; text-transform: uppercase; color: #64748B; margin-bottom: 4px; }
.glx-qt-table th { background: #F5EDFC !important; color: #4C1D95 !important; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; border-color: #E9D5FF !important; }
.glx-qt-table td { font-size: 12.5px; border-color: #E2E8F0 !important; padding: 10px 12px; }
@media print {
    .glx-quote-sheet { box-shadow: none !important; border: none !important; max-width: 100% !important; }
}
</style>

<div class="glx-page-header no-print">
    <div>
        <h1 class="glx-page-title">Quotation <?= esc($quotation['quotation_number']) ?></h1>
        <p class="glx-page-subtitle">Send to customer, print/download PDF, or convert to Sales Order / Invoice.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/quotations" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> All Quotations</a>
        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editQuotationModal"><i data-lucide="pencil"></i> Edit Quotation</button>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i data-lucide="printer"></i> Print</button>
        <a href="/quotations/pdf/<?= (int) $quotation['id'] ?>" class="btn btn-outline-primary"><i data-lucide="download"></i> Download PDF</a>
        <?php if (empty($quotation['sales_order_id'])): ?>
            <button type="button" class="btn btn-success" id="btnQtToOrder"><i data-lucide="shopping-bag"></i> Convert to Sales Order</button>
        <?php else: ?>
            <a href="/sales/view/<?= (int) $quotation['sales_order_id'] ?>" class="btn btn-success"><i data-lucide="shopping-bag"></i> View Sales Order (<?= esc($quotation['order_code']) ?>)</a>
        <?php endif; ?>
        <?php if (empty($quotation['converted_invoice_id'])): ?>
            <button type="button" class="btn btn-primary" id="btnQtToInvoice"><i data-lucide="file-text"></i> Convert to Invoice</button>
        <?php else: ?>
            <a href="/invoices/view/<?= (int) $quotation['converted_invoice_id'] ?>" class="btn btn-primary"><i data-lucide="file-text"></i> View Invoice (<?= esc($quotation['invoice_number']) ?>)</a>
        <?php endif; ?>
    </div>
</div>

<!-- Status Bar -->
<div class="glx-card mb-3 no-print">
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="glx-helper-text fw-semibold">Quotation Status:</span>
            <span class="glx-badge glx-badge-primary"><?= esc(strtoupper((string) $quotation['status'])) ?></span>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php foreach (['Draft', 'Sent', 'Accepted', 'Rejected'] as $st): ?>
                <button type="button" class="btn btn-xs <?= $quotation['status'] === $st ? 'btn-primary' : 'btn-outline-secondary' ?> btn-qt-status" data-status="<?= $st ?>"><?= $st ?></button>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="glx-quote-sheet mx-auto">
    <div class="glx-qt-accent"></div>
    <div class="p-4 p-md-5">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 pb-4 border-bottom">
            <div>
                <img src="/assets/images/glopixcel-logo-wordmark.png" alt="<?= esc($companyName) ?>" style="height:36px;margin-bottom:10px;">
                <div class="fw-bold" style="font-size:15.5px;color:#0F172A;"><?= esc($companyName) ?></div>
                <div style="font-size:12px;color:#64748B;">Enterprise Software &amp; CRM Solutions</div>
            </div>
            <div class="text-md-end">
                <div class="fw-bold mb-1" style="font-size:24px;letter-spacing:0.04em;color:#9224CC;">QUOTATION</div>
                <div style="font-size:13px;color:#0F172A;"><strong>Quote #:</strong> <?= esc($quotation['quotation_number']) ?></div>
                <div style="font-size:12px;color:#475569;"><strong>Date:</strong> <?= esc(crm_format_date($quotation['quote_date'])) ?></div>
                <div style="font-size:12px;color:#475569;"><strong>Valid Until:</strong> <?= esc(crm_format_date($quotation['valid_until'])) ?></div>
            </div>
        </div>

        <div class="row g-3 my-3">
            <div class="col-md-7">
                <div class="glx-qt-box h-100">
                    <div class="glx-qt-label">Prepared For</div>
                    <div class="fw-bold" style="font-size:14.5px;color:#0F172A;"><?= esc($quotation['company_name']) ?></div>
                    <?php if (! empty($quotation['contact_person'])): ?><div style="font-size:12.5px;color:#334155;">Attn: <?= esc($quotation['contact_person']) ?></div><?php endif; ?>
                    <?php if (! empty($quotation['billing_address'])): ?><div style="font-size:12px;color:#475569;" class="mt-1"><?= nl2br(esc($quotation['billing_address'])) ?></div><?php endif; ?>
                    <?php if (! empty($quotation['phone_number'])): ?><div style="font-size:12px;color:#475569;" class="mt-1">Phone: <?= esc($quotation['phone_number']) ?></div><?php endif; ?>
                    <?php if (! empty($quotation['email'])): ?><div style="font-size:12px;color:#475569;">Email: <?= esc($quotation['email']) ?></div><?php endif; ?>
                    <?php if (! empty($quotation['gstin'])): ?><div style="font-size:12px;color:#0F172A;" class="mt-1"><strong>GSTIN:</strong> <?= esc($quotation['gstin']) ?></div><?php endif; ?>
                </div>
            </div>
            <div class="col-md-5">
                <div class="glx-qt-box h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="glx-qt-label">Quote Status</div>
                        <span class="glx-badge glx-badge-primary" style="font-size:11.5px;padding:5px 12px;"><?= esc(strtoupper((string) $quotation['status'])) ?></span>
                    </div>
                    <div class="mt-3 pt-2 border-top">
                        <div class="glx-qt-label">Total Quote Value</div>
                        <div class="fw-bold" style="font-size:20px;color:#9224CC;"><?= esc(crm_format_inr($quotation['grand_total'])) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="glx-table-wrap mb-4">
            <table class="table table-bordered align-middle glx-qt-table mb-0">
                <thead>
                    <tr>
                        <th style="width:42px;">#</th>
                        <th>Item / Description</th>
                        <th class="text-end" style="width:70px;">Qty</th>
                        <th class="text-end" style="width:115px;">Unit Price</th>
                        <th class="text-end" style="width:75px;">Disc %</th>
                        <th class="text-end" style="width:75px;">GST %</th>
                        <th class="text-end" style="width:125px;">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $idx => $it): ?>
                    <tr>
                        <td class="text-muted"><?= $idx + 1 ?></td>
                        <td>
                            <div class="fw-semibold" style="color:#0F172A;"><?= esc($it['item_name']) ?></div>
                            <?php if (! empty($it['description'])): ?><div style="font-size:11.5px;color:#64748B;"><?= esc($it['description']) ?></div><?php endif; ?>
                        </td>
                        <td class="text-end"><?= esc((string) $it['quantity']) ?></td>
                        <td class="text-end"><?= esc(crm_format_inr($it['unit_price'])) ?></td>
                        <td class="text-end"><?= esc((string) $it['discount_percent']) ?>%</td>
                        <td class="text-end"><?= esc((string) $it['gst_percent']) ?>%</td>
                        <td class="text-end fw-semibold" style="color:#0F172A;"><?= esc(crm_format_inr($it['line_total'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (! empty($quotation['scope_of_work']) || ! empty($quotation['features'])): ?>
        <div class="row g-3 mb-4">
            <?php if (! empty($quotation['scope_of_work'])): ?>
            <div class="col-md-<?= ! empty($quotation['features']) ? '6' : '12' ?>">
                <div class="glx-qt-box h-100">
                    <div class="glx-qt-label">Scope of Work</div>
                    <div style="font-size:12px;color:#334155;line-height:1.6;"><?= nl2br(esc($quotation['scope_of_work'])) ?></div>
                </div>
            </div>
            <?php endif; ?>
            <?php if (! empty($quotation['features'])): ?>
            <div class="col-md-<?= ! empty($quotation['scope_of_work']) ? '6' : '12' ?>">
                <div class="glx-qt-box h-100">
                    <div class="glx-qt-label">Features</div>
                    <div style="font-size:12px;color:#334155;line-height:1.6;"><?= nl2br(esc($quotation['features'])) ?></div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="row align-items-end g-4">
            <div class="col-md-7">
                <?php if (! empty($quotation['terms']) || ! empty($quotation['notes'])): ?>
                <div class="glx-qt-box" style="font-size:11.5px;color:#475569;">
                    <?php if (! empty($quotation['terms'])): ?><div><strong style="color:#0F172A;">Terms &amp; Conditions:</strong> <?= esc($quotation['terms']) ?></div><?php endif; ?>
                    <?php if (! empty($quotation['notes'])): ?><div class="mt-1"><strong style="color:#0F172A;">Notes:</strong> <?= esc($quotation['notes']) ?></div><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="col-md-5">
                <div class="glx-qt-box">
                    <div class="d-flex justify-content-between py-1" style="font-size:12.5px;"><span class="text-muted">Subtotal</span><span><?= esc(crm_format_inr($quotation['subtotal'])) ?></span></div>
                    <div class="d-flex justify-content-between py-1" style="font-size:12.5px;"><span class="text-muted">Discount</span><span>-<?= esc(crm_format_inr($quotation['discount_total'])) ?></span></div>
                    <div class="d-flex justify-content-between py-1" style="font-size:12.5px;"><span class="text-muted">Tax (GST)</span><span><?= esc(crm_format_inr($quotation['tax_total'])) ?></span></div>
                    <div class="d-flex justify-content-between py-2 mt-1 border-top fw-bold" style="font-size:15px;color:#0F172A;">
                        <span>Grand Total</span>
                        <span style="color:#9224CC;"><?= esc(crm_format_inr($quotation['grand_total'])) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-end flex-wrap gap-3 mt-5 pt-3 border-top" style="font-size:11.5px;color:#64748B;">
            <div>We look forward to working with you!</div>
            <div class="text-end">
                <div class="fw-semibold" style="color:#0F172A;">For <?= esc($companyName) ?></div>
                <div class="mt-4">Authorized Signatory</div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<!-- Edit Quotation Modal -->
<div class="modal fade" id="editQuotationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <form class="modal-content" id="editQuotationForm">
            <div class="modal-header">
                <h5 class="modal-title">Edit Quotation — <?= esc($quotation['quotation_number']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Company / Customer Name <span class="text-danger">*</span></label>
                        <input type="text" name="company_name" class="form-control" value="<?= esc($quotation['company_name']) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control" value="<?= esc($quotation['contact_person'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Phone Number</label>
                        <input type="text" name="phone_number" class="form-control" value="<?= esc($quotation['phone_number'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" value="<?= esc($quotation['email'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">GSTIN</label>
                        <input type="text" name="gstin" class="form-control" value="<?= esc($quotation['gstin'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Quote Date</label>
                        <input type="date" name="quote_date" class="form-control" value="<?= esc($quotation['quote_date']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Billing Address</label>
                        <input type="text" name="billing_address" class="form-control" value="<?= esc($quotation['billing_address'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Valid Until</label>
                        <input type="date" name="valid_until" class="form-control" value="<?= esc($quotation['valid_until'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <?php foreach (['Draft', 'Sent', 'Accepted', 'Rejected', 'Converted'] as $st): ?>
                                <option value="<?= $st ?>" <?= $quotation['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-semibold mb-0">Line Items</h6>
                    <button type="button" class="btn btn-outline-primary btn-xs" id="btnAddEditQtRow"><i data-lucide="plus"></i> Add Item</button>
                </div>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Item / Service</th>
                                <th style="width:90px;">Qty</th>
                                <th style="width:130px;">Unit Price (₹)</th>
                                <th style="width:90px;">Disc %</th>
                                <th style="width:90px;">GST %</th>
                                <th style="width:130px;" class="text-end">Line Total</th>
                                <th style="width:45px;"></th>
                            </tr>
                        </thead>
                        <tbody id="editQtItemsBody"></tbody>
                    </table>
                </div>

                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label">Scope of Work</label>
                        <textarea name="scope_of_work" class="form-control form-control-sm" rows="3"><?= esc($quotation['scope_of_work'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Features</label>
                        <textarea name="features" class="form-control form-control-sm" rows="3"><?= esc($quotation['features'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Terms &amp; Conditions</label>
                        <input type="text" name="terms" class="form-control form-control-sm" value="<?= esc($quotation['terms'] ?? '') ?>">
                    </div>
                    <div class="col-md-4 text-end">
                        <div class="glx-helper-text">Updated Grand Total</div>
                        <div class="fw-bold" style="font-size:20px;color:var(--glx-primary);" id="editQtGrandTotal">₹0.00</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control form-control-sm" rows="2"><?= esc($quotation['notes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="btnUpdateQuotation">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
const quoteId = <?= (int) $quotation['id'] ?>;
const existingQtItems = <?= json_encode($items) ?>;

function addEditQtRow(name = '', qty = 1, price = 0, disc = 0, gst = 18) {
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><input type="text" class="form-control form-control-sm eq-item" value="${String(name).replace(/"/g, '&quot;')}" required></td>
        <td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm eq-qty" value="${qty}"></td>
        <td><input type="number" step="0.01" min="0" class="form-control form-control-sm eq-price" value="${price}"></td>
        <td><input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm eq-disc" value="${disc}"></td>
        <td><input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm eq-gst" value="${gst}"></td>
        <td class="text-end fw-semibold eq-tot">₹0.00</td>
        <td class="text-center"><button type="button" class="btn btn-xs btn-outline-danger" onclick="this.closest('tr').remove(); calcEditQtTotals();">&times;</button></td>
    `;
    tr.querySelectorAll('input').forEach(inp => inp.addEventListener('input', calcEditQtTotals));
    document.getElementById('editQtItemsBody').appendChild(tr);
    calcEditQtTotals();
}

function calcEditQtTotals() {
    let grand = 0;
    document.querySelectorAll('#editQtItemsBody tr').forEach(tr => {
        const q = parseFloat(tr.querySelector('.eq-qty').value) || 0;
        const p = parseFloat(tr.querySelector('.eq-price').value) || 0;
        const d = parseFloat(tr.querySelector('.eq-disc').value) || 0;
        const g = parseFloat(tr.querySelector('.eq-gst').value) || 0;
        const base = q * p;
        const taxable = Math.max(0, base - base * (d / 100));
        const tot = taxable + taxable * (g / 100);
        grand += tot;
        tr.querySelector('.eq-tot').textContent = '₹' + tot.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    });
    document.getElementById('editQtGrandTotal').textContent = '₹' + grand.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

document.getElementById('btnAddEditQtRow')?.addEventListener('click', () => addEditQtRow());
existingQtItems.forEach(it => addEditQtRow(it.item_name, it.quantity, it.unit_price, it.discount_percent, it.gst_percent));

document.getElementById('editQuotationForm')?.addEventListener('submit', async function (e) {
    e.preventDefault();
    const btn = document.getElementById('btnUpdateQuotation');
    btn.disabled = true;
    const data = Object.fromEntries(new FormData(this).entries());
    data.items = [];
    document.querySelectorAll('#editQtItemsBody tr').forEach(tr => {
        const name = tr.querySelector('.eq-item').value.trim();
        if (!name) return;
        data.items.push({
            item_name: name,
            quantity: tr.querySelector('.eq-qty').value,
            unit_price: tr.querySelector('.eq-price').value,
            discount_percent: tr.querySelector('.eq-disc').value,
            gst_percent: tr.querySelector('.eq-gst').value
        });
    });

    const res = await Glopixcel.apiFetch('/api/quotations/' + quoteId, {
        method: 'PUT',
        body: JSON.stringify(data)
    });
    if (res.ok && res.data?.success) {
        window.location.reload();
    } else {
        alert(res.data?.message || 'Failed to update quotation.');
        btn.disabled = false;
    }
});

document.querySelectorAll('.btn-qt-status').forEach(btn => {
    btn.addEventListener('click', async function () {
        const res = await Glopixcel.apiFetch('/api/quotations/' + quoteId + '/status', {
            method: 'POST',
            body: JSON.stringify({ status: this.dataset.status })
        });
        if (res.ok && res.data?.success) window.location.reload();
        else alert(res.data?.message || 'Status update failed.');
    });
});

document.getElementById('btnQtToOrder')?.addEventListener('click', async function () {
    this.disabled = true;
    const res = await Glopixcel.apiFetch('/api/quotations/' + quoteId + '/convert-order', {
        method: 'POST',
        body: JSON.stringify({})
    });
    if (res.ok && res.data?.success) {
        window.location.href = '/sales/view/' + res.data.data.sales_order_id;
    } else {
        alert(res.data?.message || 'Conversion failed.');
        this.disabled = false;
    }
});

document.getElementById('btnQtToInvoice')?.addEventListener('click', async function () {
    this.disabled = true;
    const res = await Glopixcel.apiFetch('/api/quotations/' + quoteId + '/convert-invoice', {
        method: 'POST',
        body: JSON.stringify({})
    });
    if (res.ok && res.data?.success) {
        window.location.href = '/invoices/view/' + res.data.data.invoice_id;
    } else {
        alert(res.data?.message || 'Conversion failed.');
        this.disabled = false;
    }
});
</script>
<?= $this->endSection() ?>
