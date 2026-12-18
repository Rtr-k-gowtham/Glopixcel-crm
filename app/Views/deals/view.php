<?= $this->extend('layouts/app') ?>

<?= $this->section('styles') ?>
<style>
.glx-stepper {
    display: flex;
    gap: 6px;
    overflow-x: auto;
    padding-bottom: 4px;
}
.glx-step-btn {
    flex: 1 1 auto;
    min-width: 130px;
    padding: 7px 10px;
    border-radius: var(--glx-radius);
    border: 1px solid var(--glx-border);
    background: var(--glx-surface);
    font-size: 12px;
    font-weight: 500;
    color: var(--glx-text-secondary);
    text-align: center;
    cursor: pointer;
    white-space: nowrap;
}
.glx-step-btn.active {
    border-color: var(--glx-primary);
    background: var(--glx-primary-light);
    color: var(--glx-primary);
    font-weight: 600;
}
.glx-step-btn.won {
    border-color: #16A34A;
    background: #DCFCE7;
    color: #15803D;
    font-weight: 600;
}
.glx-step-btn.lost {
    border-color: #DC2626;
    background: #FEE2E2;
    color: #B91C1C;
    font-weight: 600;
}
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$user     = crm_current_user();
$isAdmin  = $user !== null && ($user->inGroup('superadmin') || $user->inGroup('admin'));
$isLocked = (int) ($deal['is_locked'] ?? 0) === 1;
$today    = date('Y-m-d');
?>

<div class="glx-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="glx-page-title"><?= esc($deal['title']) ?></h1>
            <span class="glx-badge glx-badge-neutral"><?= esc($deal['deal_code']) ?></span>
            <span class="glx-badge glx-badge-primary"><?= esc(crm_format_inr($deal['deal_value'])) ?> (<?= (int) $deal['probability'] ?>%)</span>
            <?php if ($deal['status'] === 'won'): ?>
                <span class="glx-badge glx-badge-success">CLOSED WON</span>
            <?php elseif ($deal['status'] === 'lost'): ?>
                <span class="glx-badge glx-badge-error">CLOSED LOST</span>
            <?php else: ?>
                <span class="glx-badge glx-badge-info">OPEN</span>
            <?php endif; ?>
        </div>
        <p class="glx-page-subtitle">
            <?= esc($deal['company_name']) ?>
            <?php if (! empty($deal['lead_id'])): ?>
                &middot; From Lead <a href="/leads/view/<?= (int) $deal['lead_id'] ?>"><?= esc($deal['lead_code'] ?? ('#' . $deal['lead_id'])) ?></a>
            <?php endif; ?>
        </p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <?php if (! empty($deal['phone_number'])): $waUrl = crm_whatsapp_url($deal['phone_number']); ?>
            <a href="tel:<?= esc($deal['phone_number']) ?>" class="btn btn-outline-secondary" title="Call <?= esc($deal['phone_number']) ?>">
                <i data-lucide="phone"></i> Call
            </a>
            <?php if ($waUrl !== ''): ?>
            <a href="<?= esc($waUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-success" title="WhatsApp <?= esc($deal['phone_number']) ?>">
                <i data-lucide="message-circle"></i> WhatsApp
            </a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (! empty($deal['email'])): ?>
            <a href="mailto:<?= esc($deal['email']) ?>" class="btn btn-outline-secondary" title="Email <?= esc($deal['email']) ?>">
                <i data-lucide="mail"></i> Email
            </a>
        <?php endif; ?>
        <a href="/deals" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> Pipeline</a>
        <?php if (! empty($deal['converted_client_id'])): ?>
            <a href="/clients/view/<?= (int) $deal['converted_client_id'] ?>" class="btn btn-outline-primary"><i data-lucide="building-2"></i> View Client</a>
        <?php else: ?>
            <button type="button" class="btn btn-outline-primary" id="btnConvertDealClient"><i data-lucide="building-2"></i> Convert to Client</button>
        <?php endif; ?>
        <?php if (! empty($salesOrder)): ?>
            <a href="/sales/view/<?= (int) $salesOrder['id'] ?>" class="btn btn-primary"><i data-lucide="shopping-bag"></i> Sales Order (<?= esc($salesOrder['order_code']) ?>)</a>
        <?php endif; ?>
        <?php if (! $isLocked): ?>
            <button type="button" class="btn btn-success" id="btnDetailWon"><i data-lucide="check-circle-2"></i> Convert to Sales (Won)</button>
            <button type="button" class="btn btn-outline-danger" id="btnDetailLost"><i data-lucide="x-circle"></i> Close Lost</button>
        <?php elseif ($isAdmin): ?>
            <button type="button" class="btn btn-outline-secondary" id="btnReopenDeal"><i data-lucide="unlock"></i> Reopen Deal</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($isLocked): ?>
