<?php

declare(strict_types=1);

namespace App\Services\Meetings;

use App\Models\FollowUpModel;
use App\Models\LeadModel;
use App\Models\MeetingModel;
use App\Models\Meetings\CrmMeetingModel;
use App\Models\Meetings\MeetingParticipantModel;
use App\Services\ActivityLogService;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

class MeetingService
{
    public const MEETING_TYPES = [
        'Product Demo',
        'Sales Meeting',
        'Requirement Discussion',
        'Project Discussion',
        'Consultation',
        'Follow-up Meeting',
        'Technical Discussion',
        'Negotiation',
        'Client Onboarding',
        'Custom Meeting',
    ];

    public const MEETING_STATUSES = [
        'Draft',
        'Pending Confirmation',
        'Scheduled',
        'In Progress',
        'Completed',
        'Rescheduled',
        'Cancelled',
        'No Show',
    ];

    public const MEETING_OUTCOMES = [
        'Interested',
        'Not Interested',
        'Follow-up Required',
        'Demo Completed',
        'Proposal Requested',
        'Quotation Requested',
        'Negotiation',
        'Converted',
        'Lost',
        'Client Not Available',
    ];

    public function __construct(
        private readonly CrmMeetingModel $meetings = new CrmMeetingModel(),
        private readonly MeetingParticipantModel $participants = new MeetingParticipantModel(),
        private readonly MeetingAvailabilityService $availability = new MeetingAvailabilityService(),
        private readonly GoogleOAuthService $oauth = new GoogleOAuthService(),
        private readonly GoogleMeetService $meet = new GoogleMeetService(),
        private readonly GoogleCalendarService $calendar = new GoogleCalendarService(),
        private readonly MeetingNotificationService $notifier = new MeetingNotificationService(),
        private readonly MeetingReminderService $reminders = new MeetingReminderService(),
        private readonly ActivityLogService $activityLog = new ActivityLogService()
    ) {
    }

    public function generateMeetingNumber(int $tenantId): string
    {
        $db     = Database::connect();
        $year   = date('Y');
        $seqKey = 'mtg_code_' . $year;
        $now    = date('Y-m-d H:i:s');

        $row = $db->table('lead_sequences')->where('seq_key', $seqKey)->get()->getRowArray();
        if (! $row) {
            $next = 1;
            $db->table('lead_sequences')->insert([
                'seq_key'     => $seqKey,
                'last_number' => 1,
                'updated_at'  => $now,
            ]);
        } else {
            $next = ((int) $row['last_number']) + 1;
            $db->table('lead_sequences')->where('seq_key', $seqKey)->update([
                'last_number' => $next,
                'updated_at'  => $now,
            ]);
        }

        $code = sprintf('MTG-%s-%04d', $year, $next);
        while ($db->table('crm_meetings')->where('meeting_number', $code)->countAllResults() > 0) {
            $next++;
            $db->table('lead_sequences')->where('seq_key', $seqKey)->update(['last_number' => $next, 'updated_at' => $now]);
            $code = sprintf('MTG-%s-%04d', $year, $next);
        }

        return $code;
    }

