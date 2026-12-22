<?php

declare(strict_types=1);

namespace App\Controllers\Meetings;

use App\Controllers\Meetings as LegacyMeetingsController;
use App\Models\LeadModel;
use App\Models\UserModel;
use App\Services\Meetings\GoogleOAuthService;
use App\Services\Meetings\MeetingAvailabilityService;
use App\Services\Meetings\MeetingNotificationService;
use App\Services\Meetings\MeetingService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class MeetingsController extends BaseMeetingsController
{
    public function __construct(
        private readonly MeetingService $meetings = new MeetingService(),
        private readonly MeetingAvailabilityService $availability = new MeetingAvailabilityService(),
        private readonly MeetingNotificationService $notifier = new MeetingNotificationService(),
        private readonly GoogleOAuthService $googleOAuth = new GoogleOAuthService()
    ) {
    }

    public function dashboard(): string
    {
        $tid    = $this->tenantId();
        $filters = [
            'employee_id' => $this->request->getGet('employee_id'),
            'date_from'   => $this->request->getGet('date_from'),
            'date_to'     => $this->request->getGet('date_to'),
        ];
        $dash  = $this->meetings->getDashboardStats($tid, $this->userId(), $this->canViewAll(), $filters);
        $leads = model(LeadModel::class)->select('id, lead_code, company_name, contact_person, phone_number, email, assigned_user_id')->orderBy('id', 'DESC')->findAll(200);

        return view('meetings/dashboard', [
            'title'          => 'Meeting Dashboard',
            'breadcrumbs'    => [['label' => 'Meetings'], ['label' => 'Dashboard']],
            'dash'           => $dash,
            'filters'        => $filters,
            'leads'          => $leads,
            'users'          => model(UserModel::class)->getActiveAssignees(),
            'googleAccounts' => $this->googleOAuth->listTenantAccounts($tid),
            'settings'       => $this->availability->getTenantSettings($tid),
        ]);
    }

    public function index(): string
    {
        $tid   = $this->tenantId();
        $scope = (string) ($this->request->getGet('scope') ?: 'all');
        $filters = [
            'scope'          => $scope,
            'search'         => $this->request->getGet('search'),
            'employee_id'    => $this->request->getGet('employee_id'),
            'meeting_type'   => $this->request->getGet('meeting_type'),
            'meeting_status' => $this->request->getGet('meeting_status'),
            'lead_source'    => $this->request->getGet('lead_source'),
            'date_from'      => $this->request->getGet('date_from'),
            'date_to'        => $this->request->getGet('date_to'),
        ];

        $rows  = $this->meetings->listMeetings($tid, $this->userId(), $this->canViewAll(), $this->canViewTeam(), $filters);
        $leads = model(LeadModel::class)->select('id, lead_code, company_name, contact_person, phone_number, email, whatsapp_number, external_provider, assigned_user_id')->orderBy('id', 'DESC')->findAll(200);

        $scopeTitles = [
            'all'       => 'All Meetings',
            'mine'      => 'My Meetings',
            'today'     => "Today's Meetings",
            'upcoming'  => 'Upcoming Meetings',
            'completed' => 'Completed Meetings',
            'cancelled' => 'Cancelled Meetings',
        ];

        return view('meetings/list', [
            'title'          => $scopeTitles[$scope] ?? 'All Meetings',
            'breadcrumbs'    => [['label' => 'Meetings', 'url' => '/meetings/dashboard'], ['label' => $scopeTitles[$scope] ?? 'All Meetings']],
            'scope'          => $scope,
            'filters'        => $filters,
            'meetings'       => $rows,
            'leads'          => $leads,
            'users'          => model(UserModel::class)->getActiveAssignees(),
            'googleAccounts' => $this->googleOAuth->listTenantAccounts($tid),
            'settings'       => $this->availability->getTenantSettings($tid),
        ]);
    }

    public function show(int $id): string|RedirectResponse
    {
        $detail = $this->meetings->getMeetingDetail($this->tenantId(), $id);
        if (! $detail) {
            return redirect()->to('/meetings/list')->with('error', 'Meeting not found.');
        }

        return view('meetings/show', [
            'title'       => $detail['meeting_number'] . ' — ' . $detail['meeting_title'],
            'breadcrumbs' => [['label' => 'Meetings', 'url' => '/meetings/dashboard'], ['label' => $detail['meeting_number']]],
            'm'           => $detail,
            'users'       => model(UserModel::class)->getActiveAssignees(),
        ]);
    }

    public function listApi(): ResponseInterface
    {
        $filters = $this->request->getGet();
        // Keep legacy FullCalendar format support when called without scope on /api/meetings?format=calendar
        if (($filters['format'] ?? '') === 'calendar' && empty($filters['v2'])) {
            $rows = $this->meetings->listMeetings($this->tenantId(), $this->userId(), $this->canViewAll(), $this->canViewTeam(), $filters);
            $events = [];
            foreach ($rows as $r) {
                $color = match ($r['meeting_status']) {
                    'Completed' => '#16A34A',
                    'Cancelled' => '#DC2626',
                    'Rescheduled' => '#9224CC',
                    'No Show'   => '#64748B',
                    default     => '#2563EB',
                };
                $events[] = [
                    'id'              => (int) $r['id'],
                    'title'           => $r['meeting_title'],
                    'start'           => str_replace(' ', 'T', (string) $r['start_datetime']) . 'Z',
                    'end'             => str_replace(' ', 'T', (string) $r['end_datetime']) . 'Z',
                    'backgroundColor' => $color,
                    'borderColor'     => $color,
                    'extendedProps'   => $r,
                ];
            }
            return $this->response->setJSON($events);
        }

        $rows = $this->meetings->listMeetings($this->tenantId(), $this->userId(), $this->canViewAll(), $this->canViewTeam(), $filters);
        return crm_json_success('Meetings loaded.', $rows);
    }

    public function createApi(): ResponseInterface
    {
        $payload = $this->getPayload();

        // Backward compatibility for simple Online/Offline legacy modal or feature tests without Google Meet scheduling fields
        $isLegacySimple = isset($payload['meeting_type'])
            && in_array((string) $payload['meeting_type'], ['Online', 'Offline'], true)
            && empty($payload['meeting_mode'])
            && empty($payload['start_time'])
            && empty($payload['duration_minutes']);

        if ($isLegacySimple) {
            $legacy = new LegacyMeetingsController();
            $legacy->initController($this->request, $this->response, $this->logger);
            return $legacy->createApi();
        }

        $res = $this->meetings->scheduleMeeting($this->tenantId(), $payload, $this->userId());
        if (! $res['ok']) {
            return crm_json_error(
                (string) ($res['message'] ?? 'Unable to schedule meeting.'),
                $res['errors'] ?? ['suggested_slots' => $res['suggested_slots'] ?? [], 'conflict' => $res['conflict'] ?? false, 'google_auth_error' => $res['google_auth_error'] ?? false],
                422
            );
        }

        return crm_json_success('Meeting scheduled successfully.', $res['meeting'], 201);
    }

    public function showApi(int $id): ResponseInterface
    {
        $detail = $this->meetings->getMeetingDetail($this->tenantId(), $id);
        return $detail ? crm_json_success('Meeting loaded.', $detail) : crm_json_error('Meeting not found.', [], 404);
    }

    public function updateApi(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res     = $this->meetings->updateOutcomeAndFollowUp($this->tenantId(), $id, $payload, $this->userId());
        return $res['ok'] ? crm_json_success('Meeting updated.', $res['meeting']) : crm_json_error($res['message'] ?? 'Update failed.', [], 422);
    }

    public function rescheduleApi(int $id): ResponseInterface
    {
        $res = $this->meetings->rescheduleMeeting($this->tenantId(), $id, $this->getPayload(), $this->userId());
        if (! $res['ok']) {
            return crm_json_error((string) ($res['message'] ?? 'Reschedule failed.'), ['suggested_slots' => $res['suggested_slots'] ?? []], 422);
        }
        return crm_json_success('Meeting rescheduled successfully.', $res['meeting']);
    }

    public function cancelApi(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $reason  = trim((string) ($payload['reason'] ?? $payload['cancellation_reason'] ?? ''));
        $res     = $this->meetings->cancelMeeting($this->tenantId(), $id, $reason, $this->userId(), $payload);
        return $res['ok'] ? crm_json_success('Meeting cancelled.', $res['meeting']) : crm_json_error($res['message'] ?? 'Cancel failed.', [], 422);
    }

    public function completeApi(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $payload['meeting_status'] = $payload['meeting_status'] ?? 'Completed';
        $res = $this->meetings->updateOutcomeAndFollowUp($this->tenantId(), $id, $payload, $this->userId());
        return $res['ok'] ? crm_json_success('Meeting outcome recorded.', $res['meeting']) : crm_json_error($res['message'] ?? 'Update failed.', [], 422);
    }

    public function sendWhatsAppApi(int $id): ResponseInterface
    {
        $meeting = $this->meetings->getMeetingDetail($this->tenantId(), $id);
        if (! $meeting) {
            return crm_json_error('Meeting not found.', [], 404);
        }
        $db        = Database::connect();
        $lead      = $db->table('leads')->where('id', (int) $meeting['lead_id'])->get()->getRowArray() ?: [];
        $organizer = $db->table('users')->where('id', (int) ($meeting['organizer_id'] ?: $this->userId()))->get()->getRowArray() ?: [];
        $payload   = $this->getPayload();
        $tpl       = (string) ($payload['template'] ?? 'confirmation');

        $res = $this->notifier->sendWhatsAppNotification($meeting, $lead, $organizer, $tpl, $payload['mobile'] ?? null, true);
        return $res['ok'] ? crm_json_success('WhatsApp notification dispatched.', $res) : crm_json_error($res['message'] ?? 'WhatsApp send failed.', $res, 422);
    }

    public function sendEmailApi(int $id): ResponseInterface
    {
        $meeting = $this->meetings->getMeetingDetail($this->tenantId(), $id);
        if (! $meeting) {
            return crm_json_error('Meeting not found.', [], 404);
        }
        $db        = Database::connect();
        $lead      = $db->table('leads')->where('id', (int) $meeting['lead_id'])->get()->getRowArray() ?: [];
        $organizer = $db->table('users')->where('id', (int) ($meeting['organizer_id'] ?: $this->userId()))->get()->getRowArray() ?: [];
        $payload   = $this->getPayload();
        $res       = $this->notifier->sendEmailNotification($meeting, $lead, $organizer, (string) ($payload['event'] ?? 'confirmation'), $payload['email'] ?? null);

        return $res['ok'] ? crm_json_success('Email notification sent.', $res) : crm_json_error($res['message'] ?? 'Email send failed.', $res, 422);
    }

    public function createFollowUpApi(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res     = $this->meetings->updateOutcomeAndFollowUp($this->tenantId(), $id, $payload, $this->userId());
        return $res['ok'] ? crm_json_success('Follow-up scheduled from meeting.', $res['meeting']) : crm_json_error($res['message'] ?? 'Failed.', [], 422);
    }

    public function retryNotificationApi(int $logId): ResponseInterface
    {
        $res = $this->notifier->retryNotificationLog($this->tenantId(), $logId);
        return $res['ok'] ? crm_json_success('Notification retried.', $res) : crm_json_error($res['message'] ?? 'Retry failed.', $res, 422);
    }

    public function leadMeetingsApi(int $leadId): ResponseInterface
    {
        $rows = $this->meetings->listMeetings($this->tenantId(), $this->userId(), true, true, ['lead_id' => $leadId]);
        return crm_json_success('Lead meetings loaded.', $rows);
    }

    public function availabilityApi(): ResponseInterface
    {
        $organizerId = (int) ($this->request->getGet('organizer_id') ?: $this->userId());
        $date        = trim((string) ($this->request->getGet('date') ?: date('Y-m-d')));
        $time        = substr(trim((string) ($this->request->getGet('time') ?: '10:00')), 0, 5);
        $duration    = max(5, (int) ($this->request->getGet('duration') ?: 30));
        $tz          = trim((string) ($this->request->getGet('timezone') ?: 'Asia/Kolkata'));
        $excludeId   = $this->request->getGet('exclude_id') ? (int) $this->request->getGet('exclude_id') : null;

        try {
            $res = $this->availability->checkAvailability($this->tenantId(), $organizerId, $date, $time, $duration, $tz, $excludeId);
            return crm_json_success($res['status_label'], $res);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function dashboardApi(): ResponseInterface
    {
        $data = $this->meetings->getDashboardStats($this->tenantId(), $this->userId(), $this->canViewAll(), $this->request->getGet());
        return crm_json_success('Meeting dashboard stats loaded.', $data);
    }

    public function exportCsv(): ResponseInterface
    {
        $rows = $this->meetings->listMeetings($this->tenantId(), $this->userId(), $this->canViewAll(), $this->canViewTeam(), $this->request->getGet());
        $fh   = fopen('php://temp', 'r+');
        fputcsv($fh, ['Meeting #', 'Lead Code', 'Company', 'Client', 'Title', 'Type', 'Mode', 'Start (UTC)', 'Duration (m)', 'Organizer', 'Status', 'Outcome', 'Google Meet Link']);
        foreach ($rows as $r) {
            fputcsv($fh, [
                crm_safe_cell($r['meeting_number']),
                crm_safe_cell($r['lead_code']),
                crm_safe_cell($r['company_name']),
                crm_safe_cell($r['contact_person'] ?? ''),
                crm_safe_cell($r['meeting_title']),
                crm_safe_cell($r['meeting_type']),
                crm_safe_cell($r['meeting_mode']),
                $r['start_datetime'],
                $r['duration_minutes'],
                crm_safe_cell($r['organizer_name'] ?? ''),
                crm_safe_cell($r['meeting_status']),
                crm_safe_cell($r['meeting_outcome'] ?? ''),
                $r['google_meet_link'] ?? ($r['meeting_location'] ?? ''),
            ]);
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="crm-meetings-' . date('Ymd-His') . '.csv"')
            ->setBody((string) $csv);
    }
}
