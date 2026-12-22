<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$tz     = new \DateTimeZone((string) ($m['timezone'] ?: 'Asia/Kolkata'));
$startL = (new \DateTimeImmutable((string) $m['start_datetime'], new \DateTimeZone('UTC')))->setTimezone($tz);
$endL   = (new \DateTimeImmutable((string) $m['end_datetime'], new \DateTimeZone('UTC')))->setTimezone($tz);
$statusBadge = match ($m['meeting_status']) {
    'Completed'            => 'glx-badge-success',
    'Cancelled'            => 'glx-badge-error',
    'Pending Confirmation', 'Draft' => 'glx-badge-warning',
    'Rescheduled'          => 'glx-badge-primary',
    default                => 'glx-badge-info',
};
?>
<div class="glx-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="glx-page-title mb-0"><?= esc($m['meeting_title']) ?></h1>
            <span class="glx-badge glx-badge-neutral"><?= esc($m['meeting_number']) ?></span>
            <span class="glx-badge <?= esc($statusBadge) ?>"><?= esc($m['meeting_status']) ?></span>
            <?php if (! empty($m['meeting_outcome'])): ?>
                <span class="glx-badge glx-badge-success"><?= esc($m['meeting_outcome']) ?></span>
            <?php endif; ?>
        </div>
        <p class="glx-page-subtitle mb-0">
            Lead: <a href="/leads/view/<?= (int) $m['lead_id'] ?>" class="text-decoration-none fw-medium"><?= esc($m['company_name'] . ' (' . $m['lead_code'] . ')') ?></a>
            · Organizer: <?= esc($m['organizer_name'] ?: 'Team') ?>
        </p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <?php if (! empty($m['google_meet_link'])): ?>
            <a href="<?= esc($m['google_meet_link']) ?>" target="_blank" class="btn btn-primary btn-sm"><i data-lucide="video"></i> Join Google Meet</a>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-gm-copy="<?= esc($m['google_meet_link']) ?>"><i data-lucide="copy"></i> Copy Link</button>
        <?php endif; ?>
        <?php if (crm_current_user()?->can('meetings.send_invitation')): ?>
            <button type="button" class="btn btn-outline-success btn-sm" data-gm-whatsapp="<?= (int) $m['id'] ?>"><i data-lucide="message-circle"></i> Send WhatsApp</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" data-gm-email="<?= (int) $m['id'] ?>"><i data-lucide="mail"></i> Send Email</button>
        <?php endif; ?>
        <?php if (! in_array($m['meeting_status'], ['Cancelled', 'Completed'], true)): ?>
            <?php if (crm_current_user()?->can('meetings.reschedule')): ?>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-gm-reschedule="<?= (int) $m['id'] ?>" data-date="<?= esc($startL->format('Y-m-d')) ?>" data-time="<?= esc($startL->format('H:i')) ?>" data-dur="<?= (int) $m['duration_minutes'] ?>">Reschedule</button>
            <?php endif; ?>
            <?php if (crm_current_user()?->can('meetings.edit')): ?>
                <button type="button" class="btn btn-outline-primary btn-sm" data-gm-outcome="<?= (int) $m['id'] ?>" data-dur="<?= (int) $m['duration_minutes'] ?>">Record Outcome</button>
            <?php endif; ?>
            <?php if (crm_current_user()?->can('meetings.cancel')): ?>
                <button type="button" class="btn btn-outline-danger btn-sm" data-gm-cancel="<?= (int) $m['id'] ?>">Cancel</button>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3">
    <!-- Left Column -->
    <div class="col-12 col-lg-8">
        <!-- Meeting Overview -->
        <div class="glx-card p-3 mb-3" style="font-size:12.5px;">
            <div class="fw-semibold mb-2" style="font-size:13.5px;">Meeting &amp; Conference Details</div>
            <div class="row g-2">
                <div class="col-md-4"><span class="glx-helper-text d-block">Date &amp; Time</span><strong><?= esc($startL->format('d M Y, h:i A') . ' – ' . $endL->format('h:i A')) ?></strong></div>
                <div class="col-md-4"><span class="glx-helper-text d-block">Timezone / Duration</span><?= esc($tz->getName()) ?> · <?= (int) $m['duration_minutes'] ?> min</div>
                <div class="col-md-4"><span class="glx-helper-text d-block">Type / Mode</span><?= esc($m['meeting_type']) ?> · <?= esc($m['meeting_mode']) ?></div>
                <div class="col-md-6">
                    <span class="glx-helper-text d-block">Google Meet URL</span>
                    <?php if (! empty($m['google_meet_link'])): ?>
                        <a href="<?= esc($m['google_meet_link']) ?>" target="_blank" class="text-break"><?= esc($m['google_meet_link']) ?></a>
                    <?php else: ?>
                        <span class="text-muted">None (<?= esc($m['conference_status'] ?? 'manual') ?>)</span>
                    <?php endif; ?>
                </div>
                <div class="col-md-6">
                    <span class="glx-helper-text d-block">Google Calendar Event</span>
                    <?php if (! empty($m['google_event_id'])): ?>
                        <code><?= esc($m['google_event_id']) ?></code>
                        <?php if (! empty($m['google_calendar_link'])): ?>
                            · <a href="<?= esc($m['google_calendar_link']) ?>" target="_blank">Open in Google Calendar</a>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="text-muted">Not synced</span>
                    <?php endif; ?>
                </div>
                <div class="col-12">
                    <span class="glx-helper-text d-block">Agenda (Client-Visible)</span>
                    <div class="p-2 rounded bg-light"><?= nl2br(esc((string) ($m['meeting_description'] ?? $m['meeting_agenda'] ?? '—'))) ?></div>
                </div>
                <?php if (! empty($m['internal_notes'])): ?>
                    <div class="col-12">
                        <span class="glx-helper-text d-block">Internal CRM Notes (Private)</span>
                        <div class="p-2 rounded border" style="background:#FFFBEB;"><?= nl2br(esc((string) $m['internal_notes'])) ?></div>
                    </div>
                <?php endif; ?>
                <?php if (! empty($m['next_action']) || ! empty($m['client_feedback']) || ! empty($m['cancellation_reason'])): ?>
                    <div class="col-12">
                        <span class="glx-helper-text d-block"><?= ! empty($m['cancellation_reason']) ? 'Cancellation Reason' : 'Outcome / Next Action Summary' ?></span>
                        <div class="p-2 rounded bg-light"><?= nl2br(esc((string) ($m['cancellation_reason'] ?: ($m['next_action'] ?: $m['client_feedback'])))) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Notification & Reminder Delivery Logs -->
        <div class="glx-card mb-3">
            <div class="d-flex align-items-center justify-content-between p-2 px-3 border-bottom">
                <span class="fw-semibold" style="font-size:13px;">WhatsApp, Email &amp; Calendar Notification Logs (<?= count($m['notification_logs'] ?? []) ?>)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0" style="font-size:12px;">
                    <thead><tr><th>Channel</th><th>Recipient</th><th>Template</th><th>Status</th><th>Attempts</th><th>Sent At</th><th>Error</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        <?php if (empty($m['notification_logs'])): ?>
                            <tr><td colspan="8" class="text-center glx-helper-text py-3">No notifications dispatched yet.</td></tr>
                        <?php else: foreach ($m['notification_logs'] as $nl):
                            $nb = match ($nl['delivery_status']) {
                                'read', 'delivered', 'sent' => 'glx-badge-success',
                                'failed' => 'glx-badge-error',
                                'skipped' => 'glx-badge-neutral',
                                default => 'glx-badge-warning',
                            };
                        ?>
                            <tr>
                                <td class="text-uppercase fw-medium"><?= esc($nl['channel']) ?></td>
                                <td><?= esc($nl['recipient']) ?></td>
                                <td><?= esc($nl['template_name'] ?: '—') ?></td>
                                <td><span class="glx-badge <?= esc($nb) ?>"><?= esc($nl['delivery_status']) ?></span></td>
                                <td><?= (int) $nl['retry_count'] ?></td>
                                <td><?= esc($nl['sent_at'] ?: $nl['created_at']) ?></td>
                                <td class="text-danger text-truncate" style="max-width:160px;" title="<?= esc((string) $nl['error_message']) ?>"><?= esc((string) ($nl['error_message'] ?: '—')) ?></td>
                                <td class="text-end">
                                    <?php if ($nl['delivery_status'] === 'failed' && crm_current_user()?->can('meetings.send_invitation')): ?>
                                        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-retry-notif" data-log-id="<?= (int) $nl['id'] ?>" style="height:22px;font-size:11px;">Retry</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Audit History -->
        <div class="glx-card p-3">
            <div class="fw-semibold mb-2" style="font-size:13px;">Meeting Audit Trail</div>
            <?php if (empty($m['logs'])): ?>
                <div class="glx-helper-text">No audit history entries.</div>
            <?php else: ?>
                <ul class="list-unstyled mb-0" style="font-size:12px;">
                    <?php foreach ($m['logs'] as $lg): ?>
                        <li class="py-1 border-bottom d-flex justify-content-between">
                            <span><strong class="text-capitalize"><?= esc($lg['action']) ?></strong> by <?= esc($lg['actor_name'] ?: 'System') ?></span>
                            <span class="glx-helper-text"><?= esc($lg['created_at']) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column -->
    <div class="col-12 col-lg-4">
        <!-- Client Snapshot -->
        <div class="glx-card p-3 mb-3" style="font-size:12.5px;">
            <div class="fw-semibold mb-2" style="font-size:13px;">Client Information</div>
            <div class="mb-1"><strong>Company:</strong> <?= esc($m['company_name']) ?></div>
            <div class="mb-1"><strong>Contact:</strong> <?= esc($m['contact_person'] ?: '—') ?></div>
            <div class="mb-1"><strong>Phone / WhatsApp:</strong> <?= esc($m['whatsapp_number'] ?: $m['phone_number']) ?></div>
            <div class="mb-1"><strong>Email:</strong> <?= esc($m['lead_email'] ?: '—') ?></div>
            <div><strong>WhatsApp Opt-in:</strong> <?= (int) ($m['whatsapp_opt_in'] ?? 1) === 1 ? '<span class="text-success">Opted-in</span>' : '<span class="text-danger">Opted-out</span>' ?></div>
        </div>

        <!-- Participants -->
        <div class="glx-card p-3 mb-3" style="font-size:12px;">
            <div class="fw-semibold mb-2" style="font-size:13px;">Participants &amp; RSVP (<?= count($m['participants'] ?? []) ?>)</div>
            <?php if (empty($m['participants'])): ?>
                <div class="glx-helper-text">No additional participants recorded.</div>
            <?php else: foreach ($m['participants'] as $pt): ?>
                <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                    <div>
                        <div class="fw-medium"><?= esc($pt['participant_name'] ?: ($pt['email'] ?? 'Participant')) ?></div>
                        <div class="glx-helper-text"><?= esc(($pt['email'] ?? '') ?: ($pt['mobile'] ?? '')) ?></div>
                    </div>
                    <span class="glx-badge glx-badge-neutral"><?= esc($pt['response_status'] ?? 'needsAction') ?></span>
                </div>
            <?php endforeach; endif; ?>
        </div>

        <!-- Scheduled Reminders -->
        <div class="glx-card p-3" style="font-size:12px;">
            <div class="fw-semibold mb-2" style="font-size:13px;">Automated Reminders (<?= count($m['reminders'] ?? []) ?>)</div>
            <?php if (empty($m['reminders'])): ?>
                <div class="glx-helper-text">No reminders queued.</div>
            <?php else: foreach ($m['reminders'] as $rm): ?>
                <div class="d-flex justify-content-between align-items-center py-1 border-bottom">
                    <div>
                        <div class="fw-medium text-uppercase"><?= esc($rm['channel'] ?? 'in_app') ?> (<?= (int) ($rm['reminder_minutes'] ?? 0) ?>m before)</div>
                        <div class="glx-helper-text"><?= esc($rm['scheduled_at']) ?> UTC</div>
                    </div>
                    <span class="glx-badge <?= $rm['status'] === 'Sent' ? 'glx-badge-success' : ($rm['status'] === 'Failed' ? 'glx-badge-error' : 'glx-badge-info') ?>"><?= esc($rm['status']) ?></span>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<?= $this->include('meetings/_schedule_drawer', ['leads' => [['id' => $m['lead_id'], 'lead_code' => $m['lead_code'], 'company_name' => $m['company_name'], 'contact_person' => $m['contact_person'], 'phone_number' => $m['phone_number'], 'whatsapp_number' => $m['whatsapp_number'], 'email' => $m['lead_email'], 'external_provider' => $m['lead_source'], 'assigned_user_id' => $m['assigned_user_id']]]]) ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/gmeet-meetings.js?v=<?= @filemtime(FCPATH . 'assets/js/gmeet-meetings.js') ?: '1' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    GlopixcelGMeet.init();
    document.querySelectorAll('.btn-retry-notif').forEach(btn => {
        btn.addEventListener('click', async function () {
            const id = this.dataset.logId;
            const res = await Glopixcel.apiFetch('/api/meetings/notifications/' + id + '/retry', { method: 'POST', body: JSON.stringify({}) });
            Glopixcel.toast(res.data?.message || 'Retry complete.', res.ok && res.data?.success ? 'success' : 'error');
            if (res.ok && res.data?.success) setTimeout(() => window.location.reload(), 600);
        });
    });
});
</script>
<?= $this->endSection() ?>
