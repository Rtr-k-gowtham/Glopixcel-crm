<?php

declare(strict_types=1);

namespace App\Services\Meetings;

use App\Models\Meetings\MeetingAutomationRuleModel;
use App\Services\ActivityLogService;
use Config\Database;

class MeetingAutomationService
{
    public const TRIGGERS = [
        'lead_created'           => 'New Lead Created',
        'lead_assigned'          => 'Lead Assigned',
        'lead_status_changed'    => 'Lead Status Changed',
        'lead_interested'        => 'Lead Marked as Interested',
        'lead_qualified'         => 'Lead Marked as Qualified',
        'demo_requested'         => 'Demo Requested',
        'followup_created'       => 'Follow-up Date Created',
        'followup_to_meeting'    => 'Follow-up Converted into Meeting',
        'appointment_confirmed'  => 'Appointment Confirmed',
        'google_sheets_imported' => 'Google Sheets Lead Imported',
        'meta_lead_received'     => 'Meta Lead Received',
    ];

    public function __construct(
        private readonly MeetingAutomationRuleModel $rules = new MeetingAutomationRuleModel(),
        private readonly MeetingService $meetings = new MeetingService(),
        private readonly MeetingAvailabilityService $availability = new MeetingAvailabilityService(),
        private readonly ActivityLogService $activityLog = new ActivityLogService()
    ) {
    }

    public function evaluateLeadTrigger(int $tenantId, string $triggerEvent, array $lead, array $context = [], int $actorId = 1, bool $dryRun = false): array
    {
        $cfg = $this->availability->getTenantSettings($tenantId);
        if (! $dryRun && empty($cfg['auto_create_enabled'])) {
            return ['matched' => 0, 'executed' => 0, 'results' => []];
        }

        $rules = $this->rules
            ->where('tenant_id', $tenantId)
            ->where('trigger_type', $triggerEvent)
            ->where('is_active', 1)
            ->orderBy('priority', 'ASC')
            ->findAll();

        $db      = Database::connect();
        $matched = 0;
        $exec    = 0;
        $results = [];

        foreach ($rules as $rule) {
            $conds   = json_decode((string) ($rule['conditions_json'] ?? '[]'), true) ?: [];
            $actions = json_decode((string) ($rule['actions_json'] ?? '[]'), true) ?: [];

            if (! $this->matchesConditions($lead, $conds, $context)) {
                continue;
            }
            $matched++;

            $dedupeKey = sprintf('rule_%d_lead_%d_%s', (int) $rule['id'], (int) $lead['id'], $triggerEvent);
            if (! $dryRun) {
                $already = $db->table('crm_meeting_automation_executions')->where('deduplication_key', $dedupeKey)->get()->getRowArray();
                if ($already) {
                    $results[] = ['rule_id' => (int) $rule['id'], 'status' => 'skipped_duplicate'];
                    continue;
                }
            }

            if ($dryRun) {
                $results[] = [
                    'rule_id'   => (int) $rule['id'],
                    'rule_name' => $rule['rule_name'],
                    'status'    => 'would_match',
                    'actions'   => $actions,
                ];
                continue;
            }

            $res = $this->executeActions($tenantId, $rule, $actions, $lead, $cfg, $actorId, $dedupeKey, $triggerEvent);
            $results[] = $res;
            if (($res['status'] ?? '') === 'success') {
                $exec++;
            }
        }

        return ['matched' => $matched, 'executed' => $exec, 'results' => $results];
    }

