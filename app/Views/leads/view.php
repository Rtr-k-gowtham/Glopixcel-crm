<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$user      = crm_current_user();
$canEdit   = $user?->can('crm.edit') ?? false;
$canDelete = $user?->can('crm.delete') ?? false;
?>

<!-- Record Header -->
<div class="glx-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="glx-page-title"><?= esc($lead['company_name']) ?></h1>
            <span class="glx-badge glx-badge-neutral"><?= esc($lead['lead_code']) ?></span>
            <?= view('components/status_badge', [
                'label' => $lead['lead_type_name'] ?? 'Lead',
                'color' => $lead['lead_type_color'] ?? '#9224CC',
            ]) ?>
            <?php if (! empty($lead['volume_name'])): ?>
                <span class="glx-badge glx-badge-primary"><?= esc($lead['volume_name']) ?></span>
            <?php endif; ?>
        </div>
        <p class="glx-page-subtitle">
            Created <?= esc(crm_format_date($lead['created_at'], 'd M Y, h:i A')) ?>
            <?php if (! empty($lead['created_by_name'])): ?>
                by <?= esc($lead['created_by_name']) ?>
            <?php endif; ?>
        </p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <?php if (! empty($lead['phone_number'])): $waUrl = crm_whatsapp_url($lead['phone_number']); ?>
            <a href="tel:<?= esc($lead['phone_number']) ?>" class="btn btn-outline-secondary" title="Call <?= esc($lead['phone_number']) ?>">
                <i data-lucide="phone"></i> Call
            </a>
            <?php if ($waUrl !== ''): ?>
            <a href="<?= esc($waUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-success" title="WhatsApp <?= esc($lead['phone_number']) ?>">
                <i data-lucide="message-circle"></i> WhatsApp
            </a>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (! empty($lead['email'])): ?>
            <a href="mailto:<?= esc($lead['email']) ?>" class="btn btn-outline-secondary" title="Email <?= esc($lead['email']) ?>">
                <i data-lucide="mail"></i> Email
            </a>
        <?php endif; ?>
        <?php if (! empty($lead['converted_deal_id'])): ?>
            <a href="/deals/view/<?= (int) $lead['converted_deal_id'] ?>" class="btn btn-soft-primary">
                <i data-lucide="briefcase"></i> View Deal
            </a>
        <?php else: ?>
            <button type="button" class="btn btn-soft-primary" id="btnConvertLeadDetail">
                <i data-lucide="arrow-right-circle"></i> Convert to Deal
            </button>
        <?php endif; ?>
        <?php if (! empty($lead['converted_client_id'])): ?>
            <a href="/clients/view/<?= (int) $lead['converted_client_id'] ?>" class="btn btn-outline-primary">
                <i data-lucide="building-2"></i> View Client
            </a>
        <?php else: ?>
            <button type="button" class="btn btn-outline-primary" id="btnConvertLeadClient">
                <i data-lucide="building-2"></i> Convert to Client
            </button>
        <?php endif; ?>
        <?php if ($canEdit): ?>
        <a href="/leads/edit/<?= (int) $lead['id'] ?>" class="btn btn-outline-secondary">
            <i data-lucide="pencil"></i> Edit Lead
        </a>
        <?php endif; ?>
        <button type="button" class="btn btn-primary" data-bs-toggle="offcanvas" data-bs-target="#leadFollowUpDrawer">
            <i data-lucide="clock-4"></i> Add Follow-up
        </button>
        <div class="dropdown">
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="dropdown">
                <i data-lucide="more-horizontal"></i> More Actions
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#leadMeetingModal"><i data-lucide="calendar"></i> Schedule Meeting</button></li>
                <li><button type="button" class="dropdown-item" id="btnFocusNote"><i data-lucide="message-square-plus"></i> Add Note</button></li>
                <?php if ($canDelete): ?>
                <li><hr class="dropdown-divider my-1"></li>
                <li><button type="button" class="dropdown-item text-danger" id="btnDeleteLeadDetail"><i data-lucide="trash-2"></i> Delete Lead</button></li>
                <?php endif; ?>
            </ul>
        </div>
        <?php if (($lead['lead_status'] ?? 'Open') === 'Converted'): ?>
            <span class="glx-badge glx-badge-success">Converted</span>
        <?php endif; ?>
    </div>