<div class="alert <?= $deal['status'] === 'won' ? 'alert-success' : 'alert-danger' ?> py-2 px-3 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2" style="font-size:12.5px;">
    <div>
        <strong>Deal Locked (<?= strtoupper(esc($deal['status'])) ?>):</strong>
        <?php if ($deal['status'] === 'won'): ?>
            Closed on <?= esc(crm_format_date($deal['actual_close_date'])) ?>.
            <?php if ($salesOrder): ?>
                Sales Order <strong><?= esc($salesOrder['order_code']) ?></strong> created (Balance Due: <strong><?= esc(crm_format_inr($salesOrder['balance_due'])) ?></strong>).
            <?php endif; ?>
        <?php else: ?>
            Loss Reason: <strong><?= esc($deal['loss_reason'] ?? '-') ?></strong>. <?= esc($deal['loss_notes'] ?? '') ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Stage Progress Stepper -->
<div class="glx-card mb-3">
    <div class="glx-card-body py-2 px-3">
        <div class="glx-stepper">
            <?php foreach ($stages as $st):
                $isCurrent = (int) $st['id'] === (int) $deal['stage_id'];
                $cls = $isCurrent ? ($st['is_won'] ? 'won' : ($st['is_lost'] ? 'lost' : 'active')) : '';
            ?>
                <button type="button"
                        class="glx-step-btn <?= $cls ?> glx-stage-step-btn"
                        data-stage-id="<?= (int) $st['id'] ?>"
                        data-is-won="<?= (int) $st['is_won'] ?>"
                        data-is-lost="<?= (int) $st['is_lost'] ?>"
                        <?= $isLocked ? 'disabled' : '' ?>>
                    <?= esc($st['name']) ?> (<?= (int) $st['probability'] ?>%)
                </button>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="row g-3">
    <!-- Left 65% -->
    <div class="col-lg-8">
        <div class="glx-card">
            <ul class="nav glx-tabs px-3 pt-1" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabDealOverview" type="button">Overview</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDealTimeline" type="button">Timeline &amp; Follow-ups <span class="glx-badge glx-badge-neutral ms-1"><?= count($activities) ?></span></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDealItems" type="button">Quote / Items &amp; Files <span class="glx-badge glx-badge-neutral ms-1"><?= count($items) ?></span></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDealTasks" type="button">Related Tasks</button></li>
            </ul>

            <div class="tab-content p-3">
                <!-- Overview -->
                <div class="tab-pane fade show active" id="tabDealOverview">
                    <form id="dealUpdateForm">
                        <div class="row g-2 mb-2">
                            <div class="col-md-8">
                                <label class="form-label">Deal Title</label>
                                <input type="text" name="title" class="form-control" value="<?= esc($deal['title']) ?>" <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Deal Value (&#8377;)</label>
                                <input type="number" name="deal_value" class="form-control" step="0.01" min="0" value="<?= esc((string) $deal['deal_value']) ?>" <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label class="form-label">Company Name</label>
                                <input type="text" name="company_name" class="form-control" value="<?= esc($deal['company_name']) ?>" <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Contact Person</label>
                                <input type="text" name="contact_person" class="form-control" value="<?= esc($deal['contact_person'] ?? '') ?>" <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Phone Number</label>
                                <input type="text" name="phone_number" class="form-control" value="<?= esc($deal['phone_number'] ?? '') ?>" <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label class="form-label">Email ID</label>
                                <input type="email" name="email" class="form-control" value="<?= esc($deal['email'] ?? '') ?>" <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Expected Close Date</label>
                                <input type="date" name="expected_close_date" class="form-control" value="<?= esc($deal['expected_close_date'] ?? '') ?>" <?= $isLocked ? 'disabled' : '' ?>>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Owner</label>
                                <select name="owner_id" class="form-select" <?= $isLocked ? 'disabled' : '' ?>>
                                    <?php foreach ($users as $u): ?>
                                        <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === (int) $deal['owner_id'] ? 'selected' : '' ?>><?= esc($u['full_name'] ?: $u['username']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label class="form-label">Product</label>
                                <select name="product_id" class="form-select" <?= $isLocked ? 'disabled' : '' ?>>
                                    <option value="">-</option>
                                    <?php foreach ($products as $p): ?>
                                        <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === (int) ($deal['product_id'] ?? 0) ? 'selected' : '' ?>><?= esc($p['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Volume</label>
                                <select name="volume_id" class="form-select" <?= $isLocked ? 'disabled' : '' ?>>
                                    <option value="">-</option>
                                    <?php foreach ($volumes as $v): ?>
                                        <option value="<?= (int) $v['id'] ?>" <?= (int) $v['id'] === (int) ($deal['volume_id'] ?? 0) ? 'selected' : '' ?>><?= esc($v['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Meeting Mode</label>
                                <select name="meeting_type" class="form-select" <?= $isLocked ? 'disabled' : '' ?>>
                                    <option value="Online" <?= ($deal['meeting_type'] ?? '') === 'Online' ? 'selected' : '' ?>>Online</option>
                                    <option value="Offline" <?= ($deal['meeting_type'] ?? '') === 'Offline' ? 'selected' : '' ?>>Offline</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Deal Notes</label>
                            <textarea name="notes" class="form-control" style="min-height:70px;" <?= $isLocked ? 'disabled' : '' ?>><?= esc($deal['notes'] ?? '') ?></textarea>
                        </div>
                        <?php if (! $isLocked): ?>
                        <div class="d-flex justify-content-end">
                            <button type="submit" class="btn btn-primary"><i data-lucide="save"></i> Save Changes</button>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>

                <!-- Timeline & Follow-ups -->
                <div class="tab-pane fade" id="tabDealTimeline">
                    <form id="dealActivityForm" class="p-2 border rounded bg-light-subtle mb-3">
                        <div class="row g-2 mb-2">
                            <div class="col-md-3">
                                <select name="activity_type" class="form-select form-select-sm">
                                    <option value="call">Call</option>
                                    <option value="meeting">Meeting</option>
                                    <option value="email">Email</option>
                                    <option value="whatsapp">WhatsApp</option>
                                    <option value="follow_up">Follow-up</option>
                                    <option value="note">Note</option>
                                </select>
                            </div>
                            <div class="col-md-5">
                                <input type="text" name="title" class="form-control form-control-sm" placeholder="Summary (e.g. Demo call with MD)">
                            </div>
                            <div class="col-md-2">
                                <input type="date" name="follow_up_date" class="form-control form-control-sm" title="Next Follow-up Date">
                            </div>
                            <div class="col-md-2">
                                <input type="time" name="follow_up_time" class="form-control form-control-sm" title="Next Follow-up Time">
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <input type="text" name="description" class="form-control form-control-sm" placeholder="Activity notes or discussion points...">
                            <button type="submit" class="btn btn-primary btn-sm text-nowrap">Log Activity</button>
                        </div>
                    </form>

                    <ul class="glx-timeline">
                        <?php foreach ($activities as $act):
                            $isOverdue = ! empty($act['follow_up_date']) && (int) $act['is_completed'] === 0 && $act['follow_up_date'] < $today;
                        ?>
                        <li class="glx-timeline-item">
                            <span class="glx-timeline-dot"></span>
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <span class="glx-badge glx-badge-neutral me-1"><?= esc(strtoupper((string) $act['activity_type'])) ?></span>
                                    <strong style="font-size:12.5px;"><?= esc($act['title']) ?></strong>
                                    <?php if (! empty($act['follow_up_date'])): ?>
                                        <span class="glx-badge <?= $act['is_completed'] ? 'glx-badge-success' : ($isOverdue ? 'glx-badge-error' : 'glx-badge-info') ?> ms-1">
                                            Follow-up: <?= esc($act['follow_up_date']) ?> <?= $isOverdue ? '(OVERDUE)' : ($act['is_completed'] ? '(DONE)' : '') ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <span class="glx-helper-text text-nowrap"><?= esc(crm_format_date($act['created_at'], 'd M, h:i A')) ?></span>
                            </div>
                            <?php if (! empty($act['description'])): ?>
                                <div class="mt-1" style="font-size:12px;color:var(--glx-text-secondary);"><?= esc($act['description']) ?></div>
                            <?php endif; ?>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- Quote / Line Items & Files -->
                <div class="tab-pane fade" id="tabDealItems">
                    <?php if (! $isLocked): ?>
                    <form id="dealItemForm" class="p-2 border rounded bg-light-subtle mb-3">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label">Item / Module <span class="text-danger">*</span></label>
                                <input type="text" name="item_name" class="form-control form-control-sm" placeholder="e.g. CIVIL ERP License" required>
                            </div>
                            <div class="col-4 col-md-2">
                                <label class="form-label">Qty</label>
                                <input type="number" name="quantity" class="form-control form-control-sm" value="1" min="0.01" step="0.01">
                            </div>
                            <div class="col-4 col-md-2">
                                <label class="form-label">Unit Price</label>
                                <input type="number" name="unit_price" class="form-control form-control-sm" value="0" min="0" step="0.01">
                            </div>
                            <div class="col-4 col-md-2">
                                <label class="form-label">Disc % / GST %</label>
                                <div class="d-flex gap-1">
                                    <input type="number" name="discount_percent" class="form-control form-control-sm" value="0" min="0" max="100" title="Discount %">
                                    <input type="number" name="gst_percent" class="form-control form-control-sm" value="18" min="0" max="100" title="GST %">
                                </div>
                            </div>
                            <div class="col-md-2">
                                <input type="hidden" name="sync_deal_value" value="1">
                                <button type="submit" class="btn btn-primary btn-sm w-100">Add Item</button>
                            </div>
                        </div>
                    </form>
                    <?php endif; ?>

                    <div class="glx-table-wrap mb-3">
                        <table class="table table-hover align-middle glx-mobile-cards">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Qty</th>
                                    <th>Unit Price</th>
                                    <th>Disc %</th>
                                    <th>GST %</th>
                                    <th>Line Total</th>
                                    <?php if (! $isLocked): ?><th class="text-end">Action</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($items === []): ?>
                                    <tr><td colspan="7" class="text-center glx-helper-text py-3">No quote line items added yet.</td></tr>
                                <?php else: foreach ($items as $it): ?>
                                    <tr>
                                        <td><?= esc($it['item_name']) ?></td>
                                        <td><?= esc((string) $it['quantity']) ?></td>
                                        <td><?= esc(crm_format_inr($it['unit_price'])) ?></td>
                                        <td><?= esc((string) $it['discount_percent']) ?>%</td>
                                        <td><?= esc((string) $it['gst_percent']) ?>%</td>
                                        <td class="fw-semibold"><?= esc(crm_format_inr($it['line_total'])) ?></td>
                                        <?php if (! $isLocked): ?>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-outline-danger btn-xs glx-del-item" data-item-id="<?= (int) $it['id'] ?>">Remove</button>
                                        </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <hr>
                    <h3 class="glx-section-title mb-2">Proposal &amp; Quotation Files</h3>
                    <form id="dealAttachForm" class="d-flex gap-2 mb-2" enctype="multipart/form-data">
                        <input type="file" name="file" class="form-control form-control-sm" required>
                        <button type="submit" class="btn btn-outline-secondary btn-sm text-nowrap">Upload</button>
                    </form>
                    <div class="d-flex flex-column gap-1">
                        <?php foreach ($attachments as $att): ?>
                            <a href="<?= esc($att['file_path']) ?>" target="_blank" class="p-2 border rounded d-flex justify-content-between align-items-center" style="font-size:12px;">
                                <span><?= esc($att['file_name']) ?></span>
                                <span class="glx-helper-text"><?= number_format(((int) $att['file_size']) / 1024, 1) ?> KB</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Related Tasks -->
                <div class="tab-pane fade" id="tabDealTasks">
                    <?= view('components/tm_related_tasks', ['entityType' => 'deal', 'entityId' => (int) $deal['id'], 'entityLabel' => $deal['title']]) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Right 35% Summary -->
    <div class="col-lg-4">
        <div class="glx-card mb-3">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Deal Summary</h2>
            </div>
            <div class="glx-card-body">
                <div class="glx-kv-row"><span class="glx-kv-label">Deal Code</span><span class="glx-kv-value"><?= esc($deal['deal_code']) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Stage</span><span class="glx-kv-value"><?= esc($deal['stage_name']) ?> (<?= (int) $deal['probability'] ?>%)</span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Deal Value</span><span class="glx-kv-value fw-bold"><?= esc(crm_format_inr($deal['deal_value'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Weighted Forecast</span><span class="glx-kv-value"><?= esc(crm_format_inr($deal['weighted_value'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Expected Close</span><span class="glx-kv-value"><?= esc($deal['expected_close_date'] ?: '-') ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Location</span><span class="glx-kv-value"><?= esc(trim(($deal['state_name'] ?? '') . ' / ' . ($deal['district_name'] ?? ''), ' /') ?: '-') ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Owner</span><span class="glx-kv-value"><?= esc($deal['owner_name'] ?: $deal['owner_username'] ?: '-') ?></span></div>
            </div>
        </div>

        <?php if ($salesOrder): ?>
        <div class="glx-card border-success">
            <div class="glx-card-header bg-success-subtle">
                <h2 class="glx-section-title text-success">Sales Order (<?= esc($salesOrder['order_code']) ?>)</h2>
            </div>
            <div class="glx-card-body">
                <div class="glx-kv-row"><span class="glx-kv-label">Final Value</span><span class="glx-kv-value fw-bold"><?= esc(crm_format_inr($salesOrder['final_deal_value'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Advance Paid</span><span class="glx-kv-value"><?= esc(crm_format_inr($salesOrder['advance_amount'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Balance Due</span><span class="glx-kv-value text-primary fw-bold"><?= esc(crm_format_inr($salesOrder['balance_due'])) ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">PO Number</span><span class="glx-kv-value"><?= esc($salesOrder['po_number'] ?: '-') ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Billing Status</span><span class="glx-kv-value"><?= esc(strtoupper((string) $salesOrder['status'])) ?></span></div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?= $this->include('deals/_close_modals') ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/deals.js"></script>
<script>
(function () {
    const dealId = <?= (int) $deal['id'] ?>;
    const dealObj = <?= json_encode(['id' => (int) $deal['id'], 'deal_code' => $deal['deal_code'], 'title' => $deal['title'], 'deal_value' => $deal['deal_value']]) ?>;

    GlopixcelDeals.bindCloseModals(function () {
        window.location.reload();
    });

    document.getElementById('btnDetailWon')?.addEventListener('click', () => GlopixcelDeals.openCloseWon(dealObj));
    document.getElementById('btnDetailLost')?.addEventListener('click', () => GlopixcelDeals.openCloseLost(dealObj));

    document.getElementById('btnReopenDeal')?.addEventListener('click', async function () {
        const res = await Glopixcel.apiFetch('/api/deals/' + dealId + '/reopen', { method: 'POST' });
        if (res.ok && res.data?.success) {
            Glopixcel.toast(res.data.message, 'success');
            window.location.reload();
        } else {
            Glopixcel.toast(res.data?.message || 'Unable to reopen deal.', 'error');
        }
    });

    document.querySelectorAll('.glx-stage-step-btn').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            if (this.disabled) return;
            if (Number(this.dataset.isWon) === 1) return GlopixcelDeals.openCloseWon(dealObj);
            if (Number(this.dataset.isLost) === 1) return GlopixcelDeals.openCloseLost(dealObj);
            const res = await Glopixcel.apiFetch('/api/deals/' + dealId + '/stage', {
                method: 'PATCH',
                body: JSON.stringify({ stage_id: Number(this.dataset.stageId) })
            });
            if (res.ok && res.data?.success) {
                Glopixcel.toast('Stage updated.', 'success');
                window.location.reload();
            } else {
                Glopixcel.toast(res.data?.message || 'Unable to update stage.', 'error');
            }
        });
    });

    document.getElementById('dealUpdateForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(this).entries());
        const res = await Glopixcel.apiFetch('/api/deals/' + dealId, {
            method: 'PATCH',
            body: JSON.stringify(payload)
        });
        if (res.ok && res.data?.success) {
            Glopixcel.toast(res.data.message, 'success');
            window.location.reload();
        } else {
            Glopixcel.toast(res.data?.message || 'Unable to update deal.', 'error');
        }
    });

    document.getElementById('dealActivityForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(this).entries());
        const res = await Glopixcel.apiFetch('/api/deals/' + dealId + '/activities', {
            method: 'POST',
            body: JSON.stringify(payload)
        });
        if (res.ok && res.data?.success) {
            Glopixcel.toast('Activity logged.', 'success');
            window.location.reload();
        } else {
            Glopixcel.toast(res.data?.message || 'Unable to log activity.', 'error');
        }
    });

    document.getElementById('dealItemForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(this).entries());
        const res = await Glopixcel.apiFetch('/api/deals/' + dealId + '/items', {
            method: 'POST',
            body: JSON.stringify(payload)
        });
        if (res.ok && res.data?.success) {
            Glopixcel.toast('Line item added & Deal Value synced.', 'success');
            window.location.reload();
        } else {
            Glopixcel.toast(res.data?.message || 'Unable to add item.', 'error');
        }
    });

    document.querySelectorAll('.glx-del-item').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const res = await Glopixcel.apiFetch('/api/deals/' + dealId + '/items/' + this.dataset.itemId + '?sync=1', {
                method: 'DELETE'
            });
            if (res.ok && res.data?.success) {
                Glopixcel.toast('Item removed.', 'success');
                window.location.reload();
            }
        });
    });

    document.getElementById('btnConvertDealClient')?.addEventListener('click', async function () {
        this.disabled = true;
        try {
            const res = await fetch('/api/deals/' + dealId + '/convert-client', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({})
            });
            const json = await res.json();
            if (!res.ok || !json.status) {
                alert(json.message || 'Could not convert deal to client.');
                this.disabled = false;
                return;
            }
            window.location.href = '/clients/view/' + json.data.id;
        } catch (err) {
            alert('Network error converting deal to client.');
            this.disabled = false;
        }
    });

    document.getElementById('dealAttachForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(this);
        const res = await Glopixcel.apiFetch('/api/deals/' + dealId + '/attachments', {
            method: 'POST',
            body: fd
        });
        if (res.ok && res.data?.success) {
            Glopixcel.toast('File uploaded.', 'success');
            window.location.reload();
        } else {
            Glopixcel.toast(res.data?.message || 'Upload failed.', 'error');
        }
    });
})();
</script>
<?= $this->endSection() ?>
