<?php

declare(strict_types=1);

namespace App\Services\Meetings;

use App\Models\Meetings\CrmMeetingModel;
use App\Models\Meetings\MeetingSettingModel;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

class MeetingAvailabilityService
{
    public function __construct(
        private readonly CrmMeetingModel $meetings = new CrmMeetingModel(),
        private readonly MeetingSettingModel $settings = new MeetingSettingModel(),
        private readonly GoogleCalendarService $calendar = new GoogleCalendarService(),
        private readonly GoogleOAuthService $oauth = new GoogleOAuthService()
    ) {
    }

    public function getTenantSettings(int $tenantId): array
    {
        $row = $this->settings->where('tenant_id', $tenantId)->first();
        if ($row) {
            return $row;
        }

        $defaults = [
            'tenant_id'                     => $tenantId,
            'enabled'                       => 1,
            'auto_create_enabled'           => 0,
            'default_duration_minutes'      => 30,
            'default_meeting_type'          => 'Product Demo',
            'default_title_template'        => '{{meeting_type}} - {{company_name}}',
            'default_description'           => 'Scheduled product demonstration and requirement discussion.',
            'default_timezone'              => 'Asia/Kolkata',
            'working_days_json'             => '[1,2,3,4,5,6]',
            'work_start_time'               => '09:30',
            'work_end_time'                 => '18:30',
            'break_start_time'              => '13:00',
            'break_end_time'                => '14:00',
            'buffer_minutes'                => 15,
            'min_notice_minutes'            => 30,
            'max_advance_days'              => 30,
            'enable_email_invitations'      => 1,
            'enable_whatsapp_notifications' => 0,
            'enable_reminders'              => 1,
            'default_reminder_minutes_json' => '[1440,60,15]',
            'enable_conflict_detection'     => 1,
            'enable_auto_followup'          => 1,
            'enable_calendar_sync'          => 1,
        ];
        $this->settings->insert($defaults);
        return $this->settings->where('tenant_id', $tenantId)->first() ?: $defaults;
    }

