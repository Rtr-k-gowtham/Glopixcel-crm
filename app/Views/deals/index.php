<?= $this->extend('layouts/app') ?>

<?= $this->section('styles') ?>
<style>
.glx-kanban-board {
    display: flex;
    gap: 12px;
    overflow-x: auto;
    padding-bottom: 10px;
    align-items: flex-start;
    -webkit-overflow-scrolling: touch;
}
.glx-kanban-col {
    flex: 0 0 285px;
    min-width: 270px;
    background: #F8FAFC;
    border: 1px solid var(--glx-border);
    border-radius: var(--glx-radius-lg);
    display: flex;
    flex-direction: column;
    max-height: calc(100vh - 275px);
}
.glx-kanban-col.drag-over {
    border-color: var(--glx-primary);
    background: #FAF5FF;
}
.glx-kanban-col-head {
    padding: 10px 12px;
    border-bottom: 1px solid var(--glx-border);
    background: var(--glx-surface);
    border-top-left-radius: var(--glx-radius-lg);
    border-top-right-radius: var(--glx-radius-lg);
}
.glx-kanban-col-body {
    padding: 8px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-height: 90px;
}
.glx-deal-card {
    background: var(--glx-surface);
    border: 1px solid var(--glx-border);
    border-radius: var(--glx-radius);
    padding: 10px;
    cursor: grab;
    box-shadow: var(--glx-shadow-xs);
    transition: border-color 0.12s ease, transform 0.1s ease;
}
.glx-deal-card:hover {
    border-color: #CBD5E1;
}
.glx-deal-card.dragging {
    opacity: 0.55;
    transform: scale(0.98);
}
.glx-deal-card.is-locked {
    cursor: pointer;
    background: #FAFBFC;
}
.glx-fu-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;
    flex-shrink: 0;
}
.glx-fu-dot.scheduled { background: #16A34A; }
.glx-fu-dot.none { background: #D97706; }
.glx-fu-dot.overdue { background: #DC2626; }
@media (max-width: 767.98px) {
    .glx-kanban-col {
        flex: 0 0 84vw;
        max-height: none;
    }
}
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$user      = crm_current_user();
$canCreate = $user?->can('crm.create') ?? false;
$canEdit   = $user?->can('crm.edit') ?? false;
$currUid   = (int) (auth('session')->id() ?? 0);
?>

<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Deals &amp; Pipeline</h1>
        <p class="glx-page-subtitle">Track opportunities from qualification to closed-won sales orders.</p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <div class="btn-group" role="group">
            <button type="button" class="btn btn-outline-secondary active btn-soft-primary" id="btnViewKanban">
                <i data-lucide="columns-3"></i> Kanban
            </button>
            <button type="button" class="btn btn-outline-secondary" id="btnViewList">
                <i data-lucide="list"></i> List
            </button>
        </div>
        <?php if ($canCreate): ?>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newDealModal">
            <i data-lucide="plus"></i> New Deal
        </button>
        <?php endif; ?>
    </div>
</div>

<!-- Top KPI Summary Bar -->
<div class="row g-2 mb-3">
    <div class="col-6 col-lg-3">
        <div class="glx-kpi-card">
            <div class="glx-kpi-top">
                <span class="glx-kpi-label">Open Pipeline Value</span>
                <span class="glx-kpi-icon" style="background:var(--glx-primary-light);color:var(--glx-primary);"><i data-lucide="indian-rupee"></i></span>
            </div>
            <div class="glx-kpi-value" id="kpiOpenPipeline">&#8377;0</div>
            <div class="glx-kpi-sub" id="kpiTotalDeals">0 active deals</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="glx-kpi-card">
            <div class="glx-kpi-top">
                <span class="glx-kpi-label">Weighted Forecast</span>
                <span class="glx-kpi-icon" style="background:var(--glx-info-bg);color:var(--glx-info);"><i data-lucide="trending-up"></i></span>
            </div>
            <div class="glx-kpi-value" id="kpiWeightedForecast">&#8377;0</div>
            <div class="glx-kpi-sub">Stage-probability weighted</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="glx-kpi-card">
            <div class="glx-kpi-top">
                <span class="glx-kpi-label">Closed Won Revenue</span>
                <span class="glx-kpi-icon" style="background:var(--glx-success-bg);color:var(--glx-success);"><i data-lucide="award"></i></span>
            </div>
            <div class="glx-kpi-value" id="kpiClosedWon">&#8377;0</div>
            <div class="glx-kpi-sub" id="kpiWonCount">0 won deals</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="glx-kpi-card">
            <div class="glx-kpi-top">
                <span class="glx-kpi-label">Win Rate</span>
                <span class="glx-kpi-icon" style="background:var(--glx-warning-bg);color:var(--glx-warning);"><i data-lucide="percent"></i></span>
            </div>
            <div class="glx-kpi-value" id="kpiWinRate">0%</div>
            <div class="glx-kpi-sub" id="kpiLostCount">0 lost deals</div>
        </div>
    </div>
</div>

<!-- Filter Bar -->
<div class="glx-card mb-3">
    <div class="glx-filter-bar">
        <div class="row g-2 align-items-center">
            <div class="col-12 col-sm-6 col-lg-3">
                <input type="text" id="dlSearch" class="form-control" placeholder="Search deal title, company, code...">
            </div>
            <div class="col-6 col-sm-3 col-lg-2">
                <select id="dlOwner" class="form-select">
                    <option value="">All Owners</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u['id'] ?>"><?= esc($u['full_name'] ?: $u['username']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-sm-3 col-lg-2">
                <select id="dlProduct" class="form-select">
                    <option value="">All Products</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"><?= esc($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-sm-4 col-lg-2">
                <select id="dlDistrict" class="form-select">
                    <option value="">All Districts</option>
                    <?php foreach ($districts as $dt): ?>
                        <option value="<?= (int) $dt['id'] ?>"><?= esc($dt['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-sm-4 col-lg-1">
                <select id="dlVolume" class="form-select">
                    <option value="">Volume</option>
                    <?php foreach ($volumes as $v): ?>
                        <option value="<?= (int) $v['id'] ?>"><?= esc($v['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-sm-4 col-lg-2 d-flex gap-1 justify-content-lg-end">
                <input type="date" id="dlDateFrom" class="form-control" title="Close Date From">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnDlClear" title="Clear Filters"><i data-lucide="x"></i></button>
            </div>
        </div>
    </div>
</div>

<!-- Kanban Board View -->
<div id="dealsKanbanSection">
    <div class="glx-kanban-board" id="dealsKanbanBoard">
        <div class="p-4 glx-helper-text">Loading pipeline...</div>
    </div>
</div>

<!-- List View -->
<div class="glx-card d-none" id="dealsListSection">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Deal Code</th>
                    <th>Deal Title</th>
                    <th>Company</th>
                    <th>Product</th>
                    <th>Stage</th>
                    <th>Deal Value</th>
                    <th>Weighted</th>
                    <th>Close Date</th>
                    <th>Owner</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="dealsListTbody">
                <tr><td colspan="11" class="text-center glx-helper-text py-4">Loading deals...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- New Deal Modal -->
<div class="modal fade" id="newDealModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create New Deal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="newDealForm">
                <input type="hidden" name="converted_client_id" id="dlConvertedClientId">
                <input type="hidden" name="lead_id" id="dlSourceLeadId">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Client (Optional — from Client Master)</label>
                        <select id="dlClientSelect" class="form-select">
                            <option value="">-- New / Standalone Deal --</option>
                            <?php foreach ($clients ?? [] as $cl): ?>
                                <option value="<?= (int) $cl['id'] ?>"
                                    data-company="<?= esc($cl['company_name']) ?>"
                                    data-contact="<?= esc($cl['contact_person'] ?? '') ?>"
                                    data-phone="<?= esc($cl['phone_number'] ?? '') ?>"
                                    data-email="<?= esc($cl['email'] ?? '') ?>"
                                    data-state="<?= (int) ($cl['state_id'] ?? 0) ?>"
                                    data-district="<?= (int) ($cl['district_id'] ?? 0) ?>"
                                    data-lead="<?= (int) ($cl['source_lead_id'] ?? 0) ?>">
                                    <?= esc($cl['client_code'] . ' — ' . $cl['company_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-7">
                            <label class="form-label">Deal Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="dlTitleInput" class="form-control" placeholder="e.g. Acme Corp - CIVIL ERP" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" name="company_name" id="dlCompanyInput" class="form-control" required>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label">Deal Value (&#8377;) <span class="text-danger">*</span></label>
                            <input type="number" name="deal_value" class="form-control" min="0" step="0.01" value="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Pipeline Stage</label>
                            <select name="stage_id" class="form-select">
                                <?php foreach ($stages as $st): if ((int) $st['is_won'] === 1 || (int) $st['is_lost'] === 1) continue; ?>
                                    <option value="<?= (int) $st['id'] ?>"><?= esc($st['name']) ?> (<?= (int) $st['probability'] ?>%)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Expected Close Date</label>
                            <input type="date" name="expected_close_date" class="form-control">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label">Contact Person</label>
                            <input type="text" name="contact_person" id="dlContactInput" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Phone Number</label>
                            <input type="text" name="phone_number" id="dlPhoneInput" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Email ID</label>
                            <input type="email" name="email" id="dlEmailInput" class="form-control">
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-3">
                            <label class="form-label">Product</label>
                            <select name="product_id" class="form-select">
                                <option value="">Select Product</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?= (int) $p['id'] ?>"><?= esc($p['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Volume</label>
                            <select name="volume_id" class="form-select">
                                <option value="">Select Volume</option>
                                <?php foreach ($volumes as $v): ?>
                                    <option value="<?= (int) $v['id'] ?>"><?= esc($v['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Meeting Type</label>
                            <select name="meeting_type" class="form-select">
                                <option value="Online">Online</option>
                                <option value="Offline">Offline</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Owner</label>
                            <select name="owner_id" class="form-select">
                                <?php foreach ($users as $u): ?>
                                    <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === $currUid ? 'selected' : '' ?>>
                                        <?= esc($u['full_name'] ?: $u['username']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <label class="form-label">State</label>
                            <select name="state_id" id="newDealState" class="form-select">
                                <option value="">Select State</option>
                                <?php foreach ($states as $st): ?>
                                    <option value="<?= (int) $st['id'] ?>"><?= esc($st['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">District</label>
                            <select name="district_id" id="newDealDistrict" class="form-select">
                                <option value="">Select District</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" style="min-height:60px;"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Deal</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?= $this->include('deals/_close_modals') ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/deals.js"></script>
<script>
GlopixcelDeals.initIndex({
    canEdit: <?= json_encode($canEdit) ?>,
    stages: <?= json_encode($stages) ?>
});

document.getElementById('dlClientSelect')?.addEventListener('change', async function () {
    const opt = this.options[this.selectedIndex];
    const cid = this.value;
    document.getElementById('dlConvertedClientId').value = cid || '';
    if (!cid || !opt) {
        document.getElementById('dlSourceLeadId').value = '';
        return;
    }
    document.getElementById('dlCompanyInput').value = opt.dataset.company || '';
    if (!document.getElementById('dlTitleInput').value.trim()) {
        document.getElementById('dlTitleInput').value = opt.dataset.company || '';
    }
    document.getElementById('dlContactInput').value = opt.dataset.contact || '';
    document.getElementById('dlPhoneInput').value   = opt.dataset.phone || '';
    document.getElementById('dlEmailInput').value   = opt.dataset.email || '';
    document.getElementById('dlSourceLeadId').value = (opt.dataset.lead && opt.dataset.lead !== '0') ? opt.dataset.lead : '';
    const stId = opt.dataset.state && opt.dataset.state !== '0' ? opt.dataset.state : '';
    const distId = opt.dataset.district && opt.dataset.district !== '0' ? opt.dataset.district : '';
    const stEl = document.getElementById('newDealState');
    const dtEl = document.getElementById('newDealDistrict');
    if (stEl) {
        stEl.value = stId;
        if (stId && dtEl && window.Glopixcel?.loadDistricts) {
            await Glopixcel.loadDistricts(stId, dtEl, distId);
        }
    }
});
</script>
<?= $this->endSection() ?>
