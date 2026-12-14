<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<style>
body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1E293B; margin: 24px; }
.head-tbl { width: 100%; border-collapse: collapse; border-bottom: 2px solid #9224CC; padding-bottom: 12px; margin-bottom: 16px; }
.title { font-size: 20px; font-weight: bold; color: #9224CC; text-align: right; }
.items-tbl { width: 100%; border-collapse: collapse; margin: 16px 0; }
.items-tbl th { background: #F8FAFC; border: 1px solid #CBD5E1; padding: 7px; text-align: left; font-size: 10px; }
.items-tbl td { border: 1px solid #E2E8F0; padding: 7px; }
.num { text-align: right; }
.sum-tbl { width: 260px; margin-left: auto; border-collapse: collapse; }
.sum-tbl td { padding: 4px 6px; border-bottom: 1px solid #E2E8F0; }
.grand { font-size: 13px; font-weight: bold; color: #0F172A; border-top: 2px solid #9224CC; }
</style>
</head>
<body>
<table class="head-tbl">
    <tr>
        <td>
            <div style="font-size:15px;font-weight:bold;"><?= esc($companyName) ?></div>
            <div style="color:#64748B;">Enterprise Software &amp; CRM Solutions</div>
        </td>
        <td class="num">
            <div class="title">TAX INVOICE</div>
            <div><strong>Invoice #:</strong> <?= esc($invoice['invoice_number']) ?></div>
            <div><strong>Date:</strong> <?= esc(crm_format_date($invoice['invoice_date'])) ?></div>
            <div><strong>Due Date:</strong> <?= esc(crm_format_date($invoice['due_date'])) ?></div>
            <?php if (! empty($invoice['po_number'])): ?><div><strong>PO #:</strong> <?= esc($invoice['po_number']) ?></div><?php endif; ?>
        </td>
    </tr>
</table>

<div style="margin-bottom:14px;">
    <div style="font-size:10px;color:#64748B;text-transform:uppercase;font-weight:bold;">Bill To</div>
    <div style="font-size:13px;font-weight:bold;"><?= esc($invoice['company_name']) ?></div>
    <?php if (! empty($invoice['contact_person'])): ?><div>Attn: <?= esc($invoice['contact_person']) ?></div><?php endif; ?>
    <?php if (! empty($invoice['billing_address'])): ?><div><?= nl2br(esc($invoice['billing_address'])) ?></div><?php endif; ?>
    <?php if (! empty($invoice['phone_number'])): ?><div>Phone: <?= esc($invoice['phone_number']) ?></div><?php endif; ?>
    <?php if (! empty($invoice['gstin'])): ?><div><strong>GSTIN:</strong> <?= esc($invoice['gstin']) ?></div><?php endif; ?>
</div>

<table class="items-tbl">
    <thead>
        <tr>
            <th>#</th>
            <th>Item</th>
            <th class="num">Qty</th>
            <th class="num">Unit Price</th>
            <th class="num">Disc %</th>
            <th class="num">GST %</th>
            <th class="num">Total</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($items as $idx => $it): ?>
        <tr>
            <td><?= $idx + 1 ?></td>
            <td><?= esc($it['item_name']) ?></td>
            <td class="num"><?= esc((string) $it['quantity']) ?></td>
            <td class="num"><?= esc(crm_format_inr($it['unit_price'])) ?></td>
            <td class="num"><?= esc((string) $it['discount_percent']) ?>%</td>
            <td class="num"><?= esc((string) $it['gst_percent']) ?>%</td>
            <td class="num"><strong><?= esc(crm_format_inr($it['line_total'])) ?></strong></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<table class="sum-tbl">
    <tr><td>Subtotal</td><td class="num"><?= esc(crm_format_inr($invoice['subtotal'])) ?></td></tr>
    <tr><td>Discount</td><td class="num">-<?= esc(crm_format_inr($invoice['discount_total'])) ?></td></tr>
    <tr><td>Tax (GST)</td><td class="num"><?= esc(crm_format_inr($invoice['tax_total'])) ?></td></tr>
    <tr class="grand"><td>Grand Total</td><td class="num"><?= esc(crm_format_inr($invoice['grand_total'])) ?></td></tr>
    <tr><td>Amount Paid</td><td class="num"><?= esc(crm_format_inr($invoice['amount_paid'])) ?></td></tr>
    <tr><td><strong>Balance Due</strong></td><td class="num"><strong><?= esc(crm_format_inr($invoice['balance_due'])) ?></strong></td></tr>
</table>

<?php if (! empty($invoice['terms'])): ?>
<div style="margin-top:24px;border-top:1px solid #E2E8F0;padding-top:8px;font-size:10px;color:#475569;">
    <strong>Terms &amp; Conditions:</strong> <?= esc($invoice['terms']) ?>
</div>
<?php endif; ?>
</body>
</html>
