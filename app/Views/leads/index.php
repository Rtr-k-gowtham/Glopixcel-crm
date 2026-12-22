<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$user = crm_current_user();
$canCreate = $user?->can('crm.create') ?? false;
$canEdit   = $user?->can('crm.edit') ?? false;
$canDelete = $user?->can('crm.delete') ?? false;
$canImport = $user?->can('crm.import') ?? false;
$canExport = $user?->can('crm.export') ?? false;
?>

<div class="glx-page-header">
    <div class="d-flex align-items-center gap-2">
        <h1 class="glx-page-title">Lead Management</h1>
        <span class="glx-badge glx-badge-primary" id="glxLeadsTotalBadge"><?= esc((string) $totalCount) ?> total</span>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <?php if ($canExport): ?>
        <div class="dropdown">
            <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                <i data-lucide="download"></i> Download
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a href="#" class="dropdown-item glx-export-btn" data-format="xlsx"><i data-lucide="file-spreadsheet"></i> Export Excel (.xlsx)</a></li>
                <li><a href="#" class="dropdown-item glx-export-btn" data-format="csv"><i data-lucide="file-text"></i> Export CSV (.csv)</a></li>
            </ul>
        </div>
        <?php endif; ?>

        <?php if ($canImport): ?>
        <a href="/bulk-upload" class="btn btn-outline-secondary">
            <i data-lucide="upload-cloud"></i> Bulk Upload
        </a>
        <?php endif; ?>

        <?php if ($canCreate): ?>
        <a href="/leads/new" class="btn btn-primary">
            <i data-lucide="plus"></i> New Entry
        </a>
        <?php endif; ?>
    </div>
</div>

