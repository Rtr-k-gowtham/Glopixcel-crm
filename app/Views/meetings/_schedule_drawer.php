<?php
/**
 * Reusable Schedule Google Meet / Reschedule / Cancel / Outcome UI Drawers & Modals.
 * Expected optional vars: $leads (array), $users (array), $googleAccounts (array), $settings (array)
 */
$leadsList      = $leads ?? [];
$usersList      = $users ?? [];
$gAccounts      = $googleAccounts ?? [];
$mSettings      = $settings ?? [];
$defaultTz      = (string) ($mSettings['default_timezone'] ?? 'Asia/Kolkata');
$defaultDur     = (int) ($mSettings['default_duration_minutes'] ?? 30);
$defaultType    = (string) ($mSettings['default_meeting_type'] ?? 'Product Demo');
$defaultOrgId   = (int) ($mSettings['default_organizer_id'] ?? (crm_current_user()?->id ?? 0));
$meetingTypes   = [
    'Product Demo', 'Sales Meeting', 'Requirement Discussion', 'Project Discussion',
    'Consultation', 'Follow-up Meeting', 'Technical Discussion', 'Negotiation',
    'Client Onboarding', 'Custom Meeting',
];
?>
<!-- Schedule Meeting Offcanvas Drawer (Right-Side) -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="glxMeetDrawer" style="width: 500px; max-width: 96vw;" aria-labelledby="glxMeetDrawerLabel">
    <div class="offcanvas-header border-bottom py-2 px-3">
        <div>
            <h6 class="offcanvas-title mb-0 fw-semibold d-flex align-items-center gap-2" id="glxMeetDrawerLabel" style="font-size:14px;">
                <span class="d-inline-flex align-items-center justify-content-center rounded" style="width:22px;height:22px;background:#F5EDFC;color:#9224CC;">
                    <i data-lucide="video" style="width:14px;height:14px;"></i>
                </span>
                Schedule Meeting (Google Meet)
            </h6>
            <div class="glx-helper-text" id="gmDrawerSubtitle">Configure client meeting, check live availability &amp; send confirmations</div>
        </div>
        <button type="button" class="btn-close btn-sm" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-3" style="font-size:12.5px;">
        <form id="gmScheduleForm" autocomplete="off">
            <input type="hidden" id="gmIdempotencyKey" name="idempotency_key" value="">
            <input type="hidden" id="gmLeadIdHidden" value="">

            <!-- SECTION A - CLIENT DETAILS -->
            <div class="mb-3 pb-2 border-bottom">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="fw-semibold text-uppercase" style="font-size:11px;letter-spacing:.04em;color:#64748B;">Section A — Client Details</span>
                    <span class="glx-badge glx-badge-neutral" id="gmLeadCodeBadge">—</span>
                </div>
                <div class="row g-2">
                    <div class="col-12">
                        <label class="form-label mb-1">Lead / Company <span class="text-danger">*</span></label>
                        <select id="gmLeadSelect" name="lead_id" class="form-select form-select-sm" required>
                            <option value="">Select Lead...</option>
                            <?php foreach ($leadsList as $ld): ?>
                                <option value="<?= (int) $ld['id'] ?>"
                                    data-code="<?= esc((string) ($ld['lead_code'] ?? '')) ?>"
                                    data-company="<?= esc((string) ($ld['company_name'] ?? '')) ?>"
                                    data-contact="<?= esc((string) ($ld['contact_person'] ?? '')) ?>"
                                    data-mobile="<?= esc((string) ($ld['phone_number'] ?? '')) ?>"
                                    data-whatsapp="<?= esc((string) ($ld['whatsapp_number'] ?? $ld['phone_number'] ?? '')) ?>"
                                    data-email="<?= esc((string) ($ld['email'] ?? '')) ?>"
                                    data-source="<?= esc((string) ($ld['external_provider'] ?? 'Manual')) ?>"
                                    data-assigned="<?= (int) ($ld['assigned_user_id'] ?? 0) ?>">
                                    <?= esc(($ld['lead_code'] ?? '#' . $ld['id']) . ' — ' . ($ld['company_name'] ?? '') . (! empty($ld['contact_person']) ? ' (' . $ld['contact_person'] . ')' : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-1">Client Name</label>
                        <input type="text" id="gmClientName" class="form-control form-control-sm" readonly placeholder="Auto-populated">
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-1">Company Name</label>
                        <input type="text" id="gmCompanyName" class="form-control form-control-sm" readonly>
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-1">Mobile / WhatsApp</label>
                        <input type="text" id="gmClientWhatsapp" name="client_whatsapp" class="form-control form-control-sm" placeholder="+91...">
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-1">Client Email</label>
                        <input type="email" id="gmClientEmail" name="client_email" class="form-control form-control-sm" placeholder="Optional for WhatsApp-only">
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-1">Lead Source</label>
                        <input type="text" id="gmLeadSource" class="form-control form-control-sm" readonly>
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-1">Assigned Sales Rep</label>
                        <input type="text" id="gmLeadAssignedRep" class="form-control form-control-sm" readonly>
                    </div>
                </div>
            </div>

            <!-- SECTION B - MEETING DETAILS -->
            <div class="mb-3 pb-2 border-bottom">
                <div class="fw-semibold text-uppercase mb-2" style="font-size:11px;letter-spacing:.04em;color:#64748B;">Section B — Meeting Details</div>
                <div class="row g-2">
                    <div class="col-12">
                        <label class="form-label mb-1">Meeting Title <span class="text-danger">*</span></label>
                        <input type="text" id="gmTitle" name="meeting_title" class="form-control form-control-sm" placeholder="Product Demo - Client Company" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-1">Meeting Type</label>
                        <select id="gmType" name="meeting_type" class="form-select form-select-sm">
                            <?php foreach ($meetingTypes as $mt): ?>
                                <option value="<?= esc($mt) ?>" <?= $mt === $defaultType ? 'selected' : '' ?>><?= esc($mt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-1">Meeting Mode</label>
                        <select id="gmMode" name="meeting_mode" class="form-select form-select-sm">
                            <option value="Google Meet" selected>Google Meet (Auto Link)</option>
                            <option value="Offline">Offline (In-Person)</option>
                            <option value="Manual">Manual / Phone</option>
                        </select>
                    </div>

                    <div class="col-12 <?= empty($gAccounts) ? 'd-none' : '' ?>" id="gmGoogleAccRow">
                        <label class="form-label mb-1">Google Calendar / Organizer Account</label>
                        <select id="gmGoogleAccountId" name="google_account_id" class="form-select form-select-sm">
                            <option value="">Auto-resolve Organizer Account</option>
                            <?php foreach ($gAccounts as $ga): ?>
                                <?php if ($ga['connection_status'] === 'connected'): ?>
                                    <option value="<?= (int) $ga['id'] ?>"><?= esc($ga['google_email'] . ' (' . strtoupper((string) ($ga['authentication_type'] ?? 'oauth2')) . ')') ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12 d-none" id="gmLocationRow">
                        <label class="form-label mb-1">Meeting Location</label>
                        <input type="text" id="gmLocation" name="meeting_location" class="form-control form-control-sm" placeholder="Office / Client address">
                    </div>

                    <div class="col-4">
                        <label class="form-label mb-1">Meeting Date <span class="text-danger">*</span></label>
                        <input type="text" id="gmDate" name="meeting_date" class="form-control form-control-sm" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label mb-1">Start Time <span class="text-danger">*</span></label>
                        <input type="time" id="gmStartTime" name="start_time" class="form-control form-control-sm" value="10:30" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label mb-1">Duration</label>
                        <select id="gmDuration" name="duration_minutes" class="form-select form-select-sm">
                            <?php foreach ([15, 30, 45, 60, 90] as $d): ?>
                                <option value="<?= $d ?>" <?= $d === $defaultDur ? 'selected' : '' ?>><?= $d ?> Min</option>
                            <?php endforeach; ?>
                            <option value="custom">Custom</option>
                        </select>
                    </div>
                    <div class="col-4 d-none" id="gmCustomDurWrap">
                        <label class="form-label mb-1">Custom Min</label>
                        <input type="number" id="gmCustomDur" min="5" max="480" value="30" class="form-control form-control-sm">
                    </div>
                    <div class="col-4">
                        <label class="form-label mb-1">End Time</label>
                        <input type="time" id="gmEndTime" name="end_time" class="form-control form-control-sm" value="11:00">
                    </div>
                    <div class="col-4">
                        <label class="form-label mb-1">Timezone</label>
                        <select id="gmTimezone" name="timezone" class="form-select form-select-sm">
                            <?php foreach (['Asia/Kolkata', 'UTC', 'Asia/Dubai', 'Asia/Singapore', 'Europe/London', 'America/New_York'] as $tzOpt): ?>
                                <option value="<?= esc($tzOpt) ?>" <?= $tzOpt === $defaultTz ? 'selected' : '' ?>><?= esc($tzOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label mb-1">Meeting Organizer <span class="text-danger">*</span></label>
                        <select id="gmOrganizer" name="organizer_id" class="form-select form-select-sm" required>
                            <?php foreach ($usersList as $u): ?>
                                <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === $defaultOrgId ? 'selected' : '' ?>>
                                    <?= esc(($u['full_name'] ?: ($u['username'] ?? 'User')) . (! empty($u['email']) ? ' (' . $u['email'] . ')' : '')) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Availability Check Banner -->
                    <div class="col-12">
                        <div id="gmAvailBox" class="p-2 rounded border d-flex flex-column gap-1" style="background:#F8F9FC;border-color:#E2E8F0;font-size:11.5px;">
                            <div class="d-flex align-items-center justify-content-between">
                                <span id="gmAvailStatus" class="text-secondary">Checking availability...</span>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="btnGmCheckAvail" style="height:22px;font-size:11px;">Check Slot</button>
                            </div>
                            <div id="gmSuggestedSlots" class="d-none flex-wrap gap-1 mt-1"></div>
                            <div class="form-check d-none mt-1" id="gmOverrideWrap">
                                <input class="form-check-input" type="checkbox" id="gmIgnoreConflicts" name="ignore_conflicts" value="1">
                                <label class="form-check-label text-warning fw-medium" for="gmIgnoreConflicts">Override availability warning</label>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="form-label mb-1">Additional Participants <span class="glx-helper-text">(comma-separated emails)</span></label>
                        <input type="text" id="gmParticipants" name="additional_participants" class="form-control form-control-sm" placeholder="colleague@company.com, cto@client.com">
                    </div>
                    <div class="col-12">
                        <label class="form-label mb-1">Meeting Agenda <span class="glx-helper-text">(visible to client in invite)</span></label>
                        <textarea id="gmAgenda" name="meeting_agenda" rows="2" class="form-control form-control-sm" placeholder="Demo walkthrough, requirements & pricing"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label mb-1">Internal CRM Notes <span class="glx-badge glx-badge-neutral">Private — Never sent to client</span></label>
                        <textarea id="gmInternalNotes" name="internal_notes" rows="2" class="form-control form-control-sm" placeholder="Budget notes / internal prep"></textarea>
                    </div>
                </div>
            </div>

            <!-- SECTION C - NOTIFICATIONS -->
            <div class="mb-3">
                <div class="fw-semibold text-uppercase mb-2" style="font-size:11px;letter-spacing:.04em;color:#64748B;">Section C — Notifications</div>
                <div class="row g-1">
                    <div class="col-6">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="gmSendGCal" name="send_google_invite" value="1" <?= ! empty($mSettings['enable_email_invitations']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="gmSendGCal">Google Calendar Invite</label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="gmSendWhatsApp" name="send_whatsapp_confirmation" value="1" <?= ! empty($mSettings['enable_whatsapp_notifications']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="gmSendWhatsApp">WhatsApp Confirmation</label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="gmSendEmail" name="send_email_confirmation" value="1" <?= ! empty($mSettings['enable_email_invitations']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="gmSendEmail">Email Confirmation</label>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="gmEnableReminders" name="enable_reminders" value="1" <?= ! isset($mSettings['enable_reminders']) || ! empty($mSettings['enable_reminders']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="gmEnableReminders">Automatic Reminders</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="gmNotifyEmp" name="notify_assigned_employee" value="1" checked>
                            <label class="form-check-label" for="gmNotifyEmp">Notify Assigned Sales Employee</label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION D - ACTIONS -->
            <div class="d-flex flex-wrap justify-content-end gap-2 pt-2 border-top sticky-bottom bg-white pb-1">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="offcanvas">Cancel</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnGmSaveDraft">Save Draft</button>
                <button type="button" class="btn btn-outline-primary btn-sm" id="btnGmScheduleOnly">Schedule Meeting</button>
                <button type="submit" class="btn btn-primary btn-sm" id="btnGmScheduleSend">
                    <i data-lucide="send" style="width:13px;height:13px;"></i> Schedule &amp; Send Invitation
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Reschedule Meeting Modal -->
<div class="modal fade" id="glxRescheduleModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:440px;">
        <div class="modal-content">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title mb-0 fw-semibold">Reschedule Meeting</h6>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <form id="gmRescheduleForm">
                <div class="modal-body p-3" style="font-size:12.5px;">
                    <input type="hidden" id="gmResId">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label mb-1">New Date <span class="text-danger">*</span></label>
                            <input type="date" id="gmResDate" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">New Start Time <span class="text-danger">*</span></label>
                            <input type="time" id="gmResTime" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Duration (Min)</label>
                            <input type="number" id="gmResDuration" class="form-control form-control-sm" value="30" min="5" max="480">
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Timezone</label>
                            <input type="text" id="gmResTz" class="form-control form-control-sm" value="<?= esc($defaultTz) ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label mb-1">Reason for Reschedule</label>
                            <input type="text" id="gmResReason" class="form-control form-control-sm" placeholder="Client requested another time">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="gmResNotifyWa" checked>
                                <label class="form-check-label" for="gmResNotifyWa">Send Rescheduled Notification (WhatsApp / Email / Calendar)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btnGmResSubmit">Confirm Reschedule</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Cancel Meeting Modal -->
<div class="modal fade" id="glxCancelModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:420px;">
        <div class="modal-content">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title mb-0 fw-semibold text-danger">Cancel Meeting</h6>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <form id="gmCancelForm">
                <div class="modal-body p-3" style="font-size:12.5px;">
                    <input type="hidden" id="gmCancelId">
                    <div class="mb-2">
                        <label class="form-label mb-1">Cancellation Reason <span class="text-danger">*</span></label>
                        <textarea id="gmCancelReason" rows="2" class="form-control form-control-sm" required placeholder="State reason for cancelling meeting..."></textarea>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="gmCancelNotify" checked>
                        <label class="form-check-label" for="gmCancelNotify">Cancel Google Calendar Event &amp; Notify Client</label>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Back</button>
                    <button type="submit" class="btn btn-danger btn-sm" id="btnGmCancelSubmit">Cancel Meeting</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Outcome & Next Follow-up Modal -->
<div class="modal fade" id="glxOutcomeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:480px;">
        <div class="modal-content">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title mb-0 fw-semibold">Record Meeting Outcome &amp; Next Follow-up</h6>
                <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal"></button>
            </div>
            <form id="gmOutcomeForm">
                <div class="modal-body p-3" style="font-size:12.5px;">
                    <input type="hidden" id="gmOutId">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label mb-1">Meeting Status</label>
                            <select id="gmOutStatus" class="form-select form-select-sm">
                                <option value="Completed">Completed</option>
                                <option value="No Show">No Show</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Outcome <span class="text-danger">*</span></label>
                            <select id="gmOutOutcome" class="form-select form-select-sm" required>
                                <option value="Interested">Interested</option>
                                <option value="Demo Completed">Demo Completed</option>
                                <option value="Follow-up Required">Follow-up Required</option>
                                <option value="Proposal Requested">Proposal Requested</option>
                                <option value="Quotation Requested">Quotation Requested</option>
                                <option value="Negotiation">Negotiation</option>
                                <option value="Converted">Converted</option>
                                <option value="Not Interested">Not Interested</option>
                                <option value="Lost">Lost</option>
                                <option value="Client Not Available">Client Not Available</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Actual Duration (Min)</label>
                            <input type="number" id="gmOutActualMin" class="form-control form-control-sm" value="30" min="1">
                        </div>
                        <div class="col-6">
                            <label class="form-label mb-1">Next Action Date (Follow-up)</label>
                            <input type="date" id="gmOutNextDate" class="form-control form-control-sm">
                        </div>
                        <div class="col-12">
                            <label class="form-label mb-1">Outcome Summary</label>
                            <textarea id="gmOutSummary" rows="2" class="form-control form-control-sm" placeholder="Key takeaways & client requirements..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer py-2 px-3">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btnGmOutSubmit">Save Outcome</button>
                </div>
            </form>
        </div>
    </div>
</div>
