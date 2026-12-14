<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Follow-ups</h1>
        <p class="glx-page-subtitle">Track due calls, reschedule reminders, and preserve complete interaction history.</p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <div class="btn-group" role="group">
            <button type="button" class="btn btn-outline-secondary active btn-soft-primary" id="btnFuListView">
                <i data-lucide="list"></i> List
            </button>
            <button type="button" class="btn btn-outline-secondary" id="btnFuCalendarView">
                <i data-lucide="calendar"></i> Calendar
            </button>
        </div>
        <button type="button" class="btn btn-primary" id="btnAddFollowUp">
            <i data-lucide="plus"></i> Add Follow-up
        </button>
    </div>
</div>

<!-- Inline Summary Counters -->
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <button type="button" class="glx-counter-pill glx-fu-pill" data-bucket="today">
        <span>Today</span>
        <span class="glx-counter-num" id="cntToday" style="color:var(--glx-warning);"><?= (int) $counters['today'] ?></span>
    </button>
    <button type="button" class="glx-counter-pill glx-fu-pill" data-bucket="upcoming">
        <span>Upcoming</span>
        <span class="glx-counter-num" id="cntUpcoming" style="color:var(--glx-info);"><?= (int) $counters['upcoming'] ?></span>
    </button>
    <button type="button" class="glx-counter-pill glx-fu-pill" data-bucket="overdue">
        <span>Overdue</span>
        <span class="glx-counter-num" id="cntOverdue" style="color:var(--glx-error);"><?= (int) $counters['overdue'] ?></span>
    </button>
    <button type="button" class="glx-counter-pill glx-fu-pill" data-bucket="completed">
        <span>Completed</span>
        <span class="glx-counter-num" id="cntCompleted" style="color:var(--glx-success);"><?= (int) $counters['completed'] ?></span>
    </button>
</div>

<!-- List View -->
<div class="glx-card" id="fuListSection">
    <div class="glx-filter-bar d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <input type="text" id="fuSearch" class="form-control" style="width:230px;" placeholder="Search company, contact, phone...">
            <select id="fuUserFilter" class="form-select" style="width:180px;">
                <option value="">All Assigned Users</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?= (int) $u['id'] ?>"><?= esc($u['full_name'] ?: $u['username']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <span class="glx-helper-text">Overdue status is calculated dynamically from scheduled date &amp; time.</span>
    </div>

    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Company Name</th>
                    <th>Contact Person</th>
                    <th>Phone Number</th>
                    <th>Follow-up Date</th>
                    <th>Time</th>
                    <th>Lead Type</th>
                    <th>Assigned User</th>
                    <th>Status</th>
                    <th>Notes</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="fuTbody">
                <tr><td colspan="10" class="text-center glx-helper-text py-4">Loading follow-ups...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Calendar View -->
<div class="glx-card d-none" id="fuCalendarSection">
    <div class="glx-card-body">
        <div id="fuCalendar"></div>
    </div>
</div>

<!-- 420px Offcanvas Drawer -->
<div class="offcanvas offcanvas-end glx-offcanvas-compact" tabindex="-1" id="fuOffcanvas">
    <div class="offcanvas-header border-bottom py-2 px-3">
        <h5 class="offcanvas-title glx-section-title" id="fuDrawerTitle">Add Follow-up</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-3">
        <form id="fuForm">
            <input type="hidden" name="id">
            <div class="mb-2" id="fuLeadSelectWrap">
                <label class="form-label">Select Lead <span class="text-danger">*</span></label>
                <select name="lead_id" id="fuLeadId" class="form-select glx-select2" data-placeholder="Search Lead..." required>
                    <option value="">Select Lead</option>
                    <?php foreach ($leads as $l): ?>
                        <option value="<?= (int) $l['id'] ?>"><?= esc($l['company_name']) ?> (<?= esc($l['lead_code']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="form-label">Follow-up Date <span class="text-danger">*</span></label>
                    <input type="text" name="follow_up_date" class="form-control glx-datepicker" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-6">
                    <label class="form-label">Follow-up Time</label>
                    <input type="text" name="follow_up_time" class="form-control glx-timepicker" placeholder="HH:MM">
                </div>
            </div>
            <div class="row g-2 mb-2">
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
                <div class="col-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="Pending">Pending</option>
                        <option value="Completed">Completed</option>
                        <option value="Cancelled">Cancelled</option>
                    </select>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-control" placeholder="Call outcomes, next commitments..."></textarea>
            </div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="offcanvas">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Follow-up</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/followups.js"></script>
<script>
GlopixcelFollowUps.init();
</script>
<?= $this->endSection() ?>
