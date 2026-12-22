<?php

declare(strict_types=1);

namespace App\Services\Meetings;

use Config\Integrations as IntegrationsConfig;
use DateTimeImmutable;
use DateTimeZone;
use Google\Service\Calendar;
use Google\Service\Calendar\Channel;
use Google\Service\Calendar\ConferenceData;
use Google\Service\Calendar\ConferenceSolutionKey;
use Google\Service\Calendar\CreateConferenceRequest;
use Google\Service\Calendar\Event;
use Google\Service\Calendar\EventAttendee;
use Google\Service\Calendar\EventDateTime;
use Google\Service\Calendar\FreeBusyRequest;
use Google\Service\Calendar\FreeBusyRequestItem;
use RuntimeException;

class GoogleCalendarService
{
    public function __construct(
        private readonly GoogleOAuthService $oauth = new GoogleOAuthService()
    ) {
    }

    /**
     * Create a Google Calendar event (optionally with real Google Meet conferenceDataVersion=1).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createEvent(int $tenantId, int $accountId, array $payload): array
    {
        $client   = $this->oauth->getAuthenticatedClient($accountId, $tenantId);
        $service  = new Calendar($client);
        $calId    = (string) ($payload['calendar_id'] ?? 'primary');
        $tz       = (string) ($payload['timezone'] ?? 'Asia/Kolkata');
        $startIso = $this->toIso((string) $payload['start_datetime'], $tz);
        $endIso   = $this->toIso((string) $payload['end_datetime'], $tz);

        $event = new Event();
        $event->setSummary((string) $payload['summary']);
        $event->setDescription((string) ($payload['description'] ?? ''));

        $start = new EventDateTime();
        $start->setDateTime($startIso);
        $start->setTimeZone($tz);
        $event->setStart($start);

        $end = new EventDateTime();
        $end->setDateTime($endIso);
        $end->setTimeZone($tz);
        $event->setEnd($end);

        if (! empty($payload['location'])) {
            $event->setLocation((string) $payload['location']);
        }

        $attendees = [];
        foreach ((array) ($payload['attendees'] ?? []) as $att) {
            $email = trim((string) ($att['email'] ?? ''));
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $ea = new EventAttendee();
                $ea->setEmail($email);
                if (! empty($att['displayName'])) {
                    $ea->setDisplayName((string) $att['displayName']);
                }
                $attendees[] = $ea;
            }
        }
        if ($attendees !== []) {
            $event->setAttendees($attendees);
        }

        $withMeet = ! empty($payload['create_meet']);
        if ($withMeet) {
            $reqKey = new ConferenceSolutionKey();
            $reqKey->setType('hangoutsMeet');
            $confReq = new CreateConferenceRequest();
            $confReq->setRequestId((string) ($payload['conference_request_id'] ?: bin2hex(random_bytes(16))));
            $confReq->setConferenceSolutionKey($reqKey);
            $confData = new ConferenceData();
            $confData->setCreateRequest($confReq);
            $event->setConferenceData($confData);
        }

        $sendUpdates = (string) ($payload['send_updates'] ?? 'none');
        if ($attendees === []) {
            $sendUpdates = 'none';
        }

        $params = [
            'conferenceDataVersion' => $withMeet ? 1 : 0,
            'sendUpdates'           => $sendUpdates,
        ];

        $created = $service->events->insert($calId, $event, $params);
        return $this->normalizeEvent($created);
    }

    public function getEvent(int $tenantId, int $accountId, string $calendarId, string $eventId): array
    {
        $client  = $this->oauth->getAuthenticatedClient($accountId, $tenantId);
        $service = new Calendar($client);
        $event   = $service->events->get($calendarId ?: 'primary', $eventId);

        return $this->normalizeEvent($event);
    }

    public function updateEvent(int $tenantId, int $accountId, string $calendarId, string $eventId, array $payload): array
    {
        $client  = $this->oauth->getAuthenticatedClient($accountId, $tenantId);
        $service = new Calendar($client);
        $calId   = $calendarId ?: 'primary';
        $event   = $service->events->get($calId, $eventId);
        $tz      = (string) ($payload['timezone'] ?? 'Asia/Kolkata');

        if (! empty($payload['summary'])) {
            $event->setSummary((string) $payload['summary']);
        }
        if (array_key_exists('description', $payload)) {
            $event->setDescription((string) $payload['description']);
        }
        if (! empty($payload['start_datetime']) && ! empty($payload['end_datetime'])) {
            $start = new EventDateTime();
            $start->setDateTime($this->toIso((string) $payload['start_datetime'], $tz));
            $start->setTimeZone($tz);
            $event->setStart($start);

            $end = new EventDateTime();
            $end->setDateTime($this->toIso((string) $payload['end_datetime'], $tz));
            $end->setTimeZone($tz);
            $event->setEnd($end);
        }
        if (! empty($payload['attendees'])) {
            $attendees = [];
            foreach ((array) $payload['attendees'] as $att) {
                $email = trim((string) ($att['email'] ?? ''));
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $ea = new EventAttendee();
                    $ea->setEmail($email);
                    if (! empty($att['displayName'])) {
                        $ea->setDisplayName((string) $att['displayName']);
                    }
                    $attendees[] = $ea;
                }
            }
            if ($attendees !== []) {
                $event->setAttendees($attendees);
            }
        }

        $sendUpdates = (string) ($payload['send_updates'] ?? 'all');
        $updated     = $service->events->update($calId, $eventId, $event, [
            'conferenceDataVersion' => 1,
            'sendUpdates'           => $sendUpdates,
        ]);

        return $this->normalizeEvent($updated);
    }

    public function cancelEvent(int $tenantId, int $accountId, string $calendarId, string $eventId, string $sendUpdates = 'all'): void
    {
        $client  = $this->oauth->getAuthenticatedClient($accountId, $tenantId);
        $service = new Calendar($client);
        $service->events->delete($calendarId ?: 'primary', $eventId, [
            'sendUpdates' => $sendUpdates,
        ]);
    }

    /**
     * Query Google Calendar FreeBusy busy windows in UTC ISO strings.
     *
     * @return list<array{start: string, end: string}>
     */
    public function getFreeBusy(int $tenantId, int $accountId, string $calendarId, string $startUtc, string $endUtc): array
    {
        $client  = $this->oauth->getAuthenticatedClient($accountId, $tenantId);
        $service = new Calendar($client);
        $calId   = $calendarId ?: 'primary';

        $req = new FreeBusyRequest();
        $req->setTimeMin((new DateTimeImmutable($startUtc, new DateTimeZone('UTC')))->format(DateTimeImmutable::RFC3339));
        $req->setTimeMax((new DateTimeImmutable($endUtc, new DateTimeZone('UTC')))->format(DateTimeImmutable::RFC3339));
        $item = new FreeBusyRequestItem();
        $item->setId($calId);
        $req->setItems([$item]);

        $resp  = $service->freebusy->query($req);
        $cals  = $resp->getCalendars();
        $busy  = [];
        if (isset($cals[$calId])) {
            foreach ((array) $cals[$calId]->getBusy() as $slot) {
                $busy[] = [
                    'start' => (new DateTimeImmutable((string) $slot->getStart()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                    'end'   => (new DateTimeImmutable((string) $slot->getEnd()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
                ];
            }
        }

        return $busy;
    }

    /**
     * Watch Google Calendar changes via webhook push channel.
     *
     * @return array<string, mixed>
     */
    public function watchCalendar(int $tenantId, int $accountId, string $calendarId, string $channelId, string $webhookToken): array
    {
        $cfg     = config(IntegrationsConfig::class);
        $client  = $this->oauth->getAuthenticatedClient($accountId, $tenantId);
        $service = new Calendar($client);

        $channel = new Channel();
        $channel->setId($channelId);
        $channel->setType('web_hook');
        $channel->setAddress($cfg->googleCalendarWebhookUrl);
        $channel->setToken($webhookToken);

        $res = $service->events->watch($calendarId ?: 'primary', $channel);
        return [
            'channel_id'  => (string) $res->getId(),
            'resource_id' => (string) $res->getResourceId(),
            'expiration'  => $res->getExpiration() ? date('Y-m-d H:i:s', (int) floor(((int) $res->getExpiration()) / 1000)) : null,
        ];
    }

    /**
     * Incremental sync of Google Calendar events using syncToken.
     *
     * @return array{events: list<array<string, mixed>>, next_sync_token: ?string}
     */
    public function listIncrementalChanges(int $tenantId, int $accountId, string $calendarId, ?string $syncToken = null): array
    {
        $client  = $this->oauth->getAuthenticatedClient($accountId, $tenantId);
        $service = new Calendar($client);
        $calId   = $calendarId ?: 'primary';

        $params = ['singleEvents' => true, 'showDeleted' => true];
        if ($syncToken) {
            $params['syncToken'] = $syncToken;
        } else {
            $params['timeMin'] = (new DateTimeImmutable('-1 day', new DateTimeZone('UTC')))->format(DateTimeImmutable::RFC3339);
        }

        $events = [];
        try {
            $list = $service->events->listEvents($calId, $params);
        } catch (\Google\Service\Exception $ex) {
            if ((int) $ex->getCode() === 410 && $syncToken) {
                unset($params['syncToken']);
                $params['timeMin'] = (new DateTimeImmutable('-1 day', new DateTimeZone('UTC')))->format(DateTimeImmutable::RFC3339);
                $list = $service->events->listEvents($calId, $params);
            } else {
                throw new RuntimeException($ex->getMessage(), (int) $ex->getCode(), $ex);
            }
        }

        foreach ($list->getItems() as $ev) {
            $events[] = $this->normalizeEvent($ev);
        }

        return [
            'events'          => $events,
            'next_sync_token' => $list->getNextSyncToken(),
        ];
    }

    private function toIso(string $utcDatetime, string $localTz): string
    {
        $dt = new DateTimeImmutable($utcDatetime, new DateTimeZone('UTC'));
        return $dt->setTimezone(new DateTimeZone($localTz))->format(DateTimeImmutable::RFC3339);
    }

    private function normalizeEvent(Event $ev): array
    {
        $conf      = $ev->getConferenceData();
        $meetLink  = (string) ($ev->getHangoutLink() ?? '');
        $confId    = $conf ? (string) ($conf->getConferenceId() ?? '') : '';
        $confState = 'Pending';

        if ($conf) {
            $createReq = $conf->getCreateRequest();
            $reqStatus = $createReq ? $createReq->getStatus() : null;
            $statusCode = $reqStatus ? strtolower((string) $reqStatus->getStatusCode()) : '';
            if ($statusCode === 'success') {
                $confState = 'Success';
            } elseif ($statusCode === 'failure') {
                $confState = 'Failure';
            }
            foreach ((array) $conf->getEntryPoints() as $ep) {
                if ((string) $ep->getEntryPointType() === 'video' && ! empty($ep->getUri())) {
                    $meetLink  = (string) $ep->getUri();
                    $confState = 'Success';
                    break;
                }
            }
        }

        if ($meetLink !== '' && $confState === 'Pending') {
            $confState = 'Success';
        }

        $attendees = [];
        foreach ((array) $ev->getAttendees() as $att) {
            $attendees[] = [
                'email'           => (string) $att->getEmail(),
                'response_status' => (string) ($att->getResponseStatus() ?: 'needsAction'),
            ];
        }

        $startRaw = $ev->getStart() ? ($ev->getStart()->getDateTime() ?: $ev->getStart()->getDate()) : null;
        $endRaw   = $ev->getEnd() ? ($ev->getEnd()->getDateTime() ?: $ev->getEnd()->getDate()) : null;

        return [
            'event_id'          => (string) $ev->getId(),
            'html_link'         => (string) ($ev->getHtmlLink() ?? ''),
            'meet_link'         => $meetLink !== '' ? $meetLink : null,
            'conference_id'     => $confId !== '' ? $confId : null,
            'conference_status' => $confState,
            'organizer_email'   => $ev->getOrganizer() ? (string) ($ev->getOrganizer()->getEmail() ?? '') : '',
            'status'            => (string) ($ev->getStatus() ?? 'confirmed'),
            'summary'           => (string) ($ev->getSummary() ?? ''),
            'start_utc'         => $startRaw ? (new DateTimeImmutable((string) $startRaw))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null,
            'end_utc'           => $endRaw ? (new DateTimeImmutable((string) $endRaw))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null,
            'attendees'         => $attendees,
        ];
    }
}