<div class="glx-card">
    <!-- Filter Toolbar -->
    <div class="glx-filter-bar">
        <div class="row g-2 align-items-center">
            <div class="col-md-3 col-lg-2">
                <input type="text" id="fltSearch" class="form-control" placeholder="Search company, phone, ID...">
            </div>
            <div class="col-md-3 col-lg-2">
                <select id="fltState" class="form-select glx-select2" data-allow-clear="true" data-placeholder="State">
                    <option value="">All States</option>
                    <?php foreach ($states as $st): ?>
                        <option value="<?= (int) $st['id'] ?>"><?= esc($st['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-lg-2">
                <select id="fltDistrict" class="form-select glx-select2" data-allow-clear="true" data-placeholder="District">
                    <option value="">All Districts</option>
                </select>
            </div>
            <div class="col-md-3 col-lg-1">
                <select id="fltLeadType" class="form-select glx-select2" data-allow-clear="true" data-placeholder="Lead Type">
                    <option value="">Lead Type</option>
                    <?php foreach ($leadTypes as $lt): ?>
                        <option value="<?= (int) $lt['id'] ?>"><?= esc($lt['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-lg-1">
                <select id="fltMeetingType" class="form-select glx-select2" data-allow-clear="true" data-placeholder="Meeting">
                    <option value="">Meeting</option>
                    <option value="Online">Online</option>
                    <option value="Offline">Offline</option>
                </select>
            </div>
            <div class="col-md-3 col-lg-2">
                <select id="fltProduct" class="form-select glx-select2" data-allow-clear="true" data-placeholder="Product">
                    <option value="">All Products</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"><?= esc($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-12 col-lg-2 d-flex align-items-center justify-content-lg-end gap-1">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#glxAdvFilters" title="Advanced Filters">
                    <i data-lucide="sliders-horizontal"></i> Filters
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnClearFilters" title="Clear Filters">
                    <i data-lucide="x"></i> Clear
                </button>
                <div class="dropdown">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Column Settings">
                        <i data-lucide="columns-3"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-end p-2" style="width:200px; max-height:300px; overflow-y:auto;">
                        <div class="fw-semibold px-1 mb-1" style="font-size:11.5px;">Visible Columns</div>
                        <?php
                        $colLabels = [
                            1 => 'Lead ID', 2 => 'Company Name', 3 => 'Phone Number', 4 => 'Contact Person',
                            5 => 'State', 6 => 'District', 7 => 'Email ID', 8 => 'Lead Type',
                            9 => 'Meeting Type', 10 => 'Follow-ups', 11 => 'Notes', 12 => 'Volume',
                            13 => 'Product', 14 => 'Next Meeting',
                        ];
                        $hiddenDefaultCols = [6, 7, 11, 12, 13];
                        foreach ($colLabels as $cIdx => $cLabel):
                        ?>
                        <label class="form-check d-flex align-items-center gap-2 px-1 py-1 mb-0" style="font-size:12px;cursor:pointer;">
                            <input type="checkbox" class="form-check-input mt-0 glx-col-toggle" data-col="<?= $cIdx ?>" <?= in_array($cIdx, $hiddenDefaultCols, true) ? '' : 'checked' ?>>
                            <span><?= esc($cLabel) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Advanced Filters Collapse -->
        <div class="collapse mt-2 pt-2 border-top" id="glxAdvFilters">
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label">Volume</label>
                    <select id="fltVolume" class="form-select glx-select2" data-allow-clear="true" data-placeholder="All Volumes">
                        <option value="">All Volumes</option>
                        <?php foreach ($volumes as $v): ?>
                            <option value="<?= (int) $v['id'] ?>"><?= esc($v['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Assigned User</label>
                    <select id="fltAssignedUser" class="form-select glx-select2" data-allow-clear="true" data-placeholder="All Users">
                        <option value="">All Users</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u['id'] ?>"><?= esc($u['full_name'] ?: $u['username']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date From</label>
                    <input type="text" id="fltDateFrom" class="form-control glx-datepicker" placeholder="YYYY-MM-DD">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date To</label>
                    <input type="text" id="fltDateTo" class="form-control glx-datepicker" placeholder="YYYY-MM-DD">
                </div>
            </div>
        </div>
    </div>

    <!-- Bulk Action Bar -->
    <div class="px-3 py-2 bg-light border-bottom d-none d-flex align-items-center justify-content-between flex-wrap gap-2" id="glxBulkBar">
        <div class="d-flex align-items-center gap-2">
            <span class="fw-semibold" style="font-size:12.5px;"><span id="glxBulkCount">0</span> lead(s) selected</span>
        </div>
        <div class="d-flex align-items-center gap-2">
            <?php if ($canEdit): ?>
            <select id="bulkAssignUser" class="form-select" style="width:170px;height:28px;font-size:12px;">
                <option value="">Assign to user...</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?= (int) $u['id'] ?>"><?= esc($u['full_name'] ?: $u['username']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnBulkAssign">Assign</button>
            <?php endif; ?>
            <?php if ($canDelete): ?>
            <button type="button" class="btn btn-danger btn-sm" id="btnBulkDelete"><i data-lucide="trash-2"></i> Delete Selected</button>
            <?php endif; ?>
        </div>
    </div>

    <!-- DataTable -->
    <div class="p-2">
        <div class="glx-table-wrap">
            <table id="glxLeadsTable" class="table table-hover align-middle glx-sticky-table glx-leads-table glx-mobile-cards w-100">
            <thead>
                <tr>
                    <th style="width:34px;" class="text-center"><input type="checkbox" class="form-check-input" id="glxSelectAllLeads"></th>
                    <th>Lead ID</th>
                    <th>Company Name</th>
                    <th>Phone Number</th>
                    <th>Contact Person</th>
                    <th>State</th>
                    <th>District</th>
                    <th>Email ID</th>
                    <th>Lead Type</th>
                    <th>Meeting Type</th>
                    <th>Follow-ups</th>
                    <th>Notes</th>
                    <th>Volume</th>
                    <th>Product</th>
                    <th>Next Meeting</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Quick Follow-up Drawer -->
<div class="offcanvas offcanvas-end glx-offcanvas-compact" tabindex="-1" id="quickFollowUpDrawer">
    <div class="offcanvas-header border-bottom py-2 px-3">
        <div>
            <h5 class="offcanvas-title glx-section-title">Add Follow-up</h5>
            <div class="glx-helper-text" id="qfuCompanyLabel"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-3">
        <form id="quickFollowUpForm">
            <input type="hidden" name="lead_id">
            <div class="mb-2">
                <label class="form-label">Follow-up Date <span class="text-danger">*</span></label>
                <input type="text" name="follow_up_date" class="form-control glx-datepicker" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="mb-2">
                <label class="form-label">Follow-up Time</label>
                <input type="text" name="follow_up_time" class="form-control glx-timepicker" placeholder="HH:MM">
            </div>
            <div class="mb-2">
                <label class="form-label">Assigned User</label>
                <select name="assigned_user_id" class="form-select">
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === (int) auth('session')->id() ? 'selected' : '' ?>>
                            <?= esc($u['full_name'] ?: $u['username']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-2">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                    <option value="Pending">Pending</option>
                    <option value="Completed">Completed</option>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-control" placeholder="Discussion points or next steps..."></textarea>
            </div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="offcanvas">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Follow-up</button>
            </div>
        </form>
    </div>
</div>

<!-- Quick Meeting Modal -->
<div class="modal fade glx-modal-compact" id="quickMeetingModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Schedule Meeting</h5>
                    <div class="glx-helper-text" id="qmtCompanyLabel"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="quickMeetingForm">
                <div class="modal-body">
                    <input type="hidden" name="lead_id">
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Meeting Type <span class="text-danger">*</span></label>
                            <select name="meeting_type" id="qmtMeetingType" class="form-select">
                                <option value="Online">Online</option>
                                <option value="Offline">Offline</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Assigned User</label>
                            <select name="assigned_user_id" class="form-select">
                                <?php foreach ($users as $u): ?>
                                    <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === (int) auth('session')->id() ? 'selected' : '' ?>>
                                        <?= esc($u['full_name'] ?: $u['username']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Date <span class="text-danger">*</span></label>
                            <input type="text" name="meeting_date" class="form-control glx-datepicker" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Time</label>
                            <input type="text" name="meeting_time" class="form-control glx-timepicker" value="11:00">
                        </div>
                    </div>
                    <div class="mb-2" id="qmtLinkGroup">
                        <label class="form-label">Meeting Link <span class="text-danger">*</span></label>
                        <input type="url" name="meeting_link" class="form-control" placeholder="https://meet.google.com/...">
                    </div>
                    <div class="mb-2 d-none" id="qmtLocationGroup">
                        <label class="form-label">Meeting Location <span class="text-danger">*</span></label>
                        <input type="text" name="meeting_location" class="form-control" placeholder="Office address">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Agenda</label>
                        <input type="text" name="agenda" class="form-control" placeholder="Demo / Commercial discussion">
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" style="min-height:64px;"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Schedule Meeting</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?= $this->include('leads/_convert_deal_modal') ?>
<?= $this->include('meetings/_schedule_drawer', ['leads' => $drawerLeads ?? [], 'users' => $users ?? [], 'googleAccounts' => $googleAccounts ?? [], 'settings' => $meetingSettings ?? []]) ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/gmeet-meetings.js?v=<?= @filemtime(FCPATH . 'assets/js/gmeet-meetings.js') ?: '1' ?>"></script>
<script src="/assets/js/leads.js?v=<?= @filemtime(FCPATH . 'assets/js/leads.js') ?: '1' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.GlopixcelGMeet) GlopixcelGMeet.init({ onSaved: () => $('#glxLeadsTable').DataTable().ajax.reload(null, false) });
});
GlopixcelLeads.initIndex({
    canEdit: <?= json_encode($canEdit) ?>,
    canDelete: <?= json_encode($canDelete) ?>,
    pageLength: <?= (int) (setting('Crm.defaultRowsPerPage') ?: 25) ?>
});
</script>
<?= $this->endSection() ?>