    /**
     * Check employee/organizer availability across working hours, breaks, CRM meetings, and Google Calendar FreeBusy.
     *
     * @return array<string, mixed>
     */
    public function checkAvailability(
        int $tenantId,
        int $organizerId,
        string $dateLocal,
        string $startTimeLocal,
        int $durationMinutes,
        string $timezone = 'Asia/Kolkata',
        ?int $excludeMeetingId = null,
        ?int $googleAccountId = null
    ): array {
        $cfg   = $this->getTenantSettings($tenantId);
        $tz    = new DateTimeZone($timezone ?: ($cfg['default_timezone'] ?: 'Asia/Kolkata'));
        $utcTz = new DateTimeZone('UTC');

        $startLocal = new DateTimeImmutable($dateLocal . ' ' . $startTimeLocal, $tz);
        $endLocal   = $startLocal->modify('+' . max(5, $durationMinutes) . ' minutes');
        $startUtc   = $startLocal->setTimezone($utcTz)->format('Y-m-d H:i:s');
        $endUtc     = $endLocal->setTimezone($utcTz)->format('Y-m-d H:i:s');

        $reasons = [];

        // 1. Working Day Check
        $workDays = json_decode((string) ($cfg['working_days_json'] ?? '[1,2,3,4,5,6]'), true) ?: [1, 2, 3, 4, 5, 6];
        $dayOfWeek = (int) $startLocal->format('w'); // 0=Sun..6=Sat
        if (! in_array($dayOfWeek, array_map('intval', $workDays), true)) {
            $reasons[] = $startLocal->format('l') . ' is configured as a non-working day.';
        }

        // 2. Working Hours & Break Window Check
        $workStart = (string) ($cfg['work_start_time'] ?? '09:30');
        $workEnd   = (string) ($cfg['work_end_time'] ?? '18:30');
        $sHM = $startLocal->format('H:i');
        $eHM = $endLocal->format('H:i');
        if ($sHM < $workStart || $eHM > $workEnd) {
            $reasons[] = "Selected time falls outside configured working hours ({$workStart} – {$workEnd}).";
        }

        $brkStart = (string) ($cfg['break_start_time'] ?? '');
        $brkEnd   = (string) ($cfg['break_end_time'] ?? '');
        if ($brkStart !== '' && $brkEnd !== '' && $sHM < $brkEnd && $eHM > $brkStart) {
            $reasons[] = "Selected time overlaps break period ({$brkStart} – {$brkEnd}).";
        }

        // 3. Holiday Check (reuse HRM holiday calendar if populated)
        $db = Database::connect();
        if ($db->tableExists('hr_holidays')) {
            $hol = $db->table('hr_holidays')
                ->where('tenant_id', $tenantId)
                ->where('holiday_date', $dateLocal)
                ->where('status', 'Active')
                ->get()
                ->getRowArray();
            if ($hol) {
                $reasons[] = 'Selected date is a company holiday: ' . $hol['name'];
            }
        }

        // 4. Busy Windows: CRM Meetings + Buffer + Google Calendar FreeBusy
        $bufferMins = (int) ($cfg['buffer_minutes'] ?? 0);
        $dayStartUtc = (new DateTimeImmutable($dateLocal . ' 00:00:00', $tz))->setTimezone($utcTz)->format('Y-m-d H:i:s');
        $dayEndUtc   = (new DateTimeImmutable($dateLocal . ' 23:59:59', $tz))->setTimezone($utcTz)->format('Y-m-d H:i:s');

        $busyWindows = $this->collectBusyWindows($tenantId, $organizerId, $dayStartUtc, $dayEndUtc, $bufferMins, $excludeMeetingId, $googleAccountId);

        if (! empty($cfg['enable_conflict_detection'])) {
            foreach ($busyWindows as $bw) {
                if ($startUtc < $bw['end'] && $endUtc > $bw['start']) {
                    $reasons[] = 'Organizer has a conflicting ' . $bw['source'] . ' appointment during this slot.';
                    break;
                }
            }
        }

        $available = $reasons === [];
        $suggested = $available ? [] : $this->suggestAvailableSlots($dateLocal, $durationMinutes, $cfg, $busyWindows, $tz, $startLocal);

        return [
            'available'       => $available,
            'status_label'    => $available ? 'Available' : 'Not Available',
            'reasons'         => $reasons,
            'start_utc'       => $startUtc,
            'end_utc'         => $endUtc,
            'suggested_slots' => $suggested,
        ];
    }

    /**
     * Find the next available slot starting on/after the requested date.
     *
     * @return array<string, mixed>|null
     */
    public function findFirstAvailableSlot(int $tenantId, int $organizerId, string $startDateLocal, int $durationMinutes, string $timezone = 'Asia/Kolkata'): ?array
    {
        $cfg   = $this->getTenantSettings($tenantId);
        $tz    = new DateTimeZone($timezone ?: ($cfg['default_timezone'] ?: 'Asia/Kolkata'));
        $utcTz = new DateTimeZone('UTC');
        $workDays = array_map('intval', json_decode((string) ($cfg['working_days_json'] ?? '[1,2,3,4,5,6]'), true) ?: [1, 2, 3, 4, 5, 6]);

        for ($offset = 0; $offset <= 7; $offset++) {
            $d = (new DateTimeImmutable($startDateLocal, $tz))->modify('+' . $offset . ' days');
            if (! in_array((int) $d->format('w'), $workDays, true)) {
                continue;
            }
            $dateStr     = $d->format('Y-m-d');
            $dayStartUtc = (new DateTimeImmutable($dateStr . ' 00:00:00', $tz))->setTimezone($utcTz)->format('Y-m-d H:i:s');
            $dayEndUtc   = (new DateTimeImmutable($dateStr . ' 23:59:59', $tz))->setTimezone($utcTz)->format('Y-m-d H:i:s');
            $busy        = $this->collectBusyWindows($tenantId, $organizerId, $dayStartUtc, $dayEndUtc, (int) ($cfg['buffer_minutes'] ?? 15));
            $slots       = $this->suggestAvailableSlots($dateStr, $durationMinutes, $cfg, $busy, $tz, new DateTimeImmutable('now', $tz), 1);
            if ($slots !== []) {
                return $slots[0];
            }
        }

        return null;
    }