    /**
     * Schedule a CRM meeting (and optionally generate a real Google Meet link + send invitations).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function scheduleMeeting(int $tenantId, array $input, int $actorId): array
    {
        $db     = Database::connect();
        $leadId = (int) ($input['lead_id'] ?? 0);
        $lead   = model(LeadModel::class)->findWithRelations($leadId);
        if (! $lead) {
            return ['ok' => false, 'message' => 'Selected Lead does not exist.', 'errors' => ['lead_id' => 'Invalid lead.']];
        }

        $cfg         = $this->availability->getTenantSettings($tenantId);
        $tzName      = trim((string) ($input['timezone'] ?? $cfg['default_timezone'] ?? 'Asia/Kolkata')) ?: 'Asia/Kolkata';
        $tz          = new DateTimeZone($tzName);
        $utcTz       = new DateTimeZone('UTC');
        $isDraft     = ! empty($input['is_draft']) || (($input['meeting_status'] ?? '') === 'Draft');
        $mode        = trim((string) ($input['meeting_mode'] ?? 'Google Meet'));
        $meetingType = trim((string) ($input['meeting_type'] ?? $cfg['default_meeting_type'] ?? 'Product Demo'));
        $organizerId = (int) ($input['organizer_id'] ?? $input['assigned_user_id'] ?? $lead['assigned_user_id'] ?? $actorId);
        $dateLocal   = trim((string) ($input['meeting_date'] ?? ''));
        $startLocal  = substr(trim((string) ($input['start_time'] ?? $input['meeting_time'] ?? '')), 0, 5);
        $duration    = max(5, (int) ($input['duration_minutes'] ?? $cfg['default_duration_minutes'] ?? 30));

        if ($dateLocal === '' || $startLocal === '') {
            return ['ok' => false, 'message' => 'Meeting date and start time are required.', 'errors' => ['meeting_date' => 'Date and time required.']];
        }

        $startObj = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateLocal . ' ' . $startLocal, $tz);
        if (! $startObj) {
            return ['ok' => false, 'message' => 'Invalid meeting date or start time format.', 'errors' => ['meeting_date' => 'Invalid date/time.']];
        }

        if (! empty($input['end_time'])) {
            $endCandidate = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateLocal . ' ' . substr((string) $input['end_time'], 0, 5), $tz);
            if (! $endCandidate || $endCandidate <= $startObj) {
                return ['ok' => false, 'message' => 'End time must be after start time.', 'errors' => ['end_time' => 'End time must be after start time.']];
            }
            $duration = (int) round(($endCandidate->getTimestamp() - $startObj->getTimestamp()) / 60);
        } else {
            $endCandidate = $startObj->modify('+' . $duration . ' minutes');
        }

        if (! $isDraft && $startObj->getTimestamp() < time() - 60) {
            return ['ok' => false, 'message' => 'Cannot schedule a meeting in the past.', 'errors' => ['meeting_date' => 'Date/time cannot be in the past.']];
        }

        $startUtc = $startObj->setTimezone($utcTz)->format('Y-m-d H:i:s');
        $endUtc   = $endCandidate->setTimezone($utcTz)->format('Y-m-d H:i:s');

        // Idempotency protection
        $idempKey = trim((string) ($input['idempotency_key'] ?? ''));
        if ($idempKey !== '') {
            $existingIdemp = $this->meetings->where('tenant_id', $tenantId)->where('idempotency_key', $idempKey)->first();
            if ($existingIdemp) {
                return ['ok' => true, 'id' => (int) $existingIdemp['id'], 'meeting' => $this->getMeetingDetail($tenantId, (int) $existingIdemp['id']), 'deduplicated' => true];
            }
        }

        // Duplicate active meeting guard for same lead + start_datetime
        $dupSlot = $this->meetings
            ->where('tenant_id', $tenantId)
            ->where('lead_id', $leadId)
            ->where('start_datetime', $startUtc)
            ->whereNotIn('meeting_status', ['Cancelled', 'Completed', 'No Show'])
            ->first();
        if ($dupSlot) {
            return ['ok' => false, 'message' => 'A meeting is already scheduled for this lead at the exact same date & time (' . $dupSlot['meeting_number'] . ').'];
        }

        // Availability & Conflict check right before creation (unless explicitly overridden or Draft)
        $googleAccId = ! empty($input['google_account_id']) ? (int) $input['google_account_id'] : null;
        if (! $isDraft && empty($input['ignore_conflicts'])) {
            $avail = $this->availability->checkAvailability($tenantId, $organizerId, $dateLocal, $startLocal, $duration, $tzName, null, $googleAccId);
            if (! $avail['available']) {
                return [
                    'ok'              => false,
                    'conflict'        => true,
                    'message'         => implode(' ', $avail['reasons']),
                    'suggested_slots' => $avail['suggested_slots'],
                    'errors'          => ['start_time' => $avail['reasons'][0] ?? 'Organizer unavailable.'],
                ];
            }
        }

        $title = trim((string) ($input['meeting_title'] ?? ''));
        if ($title === '') {
            $tpl   = (string) ($cfg['default_title_template'] ?: '{{meeting_type}} - {{company_name}}');
            $title = str_replace(['{{meeting_type}}', '{{company_name}}', '{{client_name}}'], [$meetingType, $lead['company_name'], $lead['contact_person'] ?: $lead['company_name']], $tpl);
        }

        $extraParticipants = $this->parseAdditionalParticipants($input['additional_participants'] ?? []);
        $clientEmail       = trim((string) ($input['client_email'] ?? $lead['email'] ?? ''));
        if ($clientEmail !== '' && ! filter_var($clientEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Client email address format is invalid.', 'errors' => ['client_email' => 'Invalid email format.']];
        }

        $sendGoogleInvite = ! empty($input['send_calendar_invite']);
        $sendWhatsApp     = ! empty($input['send_whatsapp']);
        $sendEmail        = ! empty($input['send_email']);

        // Google Meet API call must happen only for non-draft Google Meet mode when not explicitly skipped
        $googleAccount = $this->oauth->resolveOrganizerAccount($tenantId, $organizerId, $googleAccId);
        $googleData    = [
            'calendar_id'       => $googleAccount['calendar_id'] ?? null,
            'event_id'          => null,
            'conference_id'     => null,
            'meet_link'         => trim((string) ($input['manual_meeting_link'] ?? '')) ?: null,
            'html_link'         => null,
            'conference_status' => $mode === 'Google Meet' ? 'Pending' : 'NotRequired',
            'conference_error'  => null,
            'sync_status'       => 'Disabled',
        ];
        $confRequestId = bin2hex(random_bytes(16));

        if (! $isDraft && $mode === 'Google Meet' && empty($googleData['meet_link'])) {
            if (! $googleAccount) {
                return [
                    'ok'                => false,
                    'google_auth_error' => true,
                    'message'           => 'No connected Google Account or Workspace Service Account found. Connect Google Meet under Settings -> Integrations -> Google Meet before generating Google Meet links.',
                ];
            }

            $attendees = [];
            if ($clientEmail !== '') {
                $attendees[] = ['email' => $clientEmail, 'displayName' => (string) ($lead['contact_person'] ?: $lead['company_name'])];
            }
            foreach ($extraParticipants as $ep) {
                if (! empty($ep['email'])) {
                    $attendees[] = ['email' => $ep['email'], 'displayName' => $ep['name']];
                }
            }

            try {
                // Public calendar description NEVER includes private CRM internal_notes
                $gRes = $this->meet->createMeetEvent($tenantId, (int) $googleAccount['id'], [
                    'organizer_id'          => $organizerId,
                    'calendar_id'           => $googleAccount['calendar_id'] ?: 'primary',
                    'summary'               => $title,
                    'description'           => trim((string) ($input['meeting_description'] ?? $cfg['default_description'] ?? '')),
                    'start_datetime'        => $startUtc,
                    'end_datetime'          => $endUtc,
                    'timezone'              => $tzName,
                    'attendees'             => $attendees,
                    'conference_request_id' => $confRequestId,
                    'send_updates'          => ($sendGoogleInvite && $attendees !== []) ? 'all' : 'none',
                ]);
                $googleData = array_merge($googleData, $gRes, [
                    'calendar_id' => $googleAccount['calendar_id'] ?: 'primary',
                    'sync_status' => 'Synced',
                ]);
            } catch (\Throwable $e) {
                return [
                    'ok'                => false,
                    'google_api_error'  => true,
                    'message'           => 'Google Calendar API failed to create Meet event: ' . $e->getMessage(),
                ];
            }
        }

        $db->transBegin();
        try {
            $meetingNumber = $this->generateMeetingNumber($tenantId);
            $status        = $isDraft ? 'Draft' : ($googleData['conference_status'] === 'Pending' && $mode === 'Google Meet' ? 'Pending Confirmation' : 'Scheduled');
            $now           = date('Y-m-d H:i:s');

            // Keep legacy CRM meetings table synchronized cleanly for existing dashboard/report widgets
            $legacyId = (int) model(MeetingModel::class)->insert([
                'lead_id'          => $leadId,
                'meeting_type'     => $mode === 'Offline' ? 'Offline' : 'Online',
                'meeting_date'     => $startObj->format('Y-m-d'),
                'meeting_time'     => $startObj->format('H:i:s'),
                'meeting_link'     => $mode !== 'Offline' ? ($googleData['meet_link'] ?: null) : null,
                'meeting_location' => $mode === 'Offline' ? trim((string) ($input['meeting_location'] ?? '')) : null,
                'assigned_user_id' => $organizerId,
                'agenda'           => mb_substr($title, 0, 250),
                'notes'            => trim((string) ($input['meeting_description'] ?? '')) ?: null,
                'status'           => $status === 'Draft' ? 'Scheduled' : 'Scheduled',
                'created_by'       => $actorId,
            ], true);

            $meetingId = (int) $this->meetings->insert([
                'tenant_id'             => $tenantId,
                'meeting_number'        => $meetingNumber,
                'legacy_meeting_id'     => $legacyId ?: null,
                'lead_id'               => $leadId,
                'organizer_id'          => $organizerId,
                'assigned_user_id'      => $organizerId,
                'google_account_id'     => $googleAccount ? (int) $googleAccount['id'] : null,
                'meeting_title'         => $title,
                'meeting_type'          => $meetingType,
                'meeting_mode'          => $mode,
                'meeting_location'      => $mode === 'Offline' ? trim((string) ($input['meeting_location'] ?? '')) : null,
                'meeting_description'   => trim((string) ($input['meeting_description'] ?? '')) ?: null,
                'internal_notes'        => trim((string) ($input['internal_notes'] ?? '')) ?: null,
                'start_datetime'        => $startUtc,
                'end_datetime'          => $endUtc,
                'timezone'              => $tzName,
                'duration_minutes'      => $duration,
                'google_calendar_id'    => $googleData['calendar_id'],
                'google_event_id'       => $googleData['event_id'],
                'google_conference_id'  => $googleData['conference_id'],
                'conference_request_id' => $confRequestId,
                'google_meet_link'      => $googleData['meet_link'],
                'google_calendar_link'  => $googleData['html_link'],
                'conference_status'     => $googleData['conference_status'],
                'conference_error'      => $googleData['conference_error'] ?? null,
                'meeting_status'        => $status,
                'sync_status'           => $googleData['sync_status'],
                'idempotency_key'       => $idempKey !== '' ? $idempKey : null,
                'created_by'            => $actorId,
                'updated_by'            => $actorId,
            ], true);

            // Store participants
            $this->participants->insert([
                'tenant_id'         => $tenantId,
                'meeting_id'        => $meetingId,
                'participant_type'  => 'client',
                'participant_name'  => (string) ($lead['contact_person'] ?: $lead['company_name']),
                'email'             => $clientEmail !== '' ? $clientEmail : null,
                'mobile'            => trim((string) ($input['client_mobile'] ?? $lead['whatsapp_number'] ?? $lead['phone_number'] ?? '')) ?: null,
                'whatsapp_opt_in'   => isset($input['whatsapp_opt_in']) ? (int) (bool) $input['whatsapp_opt_in'] : ((int) ($lead['whatsapp_opt_in'] ?? 1)),
                'invitation_status' => $sendGoogleInvite && $clientEmail !== '' ? 'sent' : 'pending',
                'response_status'   => 'needsAction',
            ]);
            foreach ($extraParticipants as $ep) {
                $this->participants->insert([
                    'tenant_id'         => $tenantId,
                    'meeting_id'        => $meetingId,
                    'participant_type'  => 'guest',
                    'participant_name'  => $ep['name'],
                    'email'             => $ep['email'],
                    'mobile'            => $ep['mobile'] ?? null,
                    'whatsapp_opt_in'   => 1,
                    'invitation_status' => $sendGoogleInvite ? 'sent' : 'pending',
                    'response_status'   => 'needsAction',
                ]);
            }

            $this->logMeetingAudit($tenantId, $meetingId, 'created', [], [
                'meeting_number' => $meetingNumber,
                'start_datetime' => $startUtc,
                'meeting_status' => $status,
                'google_meet_link'=> $googleData['meet_link'],
            ], $actorId);

            $this->activityLog->log(
                'meetings',
                'scheduled',
                "Scheduled {$mode} ({$meetingNumber}: {$title}) on " . $startObj->format('d M Y h:i A'),
                $leadId,
                $actorId,
                ['meeting_id' => $meetingId, 'meet_link' => $googleData['meet_link']]
            );

            $db->transCommit();
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }

        $savedMeeting = $this->meetings->find($meetingId);
        $organizer    = $db->table('users')->where('id', $organizerId)->get()->getRowArray() ?: [];

        // Post-commit non-fatal notifications (WhatsApp failure never deletes a valid Calendar event!)
        $notifResults = ['whatsapp' => null, 'email' => null];
        if (! $isDraft) {
            if (! empty($input['enable_reminders'] ?? $cfg['enable_reminders'])) {
                $remChannels = ['in_app'];
                if ($sendWhatsApp) {
                    $remChannels[] = 'whatsapp';
                }
                if ($sendEmail && $clientEmail !== '') {
                    $remChannels[] = 'email';
                }
                $remMins = ! empty($input['reminder_minutes'])
                    ? (array) $input['reminder_minutes']
                    : (json_decode((string) ($cfg['default_reminder_minutes_json'] ?? '[1440,60,15]'), true) ?: [1440, 60, 15]);
                $this->reminders->syncRemindersForMeeting($savedMeeting, $remChannels, $remMins);
            }

            if ($sendWhatsApp && ($mode !== 'Google Meet' || ! empty($savedMeeting['google_meet_link']))) {
                $notifResults['whatsapp'] = $this->notifier->sendWhatsAppNotification(
                    $savedMeeting,
                    $lead,
                    $organizer,
                    'confirmation',
                    trim((string) ($input['client_mobile'] ?? '')) ?: null
                );
            }
            if ($sendEmail && $clientEmail !== '' && ($mode !== 'Google Meet' || ! empty($savedMeeting['google_meet_link']))) {
                $notifResults['email'] = $this->notifier->sendEmailNotification($savedMeeting, $lead, $organizer, 'confirmation', $clientEmail);
            }
            if (! empty($input['notify_employee'] ?? true)) {
                $this->notifier->notifyAssignedEmployee(
                    $organizerId,
                    $savedMeeting,
                    $lead,
                    'Meeting Scheduled: ' . $savedMeeting['meeting_number'],
                    "{$title} with {$lead['company_name']} on " . $startObj->format('d M Y, h:i A')
                );
            }
        }

        return [
            'ok'            => true,
            'id'            => $meetingId,
            'meeting'       => $this->getMeetingDetail($tenantId, $meetingId),
            'notifications' => $notifResults,
        ];
    }

    public function rescheduleMeeting(int $tenantId, int $meetingId, array $input, int $actorId): array
    {
        $meeting = $this->meetings->where('id', $meetingId)->where('tenant_id', $tenantId)->first();
        if (! $meeting) {
            return ['ok' => false, 'message' => 'Meeting not found.'];
        }
        if (in_array($meeting['meeting_status'], ['Cancelled', 'Completed'], true)) {
            return ['ok' => false, 'message' => 'Cannot reschedule a ' . strtolower($meeting['meeting_status']) . ' meeting.'];
        }

        $tzName     = (string) ($input['timezone'] ?? $meeting['timezone'] ?: 'Asia/Kolkata');
        $tz         = new DateTimeZone($tzName);
        $utcTz      = new DateTimeZone('UTC');
        $dateLocal  = trim((string) ($input['meeting_date'] ?? ''));
        $startLocal = substr(trim((string) ($input['start_time'] ?? '')), 0, 5);
        $duration   = max(5, (int) ($input['duration_minutes'] ?? $meeting['duration_minutes'] ?? 30));

        $startObj = DateTimeImmutable::createFromFormat('Y-m-d H:i', $dateLocal . ' ' . $startLocal, $tz);
        if (! $startObj) {
            return ['ok' => false, 'message' => 'Invalid new meeting date or time.'];
        }
        if ($startObj->getTimestamp() < time() - 60) {
            return ['ok' => false, 'message' => 'New meeting time cannot be in the past.'];
        }
        $endObj   = $startObj->modify('+' . $duration . ' minutes');
        $startUtc = $startObj->setTimezone($utcTz)->format('Y-m-d H:i:s');
        $endUtc   = $endObj->setTimezone($utcTz)->format('Y-m-d H:i:s');

        $organizerId = (int) ($input['organizer_id'] ?? $meeting['organizer_id'] ?: $actorId);
        if (empty($input['ignore_conflicts'])) {
            $avail = $this->availability->checkAvailability($tenantId, $organizerId, $dateLocal, $startLocal, $duration, $tzName, $meetingId, $meeting['google_account_id'] ? (int) $meeting['google_account_id'] : null);
            if (! $avail['available']) {
                return [
                    'ok'              => false,
                    'conflict'        => true,
                    'message'         => implode(' ', $avail['reasons']),
                    'suggested_slots' => $avail['suggested_slots'],
                ];
            }
        }

        // Update existing Google Calendar event WITHOUT creating a duplicate event (preserving existing Meet link)
        $syncStatus = $meeting['sync_status'];
        if (! empty($meeting['google_event_id']) && ! empty($meeting['google_account_id'])) {
            try {
                $gUpd = $this->calendar->updateEvent(
                    $tenantId,
                    (int) $meeting['google_account_id'],
                    (string) ($meeting['google_calendar_id'] ?: 'primary'),
                    (string) $meeting['google_event_id'],
                    [
                        'start_datetime' => $startUtc,
                        'end_datetime'   => $endUtc,
                        'timezone'       => $tzName,
                        'send_updates'   => ! empty($input['notify_attendees'] ?? true) ? 'all' : 'none',
                    ]
                );
                $syncStatus = 'Synced';
                if (! empty($gUpd['meet_link']) && empty($meeting['google_meet_link'])) {
                    $meeting['google_meet_link'] = $gUpd['meet_link'];
                }
            } catch (\Throwable $e) {
                return ['ok' => false, 'google_api_error' => true, 'message' => 'Google Calendar reschedule failed: ' . $e->getMessage()];
            }
        }

        $oldValues = [
            'start_datetime'   => $meeting['start_datetime'],
            'end_datetime'     => $meeting['end_datetime'],
            'duration_minutes' => $meeting['duration_minutes'],
            'meeting_status'   => $meeting['meeting_status'],
        ];

        $this->meetings->update($meetingId, [
            'organizer_id'     => $organizerId,
            'assigned_user_id' => $organizerId,
            'start_datetime'   => $startUtc,
            'end_datetime'     => $endUtc,
            'duration_minutes' => $duration,
            'timezone'         => $tzName,
            'meeting_status'   => 'Rescheduled',
            'sync_status'      => $syncStatus,
            'google_meet_link' => $meeting['google_meet_link'],
            'updated_by'       => $actorId,
        ]);

        if (! empty($meeting['legacy_meeting_id'])) {
            model(MeetingModel::class)->update((int) $meeting['legacy_meeting_id'], [
                'meeting_date' => $startObj->format('Y-m-d'),
                'meeting_time' => $startObj->format('H:i:s'),
                'status'       => 'Scheduled',
            ]);
        }

        $updatedMeeting = $this->meetings->find($meetingId);
        $this->reminders->syncRemindersForMeeting($updatedMeeting, ['in_app']);
        $this->logMeetingAudit($tenantId, $meetingId, 'rescheduled', $oldValues, [
            'start_datetime'   => $startUtc,
            'end_datetime'     => $endUtc,
            'duration_minutes' => $duration,
            'reason'           => $input['reason'] ?? null,
        ], $actorId);

        $this->activityLog->log('meetings', 'rescheduled', "Rescheduled {$meeting['meeting_number']} to " . $startObj->format('d M Y h:i A'), (int) $meeting['lead_id'], $actorId);

        if (! empty($input['send_whatsapp'])) {
            $db        = Database::connect();
            $lead      = $db->table('leads')->where('id', (int) $meeting['lead_id'])->get()->getRowArray() ?: [];
            $organizer = $db->table('users')->where('id', $organizerId)->get()->getRowArray() ?: [];
            $this->notifier->sendWhatsAppNotification($updatedMeeting, $lead, $organizer, 'rescheduled', null, true);
        }

        return ['ok' => true, 'meeting' => $this->getMeetingDetail($tenantId, $meetingId)];
    }

    public function cancelMeeting(int $tenantId, int $meetingId, string $reason, int $actorId, array $options = []): array
    {
        $meeting = $this->meetings->where('id', $meetingId)->where('tenant_id', $tenantId)->first();
        if (! $meeting) {
            return ['ok' => false, 'message' => 'Meeting not found.'];
        }
        $reason = trim($reason);
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Cancellation reason is required.'];
        }

        $syncStatus = $meeting['sync_status'];
        if (! empty($meeting['google_event_id']) && ! empty($meeting['google_account_id'])) {
            try {
                $this->calendar->cancelEvent(
                    $tenantId,
                    (int) $meeting['google_account_id'],
                    (string) ($meeting['google_calendar_id'] ?: 'primary'),
                    (string) $meeting['google_event_id'],
                    ! empty($options['notify_attendees'] ?? true) ? 'all' : 'none'
                );
                $syncStatus = 'Synced';
            } catch (\Throwable $e) {
                $this->meetings->update($meetingId, ['sync_status' => 'Failed', 'conference_error' => mb_substr($e->getMessage(), 0, 480)]);
                return ['ok' => false, 'google_api_error' => true, 'message' => 'Google Calendar cancellation failed: ' . $e->getMessage()];
            }
        }

        $this->meetings->update($meetingId, [
            'meeting_status'      => 'Cancelled',
            'cancellation_reason' => $reason,
            'sync_status'         => $syncStatus,
            'updated_by'          => $actorId,
        ]);

        if (! empty($meeting['legacy_meeting_id'])) {
            model(MeetingModel::class)->update((int) $meeting['legacy_meeting_id'], ['status' => 'Cancelled']);
        }

        $this->reminders->cancelPendingReminders($meetingId);
        $this->logMeetingAudit($tenantId, $meetingId, 'cancelled', ['meeting_status' => $meeting['meeting_status']], ['meeting_status' => 'Cancelled', 'reason' => $reason], $actorId);
        $this->activityLog->log('meetings', 'cancelled', "Cancelled {$meeting['meeting_number']}: {$reason}", (int) $meeting['lead_id'], $actorId);

        if (! empty($options['send_whatsapp'])) {
            $db        = Database::connect();
            $lead      = $db->table('leads')->where('id', (int) $meeting['lead_id'])->get()->getRowArray() ?: [];
            $organizer = $db->table('users')->where('id', (int) ($meeting['organizer_id'] ?: $actorId))->get()->getRowArray() ?: [];
            $this->notifier->sendWhatsAppNotification($this->meetings->find($meetingId), $lead, $organizer, 'cancelled', null, true);
        }

        return ['ok' => true, 'meeting' => $this->getMeetingDetail($tenantId, $meetingId)];
    }

    public function updateOutcomeAndFollowUp(int $tenantId, int $meetingId, array $input, int $actorId): array
    {
        $meeting = $this->meetings->where('id', $meetingId)->where('tenant_id', $tenantId)->first();
        if (! $meeting) {
            return ['ok' => false, 'message' => 'Meeting not found.'];
        }

        $status  = trim((string) ($input['meeting_status'] ?? 'Completed'));
        $outcome = trim((string) ($input['meeting_outcome'] ?? ''));

        $nextAction = $input['next_action'] ?? $input['outcome_summary'] ?? null;
        $upd = [
            'meeting_status'          => in_array($status, self::MEETING_STATUSES, true) ? $status : 'Completed',
            'meeting_outcome'         => $outcome !== '' ? $outcome : $meeting['meeting_outcome'],
            'client_feedback'         => array_key_exists('client_feedback', $input) ? (trim((string) $input['client_feedback']) ?: null) : $meeting['client_feedback'],
            'internal_notes'          => array_key_exists('internal_notes', $input) ? (trim((string) $input['internal_notes']) ?: null) : $meeting['internal_notes'],
            'next_action'             => $nextAction !== null ? (trim((string) $nextAction) ?: null) : $meeting['next_action'],
            'actual_duration_minutes' => ! empty($input['actual_duration_minutes']) ? (int) $input['actual_duration_minutes'] : $meeting['actual_duration_minutes'],
            'updated_by'              => $actorId,
        ];

        $fuDate = trim((string) ($input['next_followup_date'] ?? $input['next_action_date'] ?? ''));
        if ($fuDate !== '') {
            $fuTime = substr(trim((string) ($input['next_followup_time'] ?? '11:00')), 0, 5);
            $upd['next_followup_at'] = $fuDate . ' ' . $fuTime . ':00';

            model(FollowUpModel::class)->insert([
                'lead_id'          => (int) $meeting['lead_id'],
                'follow_up_date'   => $fuDate,
                'follow_up_time'   => $fuTime . ':00',
                'assigned_user_id' => ! empty($input['followup_user_id']) ? (int) $input['followup_user_id'] : (int) ($meeting['assigned_user_id'] ?: $actorId),
                'status'           => 'Pending',
                'notes'            => trim((string) ($upd['next_action'] ?? ("Follow-up from meeting {$meeting['meeting_number']}"))) ?: null,
                'created_by'       => $actorId,
            ]);
        }

        $this->meetings->update($meetingId, $upd);

        if (! empty($meeting['legacy_meeting_id'])) {
            $legStatus = in_array($upd['meeting_status'], ['Completed', 'Cancelled'], true) ? $upd['meeting_status'] : 'Scheduled';
            model(MeetingModel::class)->update((int) $meeting['legacy_meeting_id'], ['status' => $legStatus]);
        }

        if (in_array($upd['meeting_status'], ['Completed', 'Cancelled', 'No Show'], true)) {
            $this->reminders->cancelPendingReminders($meetingId);
        }

        $this->logMeetingAudit($tenantId, $meetingId, 'outcome_updated', ['meeting_status' => $meeting['meeting_status'], 'meeting_outcome' => $meeting['meeting_outcome']], $upd, $actorId);
        $this->activityLog->log('meetings', 'outcome', "Updated outcome for {$meeting['meeting_number']}: {$upd['meeting_status']} / {$upd['meeting_outcome']}", (int) $meeting['lead_id'], $actorId);

        return ['ok' => true, 'meeting' => $this->getMeetingDetail($tenantId, $meetingId)];
    }

    public function listMeetings(int $tenantId, int $userId, bool $canViewAll, bool $canViewTeam, array $filters = []): array
    {
        $db = Database::connect();
        $b  = $db->table('crm_meetings m')
            ->select('m.*, l.lead_code, l.company_name, l.contact_person, l.phone_number, l.whatsapp_number, l.email AS lead_email, l.external_provider AS lead_source, l.external_campaign_name, u.full_name AS organizer_name, au.full_name AS assigned_user_name, ga.google_email')
            ->join('leads l', 'l.id = m.lead_id', 'inner')
            ->join('users u', 'u.id = m.organizer_id', 'left')
            ->join('users au', 'au.id = m.assigned_user_id', 'left')
            ->join('crm_google_accounts ga', 'ga.id = m.google_account_id', 'left')
            ->where('m.tenant_id', $tenantId)
            ->where('m.deleted_at', null);

        if (! $canViewAll && ! $canViewTeam) {
            $b->groupStart()
                ->where('m.organizer_id', $userId)
                ->orWhere('m.assigned_user_id', $userId)
                ->orWhere('m.created_by', $userId)
                ->groupEnd();
        }

        if (! empty($filters['scope'])) {
            $todayStart = gmdate('Y-m-d 00:00:00');
            $todayEnd   = gmdate('Y-m-d 23:59:59');
            match ($filters['scope']) {
                'mine'      => $b->groupStart()->where('m.organizer_id', $userId)->orWhere('m.assigned_user_id', $userId)->groupEnd(),
                'today'     => $b->where('m.start_datetime >=', $todayStart)->where('m.start_datetime <=', $todayEnd),
                'upcoming'  => $b->where('m.start_datetime >=', gmdate('Y-m-d H:i:s'))->whereIn('m.meeting_status', ['Scheduled', 'Rescheduled', 'Pending Confirmation']),
                'completed' => $b->where('m.meeting_status', 'Completed'),
                'cancelled' => $b->where('m.meeting_status', 'Cancelled'),
                default     => null,
            };
        }

        if (! empty($filters['lead_id'])) {
            $b->where('m.lead_id', (int) $filters['lead_id']);
        }
        if (! empty($filters['employee_id'])) {
            $eid = (int) $filters['employee_id'];
            $b->groupStart()->where('m.organizer_id', $eid)->orWhere('m.assigned_user_id', $eid)->groupEnd();
        }
        if (! empty($filters['meeting_type'])) {
            $b->where('m.meeting_type', (string) $filters['meeting_type']);
        }
        if (! empty($filters['meeting_status'])) {
            $b->where('m.meeting_status', (string) $filters['meeting_status']);
        }
        if (! empty($filters['lead_source'])) {
            $b->where('l.external_provider', (string) $filters['lead_source']);
        }
        if (! empty($filters['date_from'])) {
            $b->where('m.start_datetime >=', substr((string) $filters['date_from'], 0, 10) . ' 00:00:00');
        }
        if (! empty($filters['date_to'])) {
            $b->where('m.start_datetime <=', substr((string) $filters['date_to'], 0, 10) . ' 23:59:59');
        }
        if (! empty($filters['search'])) {
            $q = trim((string) $filters['search']);
            $b->groupStart()
                ->like('m.meeting_number', $q)
                ->orLike('m.meeting_title', $q)
                ->orLike('l.company_name', $q)
                ->orLike('l.contact_person', $q)
                ->orLike('l.lead_code', $q)
                ->groupEnd();
        }

        $limit = max(1, min(500, (int) ($filters['limit'] ?? 200)));
        return $b->orderBy('m.start_datetime', 'DESC')->limit($limit)->get()->getResultArray();
    }

    public function getMeetingDetail(int $tenantId, int $meetingId): ?array
    {
        $db  = Database::connect();
        $row = $db->table('crm_meetings m')
            ->select('m.*, l.lead_code, l.company_name, l.contact_person, l.phone_number, l.whatsapp_number, l.whatsapp_opt_in, l.email AS lead_email, l.external_provider AS lead_source, l.external_campaign_name, u.full_name AS organizer_name, ai.secret AS organizer_email, au.full_name AS assigned_user_name, ga.google_email, ga.authentication_type')
            ->join('leads l', 'l.id = m.lead_id', 'inner')
            ->join('users u', 'u.id = m.organizer_id', 'left')
            ->join('auth_identities ai', "ai.user_id = u.id AND ai.type = 'email_password'", 'left')
            ->join('users au', 'au.id = m.assigned_user_id', 'left')
            ->join('crm_google_accounts ga', 'ga.id = m.google_account_id', 'left')
            ->where('m.id', $meetingId)
            ->where('m.tenant_id', $tenantId)
            ->where('m.deleted_at', null)
            ->get()
            ->getRowArray();

        if (! $row) {
            return null;
        }

        $row['participants'] = $this->participants->where('meeting_id', $meetingId)->findAll();
        $row['reminders']    = $db->table('crm_meeting_reminders')->where('meeting_id', $meetingId)->orderBy('scheduled_at', 'ASC')->get()->getResultArray();
        $row['logs']         = $db->table('crm_meeting_logs ml')
            ->select('ml.*, u.full_name AS actor_name')
            ->join('users u', 'u.id = ml.performed_by', 'left')
            ->where('ml.meeting_id', $meetingId)
            ->orderBy('ml.id', 'DESC')
            ->get()
            ->getResultArray();
        $row['notification_logs'] = $db->table('crm_meeting_notification_logs')->where('meeting_id', $meetingId)->orderBy('id', 'DESC')->get()->getResultArray();

        return $row;
    }

    public function getDashboardStats(int $tenantId, int $userId, bool $canViewAll, array $filters = []): array
    {
        $all = $this->listMeetings($tenantId, $userId, $canViewAll, true, array_merge($filters, ['limit' => 500]));
        $todayYmd = date('Y-m-d');
        $nowTs    = time();

        $kpis = [
            'total'       => count($all),
            'today'       => 0,
            'upcoming'    => 0,
            'completed'   => 0,
            'cancelled'   => 0,
            'rescheduled' => 0,
            'no_show'     => 0,
            'conversion'  => 0.0,
        ];

        $convertedCount = 0;
        $byEmployee     = [];
        $bySource       = [];
        $byOutcome      = [];
        $todayTimeline  = [];
        $upcomingList   = [];

        foreach ($all as $m) {
            $tz     = new DateTimeZone((string) ($m['timezone'] ?: 'Asia/Kolkata'));
            $locDt  = (new DateTimeImmutable((string) $m['start_datetime'], new DateTimeZone('UTC')))->setTimezone($tz);
            $locDay = $locDt->format('Y-m-d');
            $st     = (string) $m['meeting_status'];

            if ($locDay === $todayYmd) {
                $kpis['today']++;
                $todayTimeline[] = $m;
            }
            if (strtotime((string) $m['start_datetime']) >= $nowTs && in_array($st, ['Scheduled', 'Rescheduled', 'Pending Confirmation'], true)) {
                $kpis['upcoming']++;
                if (count($upcomingList) < 8) {
                    $upcomingList[] = $m;
                }
            }
            if ($st === 'Completed') $kpis['completed']++;
            if ($st === 'Cancelled') $kpis['cancelled']++;
            if ($st === 'Rescheduled') $kpis['rescheduled']++;
            if ($st === 'No Show') $kpis['no_show']++;
            if (($m['meeting_outcome'] ?? '') === 'Converted') $convertedCount++;

            $empName = $m['organizer_name'] ?: 'Unassigned';
            $byEmployee[$empName] = ($byEmployee[$empName] ?? 0) + 1;
            $src = $m['lead_source'] ?: 'manual';
            $bySource[$src] = ($bySource[$src] ?? 0) + 1;
            if (! empty($m['meeting_outcome'])) {
                $byOutcome[$m['meeting_outcome']] = ($byOutcome[$m['meeting_outcome']] ?? 0) + 1;
            }
        }

        if ($kpis['completed'] > 0) {
            $kpis['conversion'] = round(($convertedCount / $kpis['completed']) * 100, 1);
        }

        return [
            'kpis'           => $kpis,
            'today_timeline' => $todayTimeline,
            'upcoming'       => $upcomingList,
            'by_employee'    => $byEmployee,
            'by_source'      => $bySource,
            'by_outcome'     => $byOutcome,
            'recent'         => array_slice($all, 0, 10),
        ];
    }

    private function parseAdditionalParticipants(mixed $raw): array
    {
        $list = [];
        if (is_string($raw)) {
            foreach (preg_split('/[\r\n,;]+/', $raw) ?: [] as $part) {
                $part = trim($part);
                if (filter_var($part, FILTER_VALIDATE_EMAIL)) {
                    $list[] = ['name' => strstr($part, '@', true) ?: $part, 'email' => $part];
                }
            }
        } elseif (is_array($raw)) {
            foreach ($raw as $item) {
                if (is_string($item) && filter_var(trim($item), FILTER_VALIDATE_EMAIL)) {
                    $e = trim($item);
                    $list[] = ['name' => strstr($e, '@', true) ?: $e, 'email' => $e];
                } elseif (is_array($item) && filter_var(trim((string) ($item['email'] ?? '')), FILTER_VALIDATE_EMAIL)) {
                    $e = trim((string) $item['email']);
                    $list[] = ['name' => trim((string) ($item['name'] ?? strstr($e, '@', true))), 'email' => $e, 'mobile' => $item['mobile'] ?? null];
                }
            }
        }
        return $list;
    }

    private function logMeetingAudit(int $tenantId, int $meetingId, string $action, array $old, array $new, int $actorId): void
    {
        Database::connect()->table('crm_meeting_logs')->insert([
            'tenant_id'    => $tenantId,
            'meeting_id'   => $meetingId,
            'action'       => $action,
            'old_values'   => $old !== [] ? json_encode($old, JSON_UNESCAPED_UNICODE) : null,
            'new_values'   => $new !== [] ? json_encode($new, JSON_UNESCAPED_UNICODE) : null,
            'performed_by' => $actorId ?: null,
            'created_at'   => date('Y-m-d H:i:s'),
        ]);
    }
}
