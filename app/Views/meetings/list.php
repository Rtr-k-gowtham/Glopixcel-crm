<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?= $this->include('meetings/_nav') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title"><?= esc($title) ?></h1>
        <p class="glx-page-subtitle">Manage Google Meet conferences, calendar invites, WhatsApp confirmations, reschedules &amp; outcomes.</p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="/meetings/calendar" class="btn btn-outline-secondary btn-sm"><i data-lucide="calendar"></i> Calendar View</a>
        <?php if (crm_current_user()?->can('meetings.export')): ?>
            <a href="/meetings/export?<?= http_build_query($filters) ?>" class="btn btn-outline-secondary btn-sm"><i data-lucide="download"></i> Export CSV</a>
        <?php endif; ?>
        <?php if (crm_current_user()?->can('meetings.create')): ?>
            <button type="button" class="btn btn-primary btn-sm" id="btnListScheduleMeeting">
                <i data-lucide="video"></i> Schedule Meeting
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Scope Quick Tabs + Filters -->
<div class="glx-card mb-3 p-2">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-2 mb-2 border-bottom">
        <div class="d-flex flex-wrap gap-1">
            <?php
            $scopes = [
                'all' => 'All', 'mine' => 'My Meetings', 'today' => 'Today',
                'upcoming' => 'Upcoming', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
            ];
            foreach ($scopes as $k => $lbl):
                $active = ($scope ?? 'all') === $k;
            ?>
                <a href="/meetings/list?scope=<?= esc($k) ?>" class="btn btn-sm <?= $active ? 'btn-primary' : 'btn-outline-secondary' ?>" style="height:28px;font-size:12px;">
                    <?= esc($lbl) ?>
                </a>
            <?php endforeach; ?>
        </div>
        <div class="glx-helper-text"><?= count($meetings) ?> meeting(s) shown</div>
    </div>

    <form method="get" action="/meetings/list" class="d-flex flex-wrap align-items-center gap-2">
        <input type="hidden" name="scope" value="<?= esc((string) ($scope ?? 'all')) ?>">
        <input type="text" name="search" value="<?= esc((string) ($filters['search'] ?? '')) ?>" class="form-control form-control-sm" style="width:190px;" placeholder="Search code, title, lead...">
        <select name="employee_id" class="form-select form-select-sm" style="width:155px;">
            <option value="">All Organizers</option>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int) $u['id'] ?>" <?= (string) ($filters['employee_id'] ?? '') === (string) $u['id'] ? 'selected' : '' ?>>
                    <?= esc($u['full_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="meeting_status" class="form-select form-select-sm" style="width:140px;">
            <option value="">All Statuses</option>
            <?php foreach (['Draft', 'Scheduled', 'Rescheduled', 'Pending Confirmation', 'Completed', 'Cancelled', 'No Show'] as $st): ?>
                <option value="<?= esc($st) ?>" <?= (string) ($filters['meeting_status'] ?? '') === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="date_from" value="<?= esc((string) ($filters['date_from'] ?? '')) ?>" class="form-control form-control-sm" style="width:132px;">
        <input type="date" name="date_to" value="<?= esc((string) ($filters['date_to'] ?? '')) ?>" class="form-control form-control-sm" style="width:132px;">
        <button type="submit" class="btn btn-outline-primary btn-sm">Filter</button>
        <a href="/meetings/list?scope=<?= esc((string) ($scope ?? 'all')) ?>" class="btn btn-outline-secondary btn-sm">Clear</a>
    </form>
</div>

<!-- Meetings Data Table -->
<div class="glx-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0" id="crmMeetingsTable" style="font-size:12.5px;">
            <thead>
                <tr>
                    <th>Meeting ID</th>
                    <th>Lead / Client</th>
                    <th>Meeting Title &amp; Type</th>
                    <th>Date &amp; Time</th>
                    <th>Organizer</th>
                    <th>Meet Link / Mode</th>
                    <th>Status</th>
                    <th>Outcome</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($meetings)): ?>
                    <tr><td colspan="9" class="text-center glx-helper-text py-4">No meetings match your filter criteria.</td></tr>
                <?php else: foreach ($meetings as $m):
                    $tz  = new \DateTimeZone((string) ($m['timezone'] ?: 'Asia/Kolkata'));
                    $loc = (new \DateTimeImmutable((string) $m['start_datetime'], new \DateTimeZone('UTC')))->setTimezone($tz);
                    $badgeClass = match ($m['meeting_status']) {
                        'Completed'            => 'glx-badge-success',
                        'Cancelled'            => 'glx-badge-error',
                        'Pending Confirmation', 'Draft' => 'glx-badge-warning',
                        'Rescheduled'          => 'glx-badge-primary',
                        default                => 'glx-badge-info',
                    };
                ?>
                    <tr>
                        <td>
                            <a href="/meetings/<?= (int) $m['id'] ?>" class="fw-semibold text-decoration-none"><?= esc($m['meeting_number']) ?></a>
                        </td>
                        <td>
                            <a href="/leads/view/<?= (int) $m['lead_id'] ?>" class="fw-medium text-decoration-none text-dark d-block text-truncate" style="max-width:170px;">
                                <?= esc($m['company_name']) ?>
                            </a>
                            <div class="glx-helper-text"><?= esc(($m['contact_person'] ?: $m['lead_code']) . ($m['phone_number'] ? ' · ' . $m['phone_number'] : '')) ?></div>
                        </td>
                        <td>
                            <div class="fw-medium text-truncate" style="max-width:190px;"><?= esc($m['meeting_title']) ?></div>
                            <div class="glx-helper-text"><?= esc($m['meeting_type']) ?> · <?= (int) $m['duration_minutes'] ?>m</div>
                        </td>
                        <td>
                            <div class="fw-medium"><?= esc($loc->format('d M Y')) ?></div>
                            <div class="glx-helper-text"><?= esc($loc->format('h:i A')) ?> (<?= esc($tz->getName()) ?>)</div>
                        </td>
                        <td><?= esc($m['organizer_name'] ?: 'Team') ?></td>
                        <td>
                            <?php if (! empty($m['google_meet_link'])): ?>
                                <div class="d-flex align-items-center gap-1">
                                    <a href="<?= esc($m['google_meet_link']) ?>" target="_blank" class="btn btn-primary btn-sm py-0 px-2" style="height:24px;font-size:11px;">
                                        <i data-lucide="video" style="width:12px;height:12px;"></i> Join
                                    </a>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1" data-gm-copy="<?= esc($m['google_meet_link']) ?>" title="Copy Meet Link" style="height:24px;">
                                        <i data-lucide="copy" style="width:12px;height:12px;"></i>
                                    </button>
                                </div>
                            <?php elseif ($m['meeting_mode'] === 'Offline'): ?>
                                <span class="glx-badge glx-badge-neutral">Offline: <?= esc($m['meeting_location'] ?: 'In-Person') ?></span>
                            <?php else: ?>
                                <span class="glx-badge glx-badge-warning"><?= esc($m['conference_status'] ?: $m['meeting_mode']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><span class="glx-badge <?= esc($badgeClass) ?>"><?= esc($m['meeting_status']) ?></span></td>
                        <td><?= ! empty($m['meeting_outcome']) ? '<span class="glx-badge glx-badge-neutral">' . esc($m['meeting_outcome']) . '</span>' : '<span class="glx-helper-text">—</span>' ?></td>
                        <td class="text-end">
                            <div class="dropdown">
                                <button class="btn btn-outline-secondary btn-sm py-0 px-2 dropdown-toggle" type="button" data-bs-toggle="dropdown" style="height:26px;font-size:11.5px;">
                                    Actions
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end" style="font-size:12px;">
                                    <li><a class="dropdown-item" href="/meetings/<?= (int) $m['id'] ?>">View Meeting Details</a></li>
                                    <?php if (! empty($m['google_meet_link'])): ?>
                                        <li><a class="dropdown-item" href="<?= esc($m['google_meet_link']) ?>" target="_blank">Join Google Meet</a></li>
                                        <li><button type="button" class="dropdown-item" data-gm-copy="<?= esc($m['google_meet_link']) ?>">Copy Meet Link</button></li>
                                    <?php endif; ?>
                                    <?php if (crm_current_user()?->can('meetings.send_invitation')): ?>
                                        <li><button type="button" class="dropdown-item" data-gm-whatsapp="<?= (int) $m['id'] ?>">Send via WhatsApp</button></li>
                                        <li><button type="button" class="dropdown-item" data-gm-email="<?= (int) $m['id'] ?>">Send Email Invite</button></li>
                                    <?php endif; ?>
                                    <?php if (! in_array($m['meeting_status'], ['Cancelled', 'Completed'], true)): ?>
                                        <li><hr class="dropdown-divider"></li>
                                        <?php if (crm_current_user()?->can('meetings.edit')): ?>
                                            <li><button type="button" class="dropdown-item" data-gm-outcome="<?= (int) $m['id'] ?>" data-dur="<?= (int) $m['duration_minutes'] ?>">Complete &amp; Record Outcome</button></li>
                                        <?php endif; ?>
                                        <?php if (crm_current_user()?->can('meetings.reschedule')): ?>
                                            <li><button type="button" class="dropdown-item" data-gm-reschedule="<?= (int) $m['id'] ?>" data-date="<?= esc($loc->format('Y-m-d')) ?>" data-time="<?= esc($loc->format('H:i')) ?>" data-dur="<?= (int) $m['duration_minutes'] ?>">Reschedule</button></li>
                                        <?php endif; ?>
                                        <?php if (crm_current_user()?->can('meetings.cancel')): ?>
                                            <li><button type="button" class="dropdown-item text-danger" data-gm-cancel="<?= (int) $m['id'] ?>">Cancel Meeting</button></li>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </ul>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?= $this->include('meetings/_schedule_drawer') ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/gmeet-meetings.js?v=<?= @filemtime(FCPATH . 'assets/js/gmeet-meetings.js') ?: '1' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    GlopixcelGMeet.init();
    document.getElementById('btnListScheduleMeeting')?.addEventListener('click', () => GlopixcelGMeet.openDrawer());
});
</script>
<?= $this->endSection() ?>