    private function matchesConditions(array $lead, array $conds, array $context): bool
    {
        if (! empty($conds['lead_source']) && strtolower((string) ($lead['external_provider'] ?? 'manual')) !== strtolower((string) $conds['lead_source'])) {
            return false;
        }
        if (! empty($conds['lead_status']) && strcasecmp((string) ($lead['lead_status'] ?? $lead['lead_type_name'] ?? ''), (string) $conds['lead_status']) !== 0) {
            return false;
        }
        if (! empty($conds['assigned_user_id']) && (int) ($lead['assigned_user_id'] ?? 0) !== (int) $conds['assigned_user_id']) {
            return false;
        }
        if (! empty($conds['product_id']) && (int) ($lead['product_id'] ?? 0) !== (int) $conds['product_id']) {
            return false;
        }
        if (! empty($conds['require_email']) && ! filter_var((string) ($lead['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        if (! empty($conds['require_whatsapp_opt_in']) && (int) ($lead['whatsapp_opt_in'] ?? 0) !== 1) {
            return false;
        }
        if (! empty($conds['require_preferred_datetime']) && (empty($lead['preferred_meeting_date']) || empty($lead['preferred_meeting_time']))) {
            return false;
        }

        return true;
    }

    private function executeActions(int $tenantId, array $rule, array $actions, array $lead, array $cfg, int $actorId, string $dedupeKey, string $triggerEvent): array
    {
        $db          = Database::connect();
        $organizerId = (int) ($actions['organizer_id'] ?? $lead['assigned_user_id'] ?? $cfg['default_organizer_id'] ?? $actorId ?: 1);
        $duration    = (int) ($actions['duration_minutes'] ?? $cfg['default_duration_minutes'] ?? 30);
        $tz          = (string) ($cfg['default_timezone'] ?? 'Asia/Kolkata');

        $prefDate = trim((string) ($lead['preferred_meeting_date'] ?? ''));
        $prefTime = substr(trim((string) ($lead['preferred_meeting_time'] ?? '')), 0, 5);

        // If time is missing and rule doesn't say find_slot, create a pending scheduling task instead of booking an arbitrary time
        if (($prefDate === '' || $prefTime === '') && ! empty($actions['find_available_slot'])) {
            $slot = $this->availability->findFirstAvailableSlot($tenantId, $organizerId, date('Y-m-d'), $duration, $tz);
            if ($slot) {
                $prefDate = $slot['date'];
                $prefTime = $slot['start_time'];
            }
        }

        $meetingId = null;
        $status    = 'success';
        $message   = 'Automation executed cleanly.';

        if ($prefDate === '' || $prefTime === '') {
            // Create follow-up / pending scheduling reminder instead of arbitrary meeting time
            if ($db->tableExists('tm_tasks')) {
                $this->activityLog->notify(
                    $organizerId,
                    'Schedule Google Meet Pending',
                    "Lead {$lead['lead_code']} ({$lead['company_name']}) triggered '{$rule['rule_name']}', awaiting preferred meeting date/time.",
                    '/leads/view/' . (int) $lead['id'],
                    'warning'
                );
            }
            $status  = 'pending_time';
            $message = 'Preferred meeting date/time missing; created pending scheduling notification for employee.';
        } elseif (! empty($actions['create_meeting'])) {
            // Keep external notifications off unless explicitly enabled in both rule AND tenant settings
            $allowWa = ! empty($actions['send_whatsapp']) && ! empty($cfg['enable_whatsapp_notifications']);
            $allowEm = ! empty($actions['send_calendar_invite']) && ! empty($cfg['enable_email_invitations']) && filter_var((string) ($lead['email'] ?? ''), FILTER_VALIDATE_EMAIL);

            $mRes = $this->meetings->scheduleMeeting($tenantId, [
                'lead_id'              => (int) $lead['id'],
                'organizer_id'         => $organizerId,
                'meeting_title'        => $actions['meeting_title'] ?? '',
                'meeting_type'         => $actions['meeting_type'] ?? ($cfg['default_meeting_type'] ?? 'Product Demo'),
                'meeting_mode'         => ! empty($actions['generate_meet_link'] ?? true) ? 'Google Meet' : 'Offline',
                'meeting_date'         => $prefDate,
                'start_time'           => $prefTime,
                'duration_minutes'     => $duration,
                'timezone'             => $tz,
                'send_calendar_invite' => $allowEm,
                'send_whatsapp'        => $allowWa,
                'send_email'           => $allowEm,
                'notify_employee'      => ! empty($actions['notify_employee'] ?? true),
                'idempotency_key'      => $dedupeKey,
            ], $actorId);

            if (! empty($mRes['ok'])) {
                $meetingId = (int) $mRes['id'];
                $message   = 'Meeting scheduled automatically (' . ($mRes['meeting']['meeting_number'] ?? $meetingId) . ').';
            } else {
                $status  = 'failed';
                $message = (string) ($mRes['message'] ?? 'Automation meeting creation failed.');
            }
        }

        $db->table('crm_meeting_automation_executions')->insert([
            'tenant_id'         => $tenantId,
            'rule_id'           => (int) $rule['id'],
            'lead_id'           => (int) $lead['id'],
            'trigger_event'     => $triggerEvent,
            'execution_status'  => $status,
            'deduplication_key' => $dedupeKey,
            'meeting_id'        => $meetingId,
            'message'           => mb_substr($message, 0, 480),
            'executed_at'       => date('Y-m-d H:i:s'),
        ]);

        return [
            'rule_id'    => (int) $rule['id'],
            'status'     => $status,
            'meeting_id' => $meetingId,
            'message'    => $message,
        ];
    }
}
