<?php

declare(strict_types=1);

namespace App\Services\Meetings;

use App\Models\Meetings\CrmMeetingModel;
use App\Models\Meetings\GoogleAccountModel;
use App\Services\ActivityLogService;
use Config\Database;

class MeetingSyncService
{
    public function __construct(
        private readonly GoogleAccountModel $accounts = new GoogleAccountModel(),
        private readonly CrmMeetingModel $meetings = new CrmMeetingModel(),
        private readonly GoogleCalendarService $calendar = new GoogleCalendarService(),
        private readonly GoogleMeetService $meet = new GoogleMeetService(),
        private readonly MeetingReminderService $reminders = new MeetingReminderService(),
        private readonly ActivityLogService $activityLog = new ActivityLogService()
    ) {
    }

    /**
     * Sync only CRM-linked events back from Google Calendar using incremental syncToken.
     * Ignores unrelated personal calendar events.
     *
     * @return array{accounts: int, updated_meetings: int, errors: int}
     */
    public function syncConnectedAccounts(?int $tenantId = null): array
    {
        $q = $this->accounts->where('connection_status', 'connected');
        if ($tenantId !== null) {
            $q->where('tenant_id', $tenantId);
        }
        $accounts = $q->findAll();
        $stats    = ['accounts' => count($accounts), 'updated_meetings' => 0, 'errors' => 0];
        $db       = Database::connect();

        foreach ($accounts as $acc) {
            $tid   = (int) $acc['tenant_id'];
            $accId = (int) $acc['id'];
            $calId = (string) ($acc['calendar_id'] ?: 'primary');

            try {
                $changes = $this->calendar->listIncrementalChanges($tid, $accId, $calId, $acc['sync_token'] ?? null);
                foreach ($changes['events'] as $ev) {
                    $eventId = (string) ($ev['event_id'] ?? '');
                    if ($eventId === '') {
                        continue;
                    }

                    // Only synchronize CRM-linked events! Never import unrelated personal events.
                    $meeting = $this->meetings->where('tenant_id', $tid)->where('google_event_id', $eventId)->first();
                    if (! $meeting) {
                        continue;
                    }

                    $upd = ['sync_status' => 'Synced'];
                    if (($ev['status'] ?? '') === 'cancelled' && $meeting['meeting_status'] !== 'Cancelled') {
                        $upd['meeting_status']      = 'Cancelled';
                        $upd['cancellation_reason'] = 'Cancelled from Google Calendar';
                        $this->reminders->cancelPendingReminders((int) $meeting['id']);
                    } elseif (! empty($ev['start_utc']) && ! empty($ev['end_utc']) && $ev['start_utc'] !== $meeting['start_datetime']) {
                        $upd['start_datetime'] = $ev['start_utc'];
                        $upd['end_datetime']   = $ev['end_utc'];
                        if ($meeting['meeting_status'] === 'Scheduled') {
                            $upd['meeting_status'] = 'Rescheduled';
                        }
                    }

                    if (! empty($ev['meet_link']) && empty($meeting['google_meet_link'])) {
                        $upd['google_meet_link']     = $ev['meet_link'];
                        $upd['google_conference_id'] = $ev['conference_id'] ?? null;
                        $upd['conference_status']    = 'Success';
                    }

                    $this->meetings->update((int) $meeting['id'], $upd);

                    // Update participant RSVP statuses
                    foreach (($ev['attendees'] ?? []) as $att) {
                        $email = trim((string) ($att['email'] ?? ''));
                        if ($email !== '') {
                            $db->table('crm_meeting_participants')
                                ->where('meeting_id', (int) $meeting['id'])
                                ->where('email', $email)
                                ->update(['response_status' => (string) ($att['response_status'] ?? 'needsAction')]);
                        }
                    }

                    if (isset($upd['start_datetime'])) {
                        $fresh = $this->meetings->find((int) $meeting['id']);
                        $this->reminders->syncRemindersForMeeting($fresh, ['in_app']);
                    }
                    $stats['updated_meetings']++;
                }

                $this->accounts->update($accId, [
                    'sync_token'   => $changes['next_sync_token'] ?? ($acc['sync_token'] ?? null),
                    'last_sync_at' => date('Y-m-d H:i:s'),
                    'last_error'   => null,
                ]);
                $db->table('crm_meeting_settings')->where('tenant_id', $tid)->update(['last_sync_at' => date('Y-m-d H:i:s')]);
            } catch (\Throwable $e) {
                $stats['errors']++;
                $this->accounts->update($accId, ['last_error' => mb_substr($e->getMessage(), 0, 480)]);
            }
        }

        return $stats;
    }

    /**
     * Retry conferences stuck in Pending status or failed calendar syncs.
     *
     * @return array{checked: int, resolved: int, failed: int}
     */
    public function retryPendingConferences(): array
    {
        $pending = $this->meetings
            ->whereIn('conference_status', ['Pending', 'Failure'])
            ->where('google_event_id !=', null)
            ->where('google_account_id !=', null)
            ->whereNotIn('meeting_status', ['Cancelled', 'Completed'])
            ->findAll(30);

        $stats = ['checked' => count($pending), 'resolved' => 0, 'failed' => 0];
        foreach ($pending as $m) {
            try {
                $ev = $this->meet->refreshMeetLink((int) $m['tenant_id'], (int) $m['google_account_id'], (string) ($m['google_calendar_id'] ?: 'primary'), (string) $m['google_event_id']);
                if (! empty($ev['meet_link'])) {
                    $this->meetings->update((int) $m['id'], [
                        'google_meet_link'     => $ev['meet_link'],
                        'google_conference_id' => $ev['conference_id'] ?? null,
                        'conference_status'    => 'Success',
                        'conference_error'     => null,
                        'meeting_status'       => $m['meeting_status'] === 'Pending Confirmation' ? 'Scheduled' : $m['meeting_status'],
                        'sync_status'          => 'Synced',
                    ]);
                    $stats['resolved']++;
                }
            } catch (\Throwable $e) {
                $stats['failed']++;
                $this->meetings->update((int) $m['id'], [
                    'conference_error' => mb_substr($e->getMessage(), 0, 480),
                ]);
            }
        }

        return $stats;
    }

    public function handlePushWebhook(string $channelId, string $token): array
    {
        $db = Database::connect();
        $ch = $db->table('crm_google_calendar_channels')
            ->where('channel_id', $channelId)
            ->where('webhook_token', $token)
            ->where('status', 'active')
            ->get()
            ->getRowArray();

        if (! $ch) {
            return ['ok' => false, 'message' => 'Unknown or inactive watch channel.'];
        }

        $res = $this->syncConnectedAccounts((int) $ch['tenant_id']);
        return ['ok' => true, 'sync' => $res];
    }
}
