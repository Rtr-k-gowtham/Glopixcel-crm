<?php

declare(strict_types=1);

namespace App\Services\Meetings;

use App\Models\Meetings\MeetingReminderModel;
use Config\Database;

class MeetingReminderService
{
    public function __construct(
        private readonly MeetingReminderModel $reminders = new MeetingReminderModel(),
        private readonly MeetingNotificationService $notifier = new MeetingNotificationService()
    ) {
    }

    /**
     * Generate deduplicated reminder schedule rows for a scheduled/rescheduled meeting.
     * Cancels obsolete pending reminders first.
     */
    public function syncRemindersForMeeting(array $meeting, array $channels = ['in_app'], array $reminderMinutes = [1440, 60, 15]): void
    {
        $meetingId = (int) $meeting['id'];
        $tenantId  = (int) ($meeting['tenant_id'] ?? 1);

        $this->cancelPendingReminders($meetingId);

        if (! in_array($meeting['meeting_status'] ?? '', ['Scheduled', 'Rescheduled', 'Pending Confirmation'], true)) {
            return;
        }

        $startTs = strtotime((string) $meeting['start_datetime']);
        if ($startTs === false) {
            return;
        }

        $nowTs = time();
        $recId = (int) ($meeting['assigned_user_id'] ?: $meeting['organizer_id'] ?: 0);

        foreach (array_unique(array_map('intval', $reminderMinutes)) as $mins) {
            if ($mins <= 0) {
                continue;
            }
            $schedTs = $startTs - ($mins * 60);
            if ($schedTs <= $nowTs - 300) {
                continue; // Already past expired window
            }

            foreach (array_unique($channels) as $ch) {
                $dedupe = sprintf('mtg_%d_%s_%d_%d', $meetingId, $ch, $mins, $startTs);
                $exists = $this->reminders->where('deduplication_key', $dedupe)->first();
                if ($exists) {
                    continue;
                }

                $this->reminders->insert([
                    'tenant_id'         => $tenantId,
                    'meeting_id'        => $meetingId,
                    'recipient_id'      => $recId ?: null,
                    'channel'           => $ch,
                    'reminder_minutes'  => $mins,
                    'scheduled_at'      => date('Y-m-d H:i:s', $schedTs),
                    'status'            => 'Pending',
                    'retry_count'       => 0,
                    'deduplication_key' => $dedupe,
                ]);
            }
        }
    }

    public function cancelPendingReminders(int $meetingId): void
    {
        $this->reminders
            ->where('meeting_id', $meetingId)
            ->where('status', 'Pending')
            ->set(['status' => 'Cancelled'])
            ->update();
    }

    /**
     * Cron batch processor with file lock to avoid parallel execution overlap.
     *
     * @return array{processed: int, sent: int, skipped: int, failed: int}
     */
    public function processDueReminders(int $batchSize = 50): array
    {
        $lockFile = WRITEPATH . 'cache/meeting_reminders.lock';
        if (! is_dir(dirname($lockFile))) {
            @mkdir(dirname($lockFile), 0775, true);
        }
        $fp = @fopen($lockFile, 'c+');
        if ($fp && ! @flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            return ['processed' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];
        }

        $stats = ['processed' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];
        try {
            $nowUtc = gmdate('Y-m-d H:i:s');
            $due    = $this->reminders
                ->where('status', 'Pending')
                ->where('scheduled_at <=', $nowUtc)
                ->orderBy('scheduled_at', 'ASC')
                ->findAll($batchSize);

            $db = Database::connect();
            foreach ($due as $rem) {
                $stats['processed']++;
                $meeting = $db->table('crm_meetings')->where('id', (int) $rem['meeting_id'])->where('deleted_at', null)->get()->getRowArray();

                if (! $meeting || in_array($meeting['meeting_status'], ['Cancelled', 'Completed', 'No Show'], true)) {
                    $this->reminders->update((int) $rem['id'], ['status' => 'Skipped', 'failure_reason' => 'Meeting no longer active.']);
                    $stats['skipped']++;
                    continue;
                }

                // Skip reminders whose meeting already started
                if (strtotime((string) $meeting['start_datetime']) < time() - 300) {
                    $this->reminders->update((int) $rem['id'], ['status' => 'Skipped', 'failure_reason' => 'Reminder expired after meeting start.']);
                    $stats['skipped']++;
                    continue;
                }

                $lead      = $db->table('leads')->where('id', (int) $meeting['lead_id'])->get()->getRowArray() ?: [];
                $organizer = $db->table('users')->where('id', (int) ($meeting['organizer_id'] ?: $meeting['assigned_user_id']))->get()->getRowArray() ?: [];

                $ok  = false;
                $err = null;
                try {
                    if ($rem['channel'] === 'in_app' && ! empty($rem['recipient_id'])) {
                        $this->notifier->notifyAssignedEmployee(
                            (int) $rem['recipient_id'],
                            $meeting,
                            $lead,
                            'Upcoming Meeting Reminder',
                            "{$meeting['meeting_title']} starts in {$rem['reminder_minutes']} mins."
                        );
                        $ok = true;
                    } elseif ($rem['channel'] === 'whatsapp') {
                        $r  = $this->notifier->sendWhatsAppNotification($meeting, $lead, $organizer, 'reminder');
                        $ok = ! empty($r['ok']);
                        $err = $r['message'] ?? null;
                    } elseif ($rem['channel'] === 'email') {
                        $r  = $this->notifier->sendEmailNotification($meeting, $lead, $organizer, 'reminder');
                        $ok = ! empty($r['ok']);
                        $err = $r['message'] ?? null;
                    }
                } catch (\Throwable $e) {
                    $ok  = false;
                    $err = $e->getMessage();
                }

                if ($ok) {
                    $this->reminders->update((int) $rem['id'], [
                        'status'  => 'Sent',
                        'sent_at' => gmdate('Y-m-d H:i:s'),
                    ]);
                    $stats['sent']++;
                } else {
                    $retries = (int) $rem['retry_count'] + 1;
                    $this->reminders->update((int) $rem['id'], [
                        'status'         => $retries >= 3 ? 'Failed' : 'Pending',
                        'retry_count'    => $retries,
                        'scheduled_at'   => gmdate('Y-m-d H:i:s', time() + (120 * $retries)),
                        'failure_reason' => mb_substr((string) ($err ?: 'Delivery error'), 0, 480),
                    ]);
                    $stats['failed']++;
                }
            }
        } finally {
            if ($fp) {
                @flock($fp, LOCK_UN);
                fclose($fp);
            }
        }

        return $stats;
    }
}