    private function collectBusyWindows(
        int $tenantId,
        int $organizerId,
        string $dayStartUtc,
        string $dayEndUtc,
        int $bufferMins,
        ?int $excludeMeetingId = null,
        ?int $googleAccountId = null
    ): array {
        $busy = [];
        $q    = $this->meetings
            ->where('tenant_id', $tenantId)
            ->where('organizer_id', $organizerId)
            ->whereNotIn('meeting_status', ['Cancelled', 'Completed', 'No Show'])
            ->where('start_datetime <=', $dayEndUtc)
            ->where('end_datetime >=', $dayStartUtc);
        if ($excludeMeetingId) {
            $q->where('id !=', $excludeMeetingId);
        }

        foreach ($q->findAll() as $m) {
            $s = date('Y-m-d H:i:s', strtotime((string) $m['start_datetime']) - ($bufferMins * 60));
            $e = date('Y-m-d H:i:s', strtotime((string) $m['end_datetime']) + ($bufferMins * 60));
            $busy[] = ['start' => $s, 'end' => $e, 'source' => 'CRM Meeting (' . $m['meeting_number'] . ')'];
        }

        // Google Calendar FreeBusy API if organizer has a connected Google account
        $acc = $this->oauth->resolveOrganizerAccount($tenantId, $organizerId, $googleAccountId);
        if ($acc && $acc['connection_status'] === 'connected') {
            try {
                $fb = $this->calendar->getFreeBusy($tenantId, (int) $acc['id'], (string) ($acc['calendar_id'] ?: 'primary'), $dayStartUtc, $dayEndUtc);
                foreach ($fb as $slot) {
                    $s = date('Y-m-d H:i:s', strtotime($slot['start']) - ($bufferMins * 60));
                    $e = date('Y-m-d H:i:s', strtotime($slot['end']) + ($bufferMins * 60));
                    $busy[] = ['start' => $s, 'end' => $e, 'source' => 'Google Calendar'];
                }
            } catch (\Throwable) {
                // Keep CRM local conflict protection active even if Google FreeBusy is temporarily unreachable
            }
        }

        return $busy;
    }

    private function suggestAvailableSlots(
        string $dateLocal,
        int $durationMinutes,
        array $cfg,
        array $busyWindows,
        DateTimeZone $tz,
        DateTimeImmutable $afterLocal,
        int $limit = 4
    ): array {
        $utcTz     = new DateTimeZone('UTC');
        $workStart = new DateTimeImmutable($dateLocal . ' ' . ($cfg['work_start_time'] ?? '09:30'), $tz);
        $workEnd   = new DateTimeImmutable($dateLocal . ' ' . ($cfg['work_end_time'] ?? '18:30'), $tz);
        $brkStart  = (string) ($cfg['break_start_time'] ?? '');
        $brkEnd    = (string) ($cfg['break_end_time'] ?? '');
        $step      = 30;
        $slots     = [];

        for ($cur = $workStart; $cur->modify("+{$durationMinutes} minutes") <= $workEnd; $cur = $cur->modify("+{$step} minutes")) {
            if ($cur < $afterLocal && $cur->format('Y-m-d') === $afterLocal->format('Y-m-d')) {
                continue;
            }
            $end = $cur->modify("+{$durationMinutes} minutes");
            $sHM = $cur->format('H:i');
            $eHM = $end->format('H:i');

            if ($brkStart !== '' && $brkEnd !== '' && $sHM < $brkEnd && $eHM > $brkStart) {
                continue;
            }

            $sUtc     = $cur->setTimezone($utcTz)->format('Y-m-d H:i:s');
            $eUtc     = $end->setTimezone($utcTz)->format('Y-m-d H:i:s');
            $conflict = false;
            foreach ($busyWindows as $bw) {
                if ($sUtc < $bw['end'] && $eUtc > $bw['start']) {
                    $conflict = true;
                    break;
                }
            }
            if (! $conflict) {
                $slots[] = [
                    'date'       => $dateLocal,
                    'start_time' => $sHM,
                    'end_time'   => $eHM,
                    'label'      => $cur->format('h:i A') . ' – ' . $end->format('h:i A'),
                ];
                if (count($slots) >= $limit) {
                    break;
                }
            }
        }

        return $slots;
    }
}