</div>

<!-- 65:35 Split Layout -->
<div class="row g-3">
    <!-- Left 65% -->
    <div class="col-lg-8">
        <div class="glx-card">
            <ul class="nav glx-tabs px-3 pt-1" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabOverview" type="button">Overview</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabFollowUps" type="button">Follow-ups <span class="glx-badge glx-badge-neutral ms-1"><?= count($followUps) ?></span></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMeetings" type="button">Meetings <span class="glx-badge glx-badge-neutral ms-1"><?= count($meetings) ?></span></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabNotes" type="button">Notes <span class="glx-badge glx-badge-neutral ms-1"><?= count($notes) ?></span></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLeadTasks" type="button">Related Tasks</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabActivity" type="button">Activity History</button></li>
            </ul>

            <div class="tab-content p-3">
                <!-- Overview Tab -->
                <div class="tab-pane fade show active" id="tabOverview">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="p-3 border rounded bg-light-subtle">
                                <h3 class="glx-section-title mb-2">Company Information</h3>
                                <div class="glx-kv-row"><span class="glx-kv-label">Company Name</span><span class="glx-kv-value"><?= esc($lead['company_name']) ?></span></div>
                                <div class="glx-kv-row"><span class="glx-kv-label">Lead ID</span><span class="glx-kv-value"><?= esc($lead['lead_code']) ?></span></div>
                                <div class="glx-kv-row"><span class="glx-kv-label">State / UT</span><span class="glx-kv-value"><?= esc($lead['state_name'] ?? '-') ?></span></div>
                                <div class="glx-kv-row"><span class="glx-kv-label">District</span><span class="glx-kv-value"><?= esc($lead['district_name'] ?? '-') ?></span></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 border rounded bg-light-subtle">
                                <h3 class="glx-section-title mb-2">Contact Information</h3>
                                <div class="glx-kv-row"><span class="glx-kv-label">Contact Person</span><span class="glx-kv-value"><?= esc($lead['contact_person'] ?? '-') ?></span></div>
                                <div class="glx-kv-row"><span class="glx-kv-label">Phone Number</span><span class="glx-kv-value"><?= esc($lead['phone_number']) ?></span></div>
                                <div class="glx-kv-row"><span class="glx-kv-label">Email ID</span><span class="glx-kv-value"><?= esc($lead['email'] ?? '-') ?></span></div>
                                <div class="glx-kv-row"><span class="glx-kv-label">Meeting Mode</span><span class="glx-kv-value"><?= esc($lead['meeting_type'] ?? '-') ?></span></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 border rounded bg-light-subtle">
                                <h3 class="glx-section-title mb-2">Lead Classification</h3>
                                <div class="glx-kv-row"><span class="glx-kv-label">Lead Type</span><span class="glx-kv-value"><?= esc($lead['lead_type_name'] ?? '-') ?></span></div>
                                <div class="glx-kv-row"><span class="glx-kv-label">Volume Tier</span><span class="glx-kv-value"><?= esc($lead['volume_name'] ?? '-') ?></span></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="p-3 border rounded bg-light-subtle">
                                <h3 class="glx-section-title mb-2">Product Information</h3>
                                <div class="glx-kv-row"><span class="glx-kv-label">Product Name</span><span class="glx-kv-value"><?= esc($lead['product_name'] ?? '-') ?></span></div>
                                <div class="glx-kv-row"><span class="glx-kv-label">Product Code</span><span class="glx-kv-value"><?= esc($lead['product_code'] ?? '-') ?></span></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Follow-ups Tab -->
                <div class="tab-pane fade" id="tabFollowUps">
                    <?php if ($followUps === []): ?>
                        <?= view('components/empty_state', ['icon' => 'clock-4', 'title' => 'No follow-ups scheduled', 'message' => 'Use Add Follow-up to schedule the next call or check-in.']) ?>
                    <?php else: ?>
                        <div class="glx-table-wrap">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Assigned To</th>
                                        <th>Status</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($followUps as $fu): ?>
                                    <tr>
                                        <td class="text-nowrap fw-medium"><?= esc(crm_format_date($fu['follow_up_date'])) ?></td>
                                        <td class="text-nowrap"><?= esc(crm_format_time($fu['follow_up_time'])) ?></td>
                                        <td><?= esc($fu['assigned_user_name'] ?? '-') ?></td>
                                        <td>
                                            <?php
                                            $variant = $fu['status'] === 'Completed' ? 'success' : ($fu['status'] === 'Cancelled' ? 'neutral' : 'warning');
                                            ?>
                                            <span class="glx-badge glx-badge-<?= $variant ?>"><?= esc($fu['status']) ?></span>
                                        </td>
                                        <td><?= esc($fu['notes'] ?? '-') ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Meetings Tab -->
                <div class="tab-pane fade" id="tabMeetings">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="fw-semibold" style="font-size:13px;">Google Meet &amp; Client Meetings (<?= count($crmMeetings ?? []) + count($meetings ?? []) ?>)</span>
                        <button type="button" class="btn btn-primary btn-sm btn-open-gmeet-drawer" style="height:28px;font-size:12px;">
                            <i data-lucide="video" style="width:13px;height:13px;"></i> Schedule Google Meet
                        </button>
                    </div>
                    <?php if (empty($crmMeetings) && empty($meetings)): ?>
                        <?= view('components/empty_state', ['icon' => 'video', 'title' => 'No meetings scheduled', 'message' => 'Schedule a Google Meet video demo or offline visit from Quick Actions.']) ?>
                    <?php else: ?>
                        <?php if (! empty($crmMeetings)): ?>
                            <div class="glx-table-wrap mb-3">
                                <table class="table table-hover align-middle" style="font-size:12px;">
                                    <thead>
                                        <tr>
                                            <th>Meeting # &amp; Title</th>
                                            <th>Schedule</th>
                                            <th>Google Meet Link</th>
                                            <th>Organizer</th>
                                            <th>Status / Outcome</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($crmMeetings as $cm):
                                            $mTz = new \DateTimeZone((string) ($cm['timezone'] ?: 'Asia/Kolkata'));
                                            $mDt = (new \DateTimeImmutable((string) $cm['start_datetime'], new \DateTimeZone('UTC')))->setTimezone($mTz);
                                            $sb  = match ($cm['meeting_status']) {
                                                'Completed' => 'success', 'Cancelled' => 'danger', 'Rescheduled' => 'primary', 'Pending Confirmation', 'Draft' => 'warning', default => 'info',
                                            };
                                        ?>
                                            <tr>
                                                <td>
                                                    <a href="/meetings/<?= (int) $cm['id'] ?>" class="fw-semibold text-decoration-none"><?= esc($cm['meeting_number']) ?></a>
                                                    <div class="glx-helper-text"><?= esc($cm['meeting_title']) ?> (<?= esc($cm['meeting_type']) ?>)</div>
                                                </td>
                                                <td class="text-nowrap"><?= esc($mDt->format('d M Y, h:i A')) ?><div class="glx-helper-text"><?= (int) $cm['duration_minutes'] ?>m · <?= esc($mTz->getName()) ?></div></td>
                                                <td>
                                                    <?php if (! empty($cm['google_meet_link'])): ?>
                                                        <a href="<?= esc($cm['google_meet_link']) ?>" target="_blank" class="btn btn-primary btn-sm py-0 px-2" style="height:22px;font-size:11px;">Join</a>
                                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1" data-gm-copy="<?= esc($cm['google_meet_link']) ?>" style="height:22px;font-size:11px;">Copy</button>
                                                    <?php else: ?>
                                                        <span class="glx-helper-text"><?= esc($cm['meeting_mode'] . ($cm['meeting_location'] ? ': ' . $cm['meeting_location'] : '')) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= esc($cm['organizer_name'] ?: 'Team') ?></td>
                                                <td>
                                                    <span class="glx-badge glx-badge-<?= $sb ?>"><?= esc($cm['meeting_status']) ?></span>
                                                    <?php if (! empty($cm['meeting_outcome'])): ?>
                                                        <div class="glx-helper-text mt-1">Outcome: <?= esc($cm['meeting_outcome']) ?></div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    <button type="button" class="btn btn-outline-success btn-sm py-0 px-1" data-gm-whatsapp="<?= (int) $cm['id'] ?>" title="Send WhatsApp" style="height:22px;font-size:11px;">WA</button>
                                                    <?php if (! in_array($cm['meeting_status'], ['Cancelled', 'Completed'], true)): ?>
                                                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1" data-gm-reschedule="<?= (int) $cm['id'] ?>" data-date="<?= esc($mDt->format('Y-m-d')) ?>" data-time="<?= esc($mDt->format('H:i')) ?>" data-dur="<?= (int) $cm['duration_minutes'] ?>" style="height:22px;font-size:11px;">Resched</button>
                                                        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-1" data-gm-outcome="<?= (int) $cm['id'] ?>" data-dur="<?= (int) $cm['duration_minutes'] ?>" style="height:22px;font-size:11px;">Outcome</button>
                                                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1" data-gm-cancel="<?= (int) $cm['id'] ?>" style="height:22px;font-size:11px;">Cancel</button>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                        <?php if (! empty($meetings)): ?>
                            <div class="glx-helper-text mb-1 fw-medium">Legacy Meeting Records</div>
                            <div class="glx-table-wrap">
                                <table class="table table-hover align-middle" style="font-size:12px;">
                                    <thead><tr><th>Date &amp; Time</th><th>Type</th><th>Link / Location</th><th>Agenda</th><th>Status</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($meetings as $mt): ?>
                                        <tr>
                                            <td class="text-nowrap fw-medium"><?= esc(crm_format_date($mt['meeting_date'])) ?> <?= esc(crm_format_time($mt['meeting_time'])) ?></td>
                                            <td><span class="glx-badge <?= $mt['meeting_type'] === 'Online' ? 'glx-badge-info' : 'glx-badge-neutral' ?>"><?= esc($mt['meeting_type']) ?></span></td>
                                            <td><?= $mt['meeting_type'] === 'Online' && ! empty($mt['meeting_link']) ? '<a href="' . esc($mt['meeting_link']) . '" target="_blank">' . esc($mt['meeting_link']) . '</a>' : esc($mt['meeting_location'] ?? '-') ?></td>
                                            <td><?= esc($mt['agenda'] ?? '-') ?></td>
                                            <td><span class="glx-badge glx-badge-neutral"><?= esc($mt['status']) ?></span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Notes Tab -->
                <div class="tab-pane fade" id="tabNotes">
                    <form id="leadNoteForm" class="mb-3">
                        <label class="form-label">Add Internal Note</label>
                        <div class="d-flex gap-2">
                            <input type="text" name="note" id="leadNoteInput" class="form-control" placeholder="Write a quick call summary or requirement note..." required>
                            <button type="submit" class="btn btn-primary text-nowrap"><i data-lucide="plus"></i> Add Note</button>
                        </div>
                    </form>
                    <div id="leadNotesList">
                        <?php if ($notes === []): ?>
                            <?= view('components/empty_state', ['icon' => 'sticky-note', 'title' => 'No notes yet', 'message' => 'Add notes above to keep team context organized.']) ?>
                        <?php else: ?>
                            <?php foreach ($notes as $n): ?>
                            <div class="p-2 border rounded mb-2">
                                <div style="font-size:12.5px;"><?= esc($n['note']) ?></div>
                                <div class="glx-helper-text mt-1">By <?= esc($n['author_name'] ?? 'User') ?> &middot; <?= esc(crm_format_date($n['created_at'], 'd M Y, h:i A')) ?></div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Related Tasks Tab -->
                <div class="tab-pane fade" id="tabLeadTasks">
                    <?= view('components/tm_related_tasks', ['entityType' => 'lead', 'entityId' => (int) $lead['id'], 'entityLabel' => $lead['company_name']]) ?>
                </div>

                <!-- Activity History Tab -->
                <div class="tab-pane fade" id="tabActivity">
                    <?= view('components/activity_timeline', ['activities' => $activities]) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Right 35% -->
    <div class="col-lg-4">
        <div class="glx-card mb-3">
            <div class="glx-card-header d-flex align-items-center justify-content-between">
                <h2 class="glx-section-title mb-0">Upcoming Meeting</h2>
                <?php if (! empty($nextCrmMeeting)): ?>
                    <span class="glx-badge glx-badge-info"><?= esc($nextCrmMeeting['meeting_status']) ?></span>
                <?php endif; ?>
            </div>
            <div class="glx-card-body" style="font-size:12.5px;">
                <?php if (! empty($nextCrmMeeting)):
                    $nmTz = new \DateTimeZone((string) ($nextCrmMeeting['timezone'] ?: 'Asia/Kolkata'));
                    $nmDt = (new \DateTimeImmutable((string) $nextCrmMeeting['start_datetime'], new \DateTimeZone('UTC')))->setTimezone($nmTz);
                ?>
                    <div class="fw-semibold mb-1"><a href="/meetings/<?= (int) $nextCrmMeeting['id'] ?>" class="text-decoration-none"><?= esc($nextCrmMeeting['meeting_title']) ?></a></div>
                    <div class="glx-helper-text mb-2">
                        <?= esc($nmDt->format('d M Y, h:i A')) ?> (<?= (int) $nextCrmMeeting['duration_minutes'] ?>m) · <?= esc($nextCrmMeeting['organizer_name'] ?: 'Team') ?>
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                        <?php if (! empty($nextCrmMeeting['google_meet_link'])): ?>
                            <a href="<?= esc($nextCrmMeeting['google_meet_link']) ?>" target="_blank" class="btn btn-primary btn-sm py-0 px-2" style="height:26px;font-size:11.5px;">Join</a>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-gm-copy="<?= esc($nextCrmMeeting['google_meet_link']) ?>" style="height:26px;font-size:11.5px;">Copy</button>
                        <?php endif; ?>
                        <button type="button" class="btn btn-outline-success btn-sm py-0 px-2" data-gm-whatsapp="<?= (int) $nextCrmMeeting['id'] ?>" style="height:26px;font-size:11.5px;">WhatsApp</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" data-gm-reschedule="<?= (int) $nextCrmMeeting['id'] ?>" data-date="<?= esc($nmDt->format('Y-m-d')) ?>" data-time="<?= esc($nmDt->format('H:i')) ?>" data-dur="<?= (int) $nextCrmMeeting['duration_minutes'] ?>" style="height:26px;font-size:11.5px;">Reschedule</button>
                    </div>
                <?php else: ?>
                    <div class="glx-helper-text mb-2">No upcoming Google Meet scheduled.</div>
                    <button type="button" class="btn btn-soft-primary btn-sm btn-open-gmeet-drawer" style="height:26px;font-size:11.5px;">Schedule Google Meet</button>
                <?php endif; ?>
            </div>
        </div>

        <div class="glx-card mb-3">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Next Follow-up</h2>
            </div>
            <div class="glx-card-body">
                <?php if ($nextFollowUp): ?>
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-semibold"><?= esc(crm_format_date($nextFollowUp['follow_up_date'])) ?></span>
                        <span class="glx-badge glx-badge-warning"><?= esc(crm_format_time($nextFollowUp['follow_up_time'])) ?></span>
                    </div>
                    <div class="glx-helper-text mb-2">Owner: <?= esc($nextFollowUp['assigned_user_name'] ?? '-') ?></div>
                    <?php if (! empty($nextFollowUp['notes'])): ?>
                        <div class="p-2 rounded bg-light" style="font-size:12px;"><?= esc($nextFollowUp['notes']) ?></div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="glx-helper-text">No pending follow-up scheduled.</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="glx-card mb-3">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Ownership &amp; Activity</h2>
            </div>
            <div class="glx-card-body">
                <div class="glx-kv-row"><span class="glx-kv-label">Assigned User</span><span class="glx-kv-value"><?= esc($lead['assigned_user_name'] ?? 'Unassigned') ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Last Activity</span><span class="glx-kv-value"><?= esc($lastActivity['description'] ?? 'None') ?></span></div>
                <div class="glx-kv-row"><span class="glx-kv-label">Last Updated</span><span class="glx-kv-value"><?= esc(crm_format_date($lead['updated_at'] ?? null, 'd M Y, h:i A')) ?></span></div>
            </div>
        </div>

        <div class="glx-card">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Quick Actions</h2>
            </div>
            <div class="glx-card-body d-grid gap-2">
                <button type="button" class="btn btn-soft-primary justify-content-start" data-bs-toggle="offcanvas" data-bs-target="#leadFollowUpDrawer">
                    <i data-lucide="clock-4"></i> Schedule Next Follow-up
                </button>
                <button type="button" class="btn btn-outline-secondary justify-content-start btn-open-gmeet-drawer">
                    <i data-lucide="video"></i> Schedule Google Meet
                </button>
                <?php if ($canEdit): ?>
                <a href="/leads/edit/<?= (int) $lead['id'] ?>" class="btn btn-outline-secondary justify-content-start">
                    <i data-lucide="pencil"></i> Edit Lead Details
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Offcanvas Follow-up Drawer -->
<div class="offcanvas offcanvas-end glx-offcanvas-compact" tabindex="-1" id="leadFollowUpDrawer">
    <div class="offcanvas-header border-bottom py-2 px-3">
        <h5 class="offcanvas-title glx-section-title">Add Follow-up — <?= esc($lead['lead_code']) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-3">
        <form id="detailFollowUpForm">
            <input type="hidden" name="lead_id" value="<?= (int) $lead['id'] ?>">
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
                        <option value="<?= (int) $u['id'] ?>" <?= (string) ($lead['assigned_user_id'] ?? auth('session')->id()) === (string) $u['id'] ? 'selected' : '' ?>>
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
                <textarea name="notes" class="form-control"></textarea>
            </div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="offcanvas">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Follow-up</button>
            </div>
        </form>
    </div>
