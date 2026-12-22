<?php

declare(strict_types=1);

namespace App\Services\Meetings;

use RuntimeException;

class GoogleMeetService
{
    public function __construct(
        private readonly GoogleCalendarService $calendar = new GoogleCalendarService(),
        private readonly GoogleOAuthService $oauth = new GoogleOAuthService()
    ) {
    }

    /**
     * Create a Google Calendar event with a real Google Meet video conference.
     * Handles Pending -> bounded exponential backoff retries. Never generates fake URLs.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function createMeetEvent(int $tenantId, int $accountId, array $params): array
    {
        $acc = $this->oauth->resolveOrganizerAccount($tenantId, $params['organizer_id'] ?? null, $accountId);
        if (! $acc) {
            throw new RuntimeException('No active Google account connected. Connect Google OAuth or Workspace Service Account in Settings -> Integrations -> Google Meet.');
        }

        $calId = (string) ($params['calendar_id'] ?? $acc['calendar_id'] ?: 'primary');
        $params['calendar_id']           = $calId;
        $params['create_meet']           = true;
        $params['conference_request_id'] = (string) ($params['conference_request_id'] ?: bin2hex(random_bytes(16)));

        $result = $this->calendar->createEvent($tenantId, (int) $acc['id'], $params);

        // If conference creation is asynchronous (Pending), poll with bounded backoff
        if (($result['conference_status'] ?? 'Pending') === 'Pending' && empty($result['meet_link']) && ! empty($result['event_id'])) {
            $delaysMs = [400, 900, 1800];
            foreach ($delaysMs as $ms) {
                usleep($ms * 1000);
                $result = $this->calendar->getEvent($tenantId, (int) $acc['id'], $calId, (string) $result['event_id']);
                if (! empty($result['meet_link']) || ($result['conference_status'] ?? '') === 'Failure') {
                    break;
                }
            }
        }

        if (($result['conference_status'] ?? '') === 'Failure') {
            $result['conference_error'] = 'Google Calendar reported conference creation failure. Verify Google Meet is enabled for this organizer.';
        } elseif (! empty($result['meet_link'])) {
            $result['conference_status'] = 'Success';
        }

        return $result;
    }

    public function refreshMeetLink(int $tenantId, int $accountId, string $calendarId, string $eventId): array
    {
        return $this->calendar->getEvent($tenantId, $accountId, $calendarId, $eventId);
    }
}
