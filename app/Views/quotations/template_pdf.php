<?php
$logoFile = FCPATH . 'assets/images/glopixcel-logo-wordmark.png';
$logoSrc  = is_file($logoFile)
    ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoFile))
    : '';
$statusUpper = strtoupper((string) ($quotation['status'] ?? 'DRAFT'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<link href="https://fonts.googleapis.com/css2?family=Lexend:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
@page { margin: 22px 26px; }
body { font-family: 'Lexend', 'DejaVu Sans', sans-serif; font-size: 11px; color: #1E293B; margin: 0; padding: 0; }
.accent-bar { height: 6px; background: #9224CC; margin-bottom: 18px; }
.head-tbl { width: 100%; border-collapse: collapse; border-bottom: 1px solid #E2E8F0; margin-bottom: 16px; }
.head-tbl td { padding-bottom: 14px; vertical-align: top; }
.title { font-size: 22px; font-weight: bold; color: #9224CC; letter-spacing: 1px; margin-bottom: 4px; }
.meta-line { font-size: 10.5px; color: #475569; line-height: 1.5; }
.info-tbl { width: 100%; border-collapse: separate; border-spacing: 10px 0; margin: 0 -10px 16px -10px; }
.info-box { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 6px; padding: 10px 12px; vertical-align: top; }
.lbl { font-size: 9px; font-weight: bold; text-transform: uppercase; letter-spacing: 0.8px; color: #64748B; margin-bottom: 4px; }
.status-pill { display: inline-block; padding: 3px 9px; border-radius: 4px; font-size: 9.5px; font-weight: bold; background: #F5EDFC; color: #6D28D9; }
.items-tbl { width: 100%; border-collapse: collapse; margin: 14px 0 18px 0; }
.items-tbl th { background: #F5EDFC; color: #4C1D95; border: 1px solid #E9D5FF; padding: 8px 7px; text-align: left; font-size: 9.5px; text-transform: uppercase; }
.items-tbl td { border: 1px solid #E2E8F0; padding: 8px 7px; font-size: 10.5px; }
.num { text-align: right; }
.bottom-tbl { width: 100%; border-collapse: collapse; }
.bottom-tbl td { vertical-align: top; }
.sum-box { background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 6px; padding: 10px 12px; }
.sum-tbl { width: 100%; border-collapse: collapse; }
.sum-tbl td { padding: 4px 2px; font-size: 10.5px; }
.grand-row td { font-size: 12.5px; font-weight: bold; color: #0F172A; border-top: 1.5px solid #9224CC; padding: 7px 2px; }
.footer-tbl { width: 100%; border-collapse: collapse; margin-top: 30px; border-top: 1px solid #E2E8F0; padding-top: 10px; font-size: 9.5px; color: #64748B; }
</style>
</head>
<body>
<div class="accent-bar"></div>
<table class="head-tbl">
    <tr>
        <td style="width:55%;">
            <?php if ($logoSrc !== ''): ?><img src="<?= $logoSrc ?>" alt="<?= esc($companyName) ?>" style="height:32px;margin-bottom:8px;"><br><?php endif; ?>
            <div style="font-size:14px;font-weight:bold;color:#0F172A;"><?= esc($companyName) ?></div>
            <div style="font-size:10px;color:#64748B;">Enterprise Software &amp; CRM Solutions</div>
        </td>
        <td class="num" style="width:45%;">
            <div class="title">QUOTATION</div>
            <div class="meta-line">
                <strong>Quote #:</strong> <?= esc($quotation['quotation_number']) ?><br>
                <strong>Date:</strong> <?= esc(crm_format_date($quotation['quote_date'])) ?><br>
                <strong>Valid Until:</strong> <?= esc(crm_format_date($quotation['valid_until'])) ?>
            </div>
        </td>
    </tr>
</table>

<table class="info-tbl">
    <tr>
        <td class="info-box" style="width:60%;">
            <div class="lbl">Prepared For</div>
            <div style="font-size:12.5px;font-weight:bold;color:#0F172A;"><?= esc($quotation['company_name']) ?></div>
            <?php if (! empty($quotation['contact_person'])): ?><div>Attn: <?= esc($quotation['contact_person']) ?></div><?php endif; ?>
            <?php if (! empty($quotation['billing_address'])): ?><div style="color:#475569;margin-top:3px;"><?= nl2br(esc($quotation['billing_address'])) ?></div><?php endif; ?>
            <?php if (! empty($quotation['phone_number'])): ?><div style="color:#475569;margin-top:3px;">Phone: <?= esc($quotation['phone_number']) ?></div><?php endif; ?>
            <?php if (! empty($quotation['email'])): ?><div style="color:#475569;">Email: <?= esc($quotation['email']) ?></div><?php endif; ?>
            <?php if (! empty($quotation['gstin'])): ?><div style="margin-top:3px;"><strong>GSTIN:</strong> <?= esc($quotation['gstin']) ?></div><?php endif; ?>
        </td>
        <td class="info-box" style="width:40%;">
            <div class="lbl">Quote Status</div>
            <span class="status-pill"><?= esc($statusUpper) ?></span>
            <div class="lbl" style="margin-top:14px;">Total Quote Value</div>
            <div style="font-size:16px;font-weight:bold;color:#9224CC;"><?= esc(crm_format_inr($quotation['grand_total'])) ?></div>
        </td>
    </tr>
</table>

<table class="items-tbl">
    <thead>
        <tr>
            <th style="width:28px;">#</th>
            <th>Item / Description</th>
            <th class="num" style="width:45px;">Qty</th>
            <th class="num" style="width:80px;">Unit Price</th>
            <th class="num" style="width:50px;">Disc %</th>
            <th class="num" style="width:50px;">GST %</th>
            <th class="num" style="width:90px;">Total</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($items as $idx => $it): ?>
        <tr>
            <td><?= $idx + 1 ?></td>
            <td><strong><?= esc($it['item_name']) ?></strong><?php if (! empty($it['description'])): ?><br><span style="font-size:9.5px;color:#64748B;"><?= esc($it['description']) ?></span><?php endif; ?></td>
            <td class="num"><?= esc((string) $it['quantity']) ?></td>
            <td class="num"><?= esc(crm_format_inr($it['unit_price'])) ?></td>
            <td class="num"><?= esc((string) $it['discount_percent']) ?>%</td>
            <td class="num"><?= esc((string) $it['gst_percent']) ?>%</td>
            <td class="num"><strong><?= esc(crm_format_inr($it['line_total'])) ?></strong></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<?php if (! empty($quotation['scope_of_work']) || ! empty($quotation['features'])): ?>
<table class="info-tbl" style="margin-bottom:14px;">
    <tr>
        <?php if (! empty($quotation['scope_of_work'])): ?>
        <td class="info-box" style="width:<?= ! empty($quotation['features']) ? '50%' : '100%' ?>;">
            <div class="lbl">Scope of Work</div>
            <div style="font-size:10px;color:#334155;line-height:1.5;"><?= nl2br(esc($quotation['scope_of_work'])) ?></div>
        </td>
        <?php endif; ?>
        <?php if (! empty($quotation['features'])): ?>
        <td class="info-box" style="width:<?= ! empty($quotation['scope_of_work']) ? '50%' : '100%' ?>;">
            <div class="lbl">Features</div>
            <div style="font-size:10px;color:#334155;line-height:1.5;"><?= nl2br(esc($quotation['features'])) ?></div>
        </td>
        <?php endif; ?>
    </tr>
</table>
<?php endif; ?>

<table class="bottom-tbl">
    <tr>
        <td style="width:56%;padding-right:16px;">
            <?php if (! empty($quotation['terms']) || ! empty($quotation['notes'])): ?>
            <div class="info-box" style="font-size:9.5px;color:#475569;">
                <?php if (! empty($quotation['terms'])): ?><div><strong style="color:#0F172A;">Terms &amp; Conditions:</strong> <?= esc($quotation['terms']) ?></div><?php endif; ?>
                <?php if (! empty($quotation['notes'])): ?><div style="margin-top:4px;"><strong style="color:#0F172A;">Notes:</strong> <?= esc($quotation['notes']) ?></div><?php endif; ?>
            </div>
            <?php endif; ?>
        </td>
        <td style="width:44%;">
            <div class="sum-box">
                <table class="sum-tbl">
                    <tr><td>Subtotal</td><td class="num"><?= esc(crm_format_inr($quotation['subtotal'])) ?></td></tr>
                    <tr><td>Discount</td><td class="num">-<?= esc(crm_format_inr($quotation['discount_total'])) ?></td></tr>
                    <tr><td>Tax (GST)</td><td class="num"><?= esc(crm_format_inr($quotation['tax_total'])) ?></td></tr>
                    <tr class="grand-row"><td>Grand Total</td><td class="num" style="color:#9224CC;"><?= esc(crm_format_inr($quotation['grand_total'])) ?></td></tr>
                </table>
            </div>
        </td>
    </tr>
</table>

<table class="footer-tbl">
    <tr>
        <td style="padding-top:10px;">We look forward to working with you!</td>
        <td class="num" style="padding-top:10px;"><strong style="color:#0F172A;">For <?= esc($companyName) ?></strong><br><br><br>Authorized Signatory</td>
    </tr>
</table>
</body>
</html>