</div>

<!-- Meeting Modal -->
<div class="modal fade glx-modal-compact" id="leadMeetingModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Schedule Meeting — <?= esc($lead['lead_code']) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="detailMeetingForm">
                <div class="modal-body">
                    <input type="hidden" name="lead_id" value="<?= (int) $lead['id'] ?>">
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label">Meeting Type</label>
                            <select name="meeting_type" id="detailMtType" class="form-select">
                                <option value="Online" <?= ($lead['meeting_type'] ?? '') === 'Online' ? 'selected' : '' ?>>Online</option>
                                <option value="Offline" <?= ($lead['meeting_type'] ?? '') === 'Offline' ? 'selected' : '' ?>>Offline</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label">Assigned User</label>
                            <select name="assigned_user_id" class="form-select">
                                <?php foreach ($users as $u): ?>
                                    <option value="<?= (int) $u['id'] ?>" <?= (string) ($lead['assigned_user_id'] ?? auth('session')->id()) === (string) $u['id'] ? 'selected' : '' ?>>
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
                    <div class="mb-2 <?= ($lead['meeting_type'] ?? 'Online') === 'Offline' ? 'd-none' : '' ?>" id="detailMtLinkGroup">
                        <label class="form-label">Meeting Link <span class="text-danger">*</span></label>
                        <input type="url" name="meeting_link" class="form-control" placeholder="https://meet.google.com/...">
                    </div>
                    <div class="mb-2 <?= ($lead['meeting_type'] ?? 'Online') === 'Offline' ? '' : 'd-none' ?>" id="detailMtLocationGroup">
                        <label class="form-label">Meeting Location <span class="text-danger">*</span></label>
                        <input type="text" name="meeting_location" class="form-control" placeholder="Client office address">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Agenda</label>
                        <input type="text" name="agenda" class="form-control" placeholder="Product demo & scope alignment">
                    </div>
                    <div>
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
<?= $this->include('meetings/_schedule_drawer', [
    'leads' => [[
        'id'                => (int) $lead['id'],
        'lead_code'         => $lead['lead_code'] ?? '',
        'company_name'      => $lead['company_name'] ?? '',
        'contact_person'    => $lead['contact_person'] ?? '',
        'phone_number'      => $lead['phone_number'] ?? '',
        'whatsapp_number'   => $lead['whatsapp_number'] ?? $lead['phone_number'] ?? '',
        'email'             => $lead['email'] ?? '',
        'external_provider' => $lead['external_provider'] ?? 'Manual',
        'assigned_user_id'  => $lead['assigned_user_id'] ?? null,
    ]],
    'users'          => $users ?? [],
    'googleAccounts' => $googleAccounts ?? [],
    'settings'       => $meetingSettings ?? [],
]) ?>
<script src="/assets/js/gmeet-meetings.js?v=<?= @filemtime(FCPATH . 'assets/js/gmeet-meetings.js') ?: '1' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.GlopixcelGMeet) {
        GlopixcelGMeet.init();
        document.querySelectorAll('.btn-open-gmeet-drawer').forEach(btn => {
            btn.addEventListener('click', () => GlopixcelGMeet.openDrawer({
                leadId: <?= (int) $lead['id'] ?>,
                leadCode: <?= json_encode($lead['lead_code'] ?? '') ?>,
                companyName: <?= json_encode($lead['company_name'] ?? '') ?>,
                contactPerson: <?= json_encode($lead['contact_person'] ?? '') ?>,
                phone: <?= json_encode($lead['whatsapp_number'] ?? $lead['phone_number'] ?? '') ?>,
                email: <?= json_encode($lead['email'] ?? '') ?>,
                source: <?= json_encode($lead['external_provider'] ?? 'Manual') ?>
            }));
        });
    }
});
</script>
<script>
(function () {
    const convBtn = document.getElementById('btnConvertLeadDetail');
    if (convBtn && window.GlopixcelConvertLead) {
        const leadJson = <?= json_encode([
            'id'               => (int) $lead['id'],
            'lead_code'        => $lead['lead_code'],
            'company_name'     => $lead['company_name'],
            'contact_person'   => $lead['contact_person'] ?? '',
            'phone_number'     => $lead['phone_number'] ?? '',
            'email'            => $lead['email'] ?? '',
            'state_name'       => $lead['state_name'] ?? '',
            'district_name'    => $lead['district_name'] ?? '',
            'product_name'     => $lead['product_name'] ?? '',
            'volume_name'      => $lead['volume_name'] ?? '',
            'meeting_type'     => $lead['meeting_type'] ?? 'Online',
            'assigned_user_id' => $lead['assigned_user_id'] ?? null,
            'latest_note'      => '',
        ]) ?>;
        convBtn.addEventListener('click', function () {
            window.GlopixcelConvertLead(leadJson);
        });
    }

    document.getElementById('btnConvertLeadClient')?.addEventListener('click', async function () {
        this.disabled = true;
        try {
            const json = await Glopixcel.callJson('/api/leads/<?= (int) $lead['id'] ?>/convert-client', {
                method: 'POST',
                body: {}
            });
            if (!json.success) {
                alert(json.message || 'Could not convert to client.');
                this.disabled = false;
                return;
            }
            window.location.href = '/clients/view/' + json.data.id;
        } catch (err) {
            alert('Network error converting to client.');
            this.disabled = false;
        }
    });
})();
</script>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    const leadId = <?= (int) $lead['id'] ?>;

    document.getElementById('btnFocusNote')?.addEventListener('click', function () {
        const tabTrigger = document.querySelector('[data-bs-target="#tabNotes"]');
        if (tabTrigger) new bootstrap.Tab(tabTrigger).show();
        setTimeout(() => document.getElementById('leadNoteInput')?.focus(), 150);
    });

    document.getElementById('leadNoteForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const inp = document.getElementById('leadNoteInput');
        const note = inp.value.trim();
        if (!note) return;
        const res = await Glopixcel.apiFetch('/api/leads/' + leadId + '/notes', {
            method: 'POST',
            body: JSON.stringify({ note })
        });
        if (res.ok && res.data.success) {
            Glopixcel.toast(res.data.message, 'success');
            setTimeout(() => window.location.reload(), 350);
        } else {
            Glopixcel.toast(res.data.message || 'Failed to add note.', 'error');
        }
    });

    document.getElementById('detailFollowUpForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(this).entries());
        const res = await Glopixcel.apiFetch('/api/follow-ups', { method: 'POST', body: JSON.stringify(payload) });
        if (res.ok && res.data.success) {
            Glopixcel.toast(res.data.message, 'success');
            setTimeout(() => window.location.reload(), 350);
        } else {
            Glopixcel.toast(res.data.message || 'Failed to schedule follow-up.', 'error');
        }
    });

    document.getElementById('detailMtType')?.addEventListener('change', function () {
        const online = this.value === 'Online';
        document.getElementById('detailMtLinkGroup').classList.toggle('d-none', !online);
        document.getElementById('detailMtLocationGroup').classList.toggle('d-none', online);
    });

    document.getElementById('detailMeetingForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const payload = Object.fromEntries(new FormData(this).entries());
        const res = await Glopixcel.apiFetch('/api/meetings', { method: 'POST', body: JSON.stringify(payload) });
        if (res.ok && res.data.success) {
            Glopixcel.toast(res.data.message, 'success');
            setTimeout(() => window.location.reload(), 350);
        } else {
            Glopixcel.toast(res.data.message || 'Failed to schedule meeting.', 'error');
        }
    });

    document.getElementById('btnDeleteLeadDetail')?.addEventListener('click', async function () {
        const conf = await Swal.fire({
            title: 'Delete Lead?',
            text: 'This lead will be soft-deleted.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#DC2626',
            confirmButtonText: 'Delete',
            heightAuto: false
        });
        if (!conf.isConfirmed) return;
        const res = await Glopixcel.apiFetch('/api/leads/' + leadId, { method: 'DELETE' });
        if (res.ok && res.data.success) {
            window.location.href = '/leads';
        } else {
            Glopixcel.toast(res.data.message || 'Unable to delete lead.', 'error');
        }
    });
})();
</script>
<?= $this->include('leads/_convert_deal_modal') ?>
<?= $this->include('meetings/_schedule_drawer', [
    'leads' => [[
        'id'                => (int) $lead['id'],
        'lead_code'         => $lead['lead_code'] ?? '',
        'company_name'      => $lead['company_name'] ?? '',
        'contact_person'    => $lead['contact_person'] ?? '',
        'phone_number'      => $lead['phone_number'] ?? '',
        'whatsapp_number'   => $lead['whatsapp_number'] ?? $lead['phone_number'] ?? '',
        'email'             => $lead['email'] ?? '',
        'external_provider' => $lead['external_provider'] ?? 'Manual',
        'assigned_user_id'  => $lead['assigned_user_id'] ?? null,
    ]],
    'users'          => $users ?? [],
    'googleAccounts' => $googleAccounts ?? [],
    'settings'       => $meetingSettings ?? [],
]) ?>
<script src="/assets/js/gmeet-meetings.js?v=<?= @filemtime(FCPATH . 'assets/js/gmeet-meetings.js') ?: '1' ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.GlopixcelGMeet) {
        GlopixcelGMeet.init();
        document.querySelectorAll('.btn-open-gmeet-drawer').forEach(btn => {
            btn.addEventListener('click', () => GlopixcelGMeet.openDrawer({
                leadId: <?= (int) $lead['id'] ?>,
                leadCode: <?= json_encode($lead['lead_code'] ?? '') ?>,
                companyName: <?= json_encode($lead['company_name'] ?? '') ?>,
                contactPerson: <?= json_encode($lead['contact_person'] ?? '') ?>,
                phone: <?= json_encode($lead['whatsapp_number'] ?? $lead['phone_number'] ?? '') ?>,
                email: <?= json_encode($lead['email'] ?? '') ?>,
                source: <?= json_encode($lead['external_provider'] ?? 'Manual') ?>
            }));
        });
    }
});
</script>
<script>
(function () {
    const convBtn = document.getElementById('btnConvertLeadDetail');
    if (convBtn && window.GlopixcelConvertLead) {
        const leadJson = <?= json_encode([
            'id'               => (int) $lead['id'],
            'lead_code'        => $lead['lead_code'],
            'company_name'     => $lead['company_name'],
            'contact_person'   => $lead['contact_person'] ?? '',
            'phone_number'     => $lead['phone_number'] ?? '',
            'email'            => $lead['email'] ?? '',
            'state_name'       => $lead['state_name'] ?? '',
            'district_name'    => $lead['district_name'] ?? '',
            'product_name'     => $lead['product_name'] ?? '',
            'volume_name'      => $lead['volume_name'] ?? '',
            'meeting_type'     => $lead['meeting_type'] ?? 'Online',
            'assigned_user_id' => $lead['assigned_user_id'] ?? null,
            'latest_note'      => '',
        ]) ?>;
        convBtn.addEventListener('click', function () {
            window.GlopixcelConvertLead(leadJson);
        });
    }

    document.getElementById('btnConvertLeadClient')?.addEventListener('click', async function () {
        this.disabled = true;
        try {
            const json = await Glopixcel.callJson('/api/leads/<?= (int) $lead['id'] ?>/convert-client', {
                method: 'POST',
                body: {}
            });
            if (!json.success) {
                alert(json.message || 'Could not convert to client.');
                this.disabled = false;
                return;
            }
            window.location.href = '/clients/view/' + json.data.id;
        } catch (err) {
            alert('Network error converting to client.');
            this.disabled = false;
        }
    });
})();
</script>
<?= $this->endSection() ?>
