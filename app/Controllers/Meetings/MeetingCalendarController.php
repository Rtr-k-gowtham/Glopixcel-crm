<?php

declare(strict_types=1);

namespace App\Controllers\Meetings;

use App\Models\LeadModel;
use App\Models\UserModel;
use App\Services\Meetings\GoogleOAuthService;
use App\Services\Meetings\MeetingAvailabilityService;
use App\Services\Meetings\MeetingService;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use DateTimeZone;

class MeetingCalendarController extends BaseMeetingsController
{
    public function __construct(
        private readonly MeetingService $meetings = new MeetingService(),
        private readonly MeetingAvailabilityService $availability = new MeetingAvailabilityService(),
        private readonly GoogleOAuthService $googleOAuth = new GoogleOAuthService()
    ) {
    }

    public function index(): string
    {
        $tid   = $this->tenantId();
        $leads = model(LeadModel::class)->select('id, lead_code, company_name, contact_person, phone_number, email, whatsapp_number, assigned_user_id')->orderBy('id', 'DESC')->findAll(200);

        return view('meetings/calendar', [
            'title'          => 'Meeting Calendar',
            'breadcrumbs'    => [['label' => 'Meetings', 'url' => '/meetings/dashboard'], ['label' => 'Calendar']],
            'leads'          => $leads,
            'users'          => model(UserModel::class)->getActiveAssignees(),
            'googleAccounts' => $this->googleOAuth->listTenantAccounts($tid),
            'settings'       => $this->availability->getTenantSettings($tid),
        ]);
    }

    public function eventsApi(): ResponseInterface
    {
        $filters = [
            'employee_id'    => $this->request->getGet('employee_id'),
            'meeting_status' => $this->request->getGet('meeting_status'),
            'date_from'      => $this->request->getGet('start') ? substr((string) $this->request->getGet('start'), 0, 10) : null,
            'date_to'        => $this->request->getGet('end') ? substr((string) $this->request->getGet('end'), 0, 10) : null,
            'limit'          => 300,
        ];

        $rows   = $this->meetings->listMeetings($this->tenantId(), $this->userId(), $this->canViewAll(), $this->canViewTeam(), $filters);
        $events = [];
        foreach ($rows as $r) {
            $color = match ($r['meeting_status']) {
                'Completed'            => '#16A34A',
                'Pending Confirmation', 'Draft' => '#D97706',
                'Cancelled'            => '#DC2626',
                'Rescheduled'          => '#9224CC',
                'No Show'              => '#64748B',
                default                => '#2563EB',
            };

            $tz    = new DateTimeZone((string) ($r['timezone'] ?: 'Asia/Kolkata'));
            $stLoc = (new DateTimeImmutable((string) $r['start_datetime'], new DateTimeZone('UTC')))->setTimezone($tz);
            $enLoc = (new DateTimeImmutable((string) $r['end_datetime'], new DateTimeZone('UTC')))->setTimezone($tz);

            $events[] = [
                'id'              => (int) $r['id'],
                'title'           => $r['meeting_title'] . ' (' . ($r['organizer_name'] ?: 'Team') . ')',
                'start'           => $stLoc->format('Y-m-d\TH:i:s'),
                'end'             => $enLoc->format('Y-m-d\TH:i:s'),
                'backgroundColor' => $color,
                'borderColor'     => $color,
                'extendedProps'   => $r,
            ];
        }

        return $this->response->setJSON($events);
    }
}
