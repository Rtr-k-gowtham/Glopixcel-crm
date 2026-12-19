<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<style>
.glx-invoice-sheet {
    font-family: 'Lexend', -apple-system, BlinkMacSystemFont, sans-serif;
    max-width: 880px;
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
}
.glx-inv-accent {
    height: 6px;
    background: linear-gradient(90deg, #9224CC 0%, #6D28D9 100%);
}
.glx-inv-box {
    background: #F8FAFC;
    border: 1px solid #E2E8F0;
    border-radius: 8px;
    padding: 14px 16px;
}
.glx-inv-label {
    font-size: 10.5px;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #64748B;
    margin-bottom: 4px;
}
.glx-inv-table th {
    background: #F5EDFC !important;
    color: #4C1D95 !important;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    border-color: #E9D5FF !important;
}
.glx-inv-table td {
    font-size: 12.5px;
    border-color: #E2E8F0 !important;
    padding: 10px 12px;
}
@media print {
    .glx-invoice-sheet {
        box-shadow: none !important;
        border: none !important;
        max-width: 100% !important;
    }
}
</style>

<div class="glx-page-header no-print">
    <div>
        <h1 class="glx-page-title">Invoice <?= esc($invoice['invoice_number']) ?></h1>
        <p class="glx-page-subtitle">Professional Tax Invoice — Print or Download PDF</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/invoices" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> All Invoices</a>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i data-lucide="printer"></i> Print Invoice</button>
        <a href="/invoices/pdf/<?= (int) $invoice['id'] ?>" class="btn btn-primary"><i data-lucide="download"></i> Download PDF</a>
        <button type="button" class="btn btn-outline-danger" id="btnDeleteInvoice"><i data-lucide="trash-2"></i> Delete Invoice</button>
    </div>
</div>

<?php
$statusUpper = strtoupper((string) ($invoice['status'] ?? 'UNPAID'));
$statusCls   = $statusUpper === 'PAID' ? 'glx-badge-success' : ($statusUpper === 'PARTIALLY PAID' || $statusUpper === 'PARTIAL' ? 'glx-badge-info' : 'glx-badge-primary');
?>

<div class="glx-invoice-sheet mx-auto">
    <div class="glx-inv-accent"></div>
    <div class="p-4 p-md-5">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 pb-4 border-bottom">
            <div>
                <img src="/assets/images/glopixcel-logo-wordmark.png" alt="<?= esc($companyName) ?>" style="height:36px;margin-bottom:10px;">
                <div class="fw-bold" style="font-size:15.5px;color:#0F172A;"><?= esc($companyName) ?></div>
                <div style="font-size:12px;color:#64748B;">Enterprise Software &amp; CRM Solutions</div>
            </div>
            <div class="text-md-end">
                <div class="fw-bold mb-1" style="font-size:24px;letter-spacing:0.04em;color:#9224CC;">TAX INVOICE</div>
                <div style="font-size:13px;color:#0F172A;"><strong>Invoice #:</strong> <?= esc($invoice['invoice_number']) ?></div>
                <div style="font-size:12px;color:#475569;"><strong>Issue Date:</strong> <?= esc(crm_format_date($invoice['invoice_date'])) ?></div>
                <div style="font-size:12px;color:#475569;"><strong>Due Date:</strong> <?= esc(crm_format_date($invoice['due_date'])) ?></div>
                <?php if (! empty($invoice['po_number'])): ?>
                    <div style="font-size:12px;color:#475569;"><strong>PO / Ref #:</strong> <?= esc($invoice['po_number']) ?></div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bill To & Invoice Status -->
        <div class="row g-3 my-3">
            <div class="col-md-7">
                <div class="glx-inv-box h-100">
                    <div class="glx-inv-label">Bill To</div>
                    <div class="fw-bold" style="font-size:14.5px;color:#0F172A;"><?= esc($invoice['company_name']) ?></div>
                    <?php if (! empty($invoice['contact_person'])): ?><div style="font-size:12.5px;color:#334155;">Attn: <?= esc($invoice['contact_person']) ?></div><?php endif; ?>
                    <?php if (! empty($invoice['billing_address'])): ?><div style="font-size:12px;color:#475569;" class="mt-1"><?= nl2br(esc($invoice['billing_address'])) ?></div><?php endif; ?>
                    <?php if (! empty($invoice['phone_number'])): ?><div style="font-size:12px;color:#475569;" class="mt-1">Phone: <?= esc($invoice['phone_number']) ?></div><?php endif; ?>
                    <?php if (! empty($invoice['email'])): ?><div style="font-size:12px;color:#475569;">Email: <?= esc($invoice['email']) ?></div><?php endif; ?>
                    <?php if (! empty($invoice['gstin'])): ?><div style="font-size:12px;color:#0F172A;" class="mt-1"><strong>GSTIN:</strong> <?= esc($invoice['gstin']) ?></div><?php endif; ?>
                </div>
            </div>
            <div class="col-md-5">
                <div class="glx-inv-box h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="glx-inv-label">Payment Status</div>
                        <span class="glx-badge <?= $statusCls ?>" style="font-size:11.5px;padding:5px 12px;"><?= esc($statusUpper) ?></span>
                    </div>
                    <div class="mt-3 pt-2 border-top">
                        <div class="glx-inv-label">Balance Due</div>
                        <div class="fw-bold" style="font-size:20px;color:<?= (float) $invoice['balance_due'] > 0 ? '#DC2626' : '#16A34A' ?>;">
                            <?= esc(crm_format_inr($invoice['balance_due'])) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Line Items -->
        <div class="glx-table-wrap mb-4">
            <table class="table table-bordered align-middle glx-inv-table mb-0">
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

        <!-- Totals & Signatory -->
        <div class="row align-items-end g-4">
            <div class="col-md-7">
                <?php if (! empty($invoice['terms']) || ! empty($invoice['notes'])): ?>
                <div class="glx-inv-box" style="font-size:11.5px;color:#475569;">
                    <?php if (! empty($invoice['terms'])): ?><div><strong style="color:#0F172A;">Terms &amp; Conditions:</strong> <?= esc($invoice['terms']) ?></div><?php endif; ?>
                    <?php if (! empty($invoice['notes'])): ?><div class="mt-1"><strong style="color:#0F172A;">Notes:</strong> <?= esc($invoice['notes']) ?></div><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="col-md-5">
                <div class="glx-inv-box">
                    <div class="d-flex justify-content-between py-1" style="font-size:12.5px;">
                        <span class="text-muted">Subtotal</span>
                        <span><?= esc(crm_format_inr($invoice['subtotal'])) ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-1" style="font-size:12.5px;">
                        <span class="text-muted">Discount</span>
                        <span>-<?= esc(crm_format_inr($invoice['discount_total'])) ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-1" style="font-size:12.5px;">
                        <span class="text-muted">Tax (GST)</span>
                        <span><?= esc(crm_format_inr($invoice['tax_total'])) ?></span>
                    </div>
                    <div class="d-flex justify-content-between py-2 mt-1 border-top border-bottom fw-bold" style="font-size:15px;color:#0F172A;">
                        <span>Grand Total</span>
                        <span style="color:#9224CC;"><?= esc(crm_format_inr($invoice['grand_total'])) ?></span>
                    </div>
                    <div class="d-flex justify-content-between pt-2 pb-1" style="font-size:12.5px;">
                        <span class="text-muted">Amount Paid</span>
                        <span class="text-success fw-medium"><?= esc(crm_format_inr($invoice['amount_paid'])) ?></span>
                    </div>
                    <div class="d-flex justify-content-between pt-1 fw-bold" style="font-size:13.5px;">
                        <span>Balance Due</span>
                        <span class="text-danger"><?= esc(crm_format_inr($invoice['balance_due'])) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="d-flex justify-content-between align-items-end flex-wrap gap-3 mt-5 pt-3 border-top" style="font-size:11.5px;color:#64748B;">
            <div>Thank you for your business! This is a computer-generated invoice.</div>
            <div class="text-end">
                <div class="fw-semibold" style="color:#0F172A;">For <?= esc($companyName) ?></div>
                <div class="mt-4">Authorized Signatory</div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
document.getElementById('btnDeleteInvoice')?.addEventListener('click', async function () {
    if (!confirm('Delete this Invoice permanently?')) return;
    const res = await Glopixcel.apiFetch('/api/invoices/<?= (int) $invoice['id'] ?>', { method: 'DELETE' });
    if (res.ok && res.data?.success) {
        window.location.href = '/invoices';
    } else {
        Glopixcel.toast(res.data?.message || 'Failed to delete invoice', 'error');
    }
});
</script>
<?= $this->endSection() ?>
