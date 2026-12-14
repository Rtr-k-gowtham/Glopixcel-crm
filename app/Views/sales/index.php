<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Sales Orders &amp; Billing</h1>
        <p class="glx-page-subtitle">Track closed-won deals, advance payments, balance due, and invoices.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/invoices" class="btn btn-outline-secondary"><i data-lucide="file-text"></i> All Invoices</a>
        <a href="/deals" class="btn btn-primary"><i data-lucide="briefcase"></i> Deals Pipeline</a>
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
                    <tr><td colspan="10" class="text-center glx-helper-text py-4">No sales orders yet. Mark a deal as Closed Won to create a Sales Order automatically.</td></tr>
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
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
