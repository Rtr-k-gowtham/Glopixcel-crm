<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Meetings</h1>
        <p class="glx-page-subtitle">Schedule online video demos and offline client visits with FullCalendar synchronization.</p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <div class="btn-group" role="group">
            <button type="button" class="btn btn-outline-secondary active btn-soft-primary" id="btnMtListView">
                <i data-lucide="list"></i> List
            </button>
            <button type="button" class="btn btn-outline-secondary" id="btnMtCalendarView">
                <i data-lucide="calendar"></i> Calendar
            </button>
        </div>
        <button type="button" class="btn btn-primary" id="btnAddMeeting">
            <i data-lucide="plus"></i> Schedule Meeting
        </button>
    </div>
</div>

<!-- List View -->
<div class="glx-card" id="mtListSection">
    <div class="glx-filter-bar d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2">
            <select id="mtFilterType" class="form-select" style="width:150px;">
                <option value="">All Types</option>
                <option value="Online">Online</option>
                <option value="Offline">Offline</option>
            </select>
            <select id="mtFilterStatus" class="form-select" style="width:150px;">
                <option value="">All Statuses</option>
                <option value="Scheduled">Scheduled</option>
                <option value="Completed">Completed</option>
                <option value="Cancelled">Cancelled</option>
            </select>
        </div>
        <span class="glx-helper-text">Click Calendar to view monthly or weekly schedule.</span>
    </div>

    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Company Name</th>
                    <th>Meeting Type</th>
                    <th>Date &amp; Time</th>
                    <th>Link / Location</th>
                    <th>Agenda</th>
                    <th>Assigned User</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="mtTbody">
                <tr><td colspan="8" class="text-center glx-helper-text py-4">Loading meetings...</td></tr>
            </tbody>
        </table>
    </div>
</div>

<!-- Calendar View -->
<div class="glx-card d-none" id="mtCalendarSection">
    <div class="glx-card-body">
        <div id="mtCalendar"></div>
    </div>
</div>

<!-- Meeting Modal -->
<div class="modal fade" id="mtModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:480px;">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="mtModalTitle">Schedule Meeting</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="mtForm">
                <div class="modal-body">
                    <input type="hidden" name="id">
                    <div class="mb-2">
                        <label class="form-label">Select Lead <span class="text-danger">*</span></label>
                        <select name="lead_id" id="mtLeadId" class="form-select glx-select2" data-placeholder="Search Lead..." required>
                            <option value="">Select Lead</option>
                            <?php foreach ($leads as $l): ?>
                                <option value="<?= (int) $l['id'] ?>"><?= esc($l['company_name']) ?> (<?= esc($l['lead_code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Meeting Type <span class="text-danger">*</span></label>
                            <select name="meeting_type" class="form-select">
                                <option value="Online">Online</option>
                                <option value="Offline">Offline</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="Scheduled">Scheduled</option>
                                <option value="Completed">Completed</option>
                                <option value="Cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <label class="form-label">Meeting Date <span class="text-danger">*</span></label>
                            <input type="text" name="meeting_date" class="form-control glx-datepicker" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label">Meeting Time</label>
                            <input type="text" name="meeting_time" class="form-control glx-timepicker" value="11:00">
                        </div>
                        <div class="col-4">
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
                    <div class="mb-2" id="mtLinkGroup">
                        <label class="form-label">Meeting Link <span class="text-danger">*</span></label>
                        <input type="url" name="meeting_link" class="form-control" placeholder="https://meet.google.com/...">
                    </div>
                    <div class="mb-2 d-none" id="mtLocationGroup">
                        <label class="form-label">Meeting Location <span class="text-danger">*</span></label>
                        <input type="text" name="meeting_location" class="form-control" placeholder="Client office address or venue">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Agenda</label>
                        <input type="text" name="agenda" class="form-control" placeholder="Product walkthrough & pricing review">
                    </div>
                    <div>
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" style="min-height:68px;" placeholder="Meeting prep notes..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Meeting</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/meetings.js"></script>
<script>
GlopixcelMeetings.init();
</script>
<?= $this->endSection() ?>
