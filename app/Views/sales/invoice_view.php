<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header no-print">
    <div>
        <h1 class="glx-page-title">Invoice <?= esc($invoice['invoice_number']) ?></h1>
        <p class="glx-page-subtitle">Tax Invoice Template — Print or Download PDF</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/invoices" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> All Invoices</a>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i data-lucide="printer"></i> Print Invoice</button>
        <a href="/invoices/pdf/<?= (int) $invoice['id'] ?>" class="btn btn-primary"><i data-lucide="download"></i> Download PDF</a>
    </div>
</div>

<div class="glx-card mx-auto" style="max-width:860px;">
    <div class="glx-card-body p-4">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 pb-3 border-bottom">
            <div>
                <img src="/assets/images/glopixcel-logo-wordmark.png" alt="Logo" style="height:28px;margin-bottom:6px;">
                <div class="fw-bold" style="font-size:15px;"><?= esc($companyName) ?></div>
                <div class="glx-helper-text">Enterprise Software &amp; CRM Solutions</div>
            </div>
            <div class="text-md-end">
                <div class="fw-bold" style="font-size:20px;color:var(--glx-primary);">TAX INVOICE</div>
                <div style="font-size:12.5px;"><strong>Invoice #:</strong> <?= esc($invoice['invoice_number']) ?></div>
                <div style="font-size:12px;"><strong>Date:</strong> <?= esc(crm_format_date($invoice['invoice_date'])) ?></div>
                <div style="font-size:12px;"><strong>Due Date:</strong> <?= esc(crm_format_date($invoice['due_date'])) ?></div>
                <?php if (! empty($invoice['po_number'])): ?>
                <div style="font-size:12px;"><strong>PO #:</strong> <?= esc($invoice['po_number']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="row py-3 border-bottom mb-3">
            <div class="col-md-6">
                <div class="glx-helper-text text-uppercase fw-semibold mb-1">Bill To</div>
                <div class="fw-bold" style="font-size:14px;"><?= esc($invoice['company_name']) ?></div>
                <?php if (! empty($invoice['contact_person'])): ?><div>Attn: <?= esc($invoice['contact_person']) ?></div><?php endif; ?>
                <?php if (! empty($invoice['billing_address'])): ?><div><?= nl2br(esc($invoice['billing_address'])) ?></div><?php endif; ?>
                <?php if (! empty($invoice['phone_number'])): ?><div>Phone: <?= esc($invoice['phone_number']) ?></div><?php endif; ?>
                <?php if (! empty($invoice['email'])): ?><div>Email: <?= esc($invoice['email']) ?></div><?php endif; ?>
                <?php if (! empty($invoice['gstin'])): ?><div><strong>GSTIN:</strong> <?= esc($invoice['gstin']) ?></div><?php endif; ?>
            </div>
            <div class="col-md-6 text-md-end mt-2 mt-md-0">
                <div class="glx-helper-text text-uppercase fw-semibold mb-1">Status</div>
                <span class="glx-badge <?= $invoice['status'] === 'Paid' ? 'glx-badge-success' : 'glx-badge-primary' ?>" style="font-size:12px;padding:4px 10px;">
                    <?= esc(strtoupper((string) $invoice['status'])) ?>
                </span>
            </div>
        </div>

        <div class="glx-table-wrap mb-3">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Item / Description</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Unit Price</th>
                        <th class="text-end">Disc %</th>
                        <th class="text-end">GST %</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $idx => $it): ?>
                    <tr>
                        <td><?= $idx + 1 ?></td>
                        <td>
                            <div class="fw-medium"><?= esc($it['item_name']) ?></div>
                            <?php if (! empty($it['description'])): ?><div class="glx-helper-text"><?= esc($it['description']) ?></div><?php endif; ?>
                        </td>
                        <td class="text-end"><?= esc((string) $it['quantity']) ?></td>
                        <td class="text-end"><?= esc(crm_format_inr($it['unit_price'])) ?></td>
                        <td class="text-end"><?= esc((string) $it['discount_percent']) ?>%</td>
                        <td class="text-end"><?= esc((string) $it['gst_percent']) ?>%</td>
                        <td class="text-end fw-semibold"><?= esc(crm_format_inr($it['line_total'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="row justify-content-end">
            <div class="col-md-5">
                <div class="glx-kv-row"><span class="glx-kv-label">Subtotal</span><span class="glx-kv-value"><?= esc(crm_format_inr($invoice['subtotal'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Discount</span><span class="glx-kv-value">-<?= esc(crm_format_inr($invoice['discount_total'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Tax (GST)</span><span class="glx-kv-value"><?= esc(crm_format_inr($invoice['tax_total'])) ?></span></div>
                <div class="glx-kv-row border-top pt-2"><span class="glx-kv-label fw-bold">Grand Total</span><span class="glx-kv-value fw-bold" style="font-size:15px;"><?= esc(crm_format_inr($invoice['grand_total'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Amount Paid</span><span class="glx-kv-value text-success"><?= esc(crm_format_inr($invoice['amount_paid'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label fw-bold">Balance Due</span><span class="glx-kv-value text-danger fw-bold"><?= esc(crm_format_inr($invoice['balance_due'])) ?></span></div>
            </div>
        </div>

        <?php if (! empty($invoice['terms']) || ! empty($invoice['notes'])): ?>
        <div class="mt-4 pt-3 border-top" style="font-size:12px;">
            <?php if (! empty($invoice['terms'])): ?><div><strong>Terms &amp; Conditions:</strong> <?= esc($invoice['terms']) ?></div><?php endif; ?>
            <?php if (! empty($invoice['notes'])): ?><div class="mt-1"><strong>Notes:</strong> <?= esc($invoice['notes']) ?></div><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?= $this->endSection() ?>
