<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\LeadModel;
use App\Models\MeetingModel;
use App\Models\UserModel;
use App\Services\ActivityLogService;
use CodeIgniter\HTTP\ResponseInterface;

class Meetings extends BaseController
{
    public function index(): string
    {
        $leads = model(LeadModel::class)
            ->select('id, lead_code, company_name, contact_person')
            ->orderBy('id', 'DESC')
            ->findAll(200);

        return view('meetings/index', [
            'title'       => 'Meetings',
            'breadcrumbs' => [['label' => 'Meetings']],
            'leads'       => $leads,
            'users'       => model(UserModel::class)->getActiveAssignees(),
        ]);
    }

    public function listApi(): ResponseInterface
    {
        $filters = $this->request->getGet();
        $db      = db_connect();
        $builder = $db->table('meetings m')
            ->select('m.*, l.lead_code, l.company_name, l.contact_person, l.phone_number, u.full_name AS assigned_user_name')
            ->join('leads l', 'l.id = m.lead_id AND l.deleted_at IS NULL', 'inner')
            ->join('users u', 'u.id = m.assigned_user_id', 'left');

        if (! empty($filters['lead_id'])) {
            $builder->where('m.lead_id', (int) $filters['lead_id']);
        }
        if (! empty($filters['meeting_type'])) {
            $builder->where('m.meeting_type', (string) $filters['meeting_type']);
        }
        if (! empty($filters['status'])) {
            $builder->where('m.status', (string) $filters['status']);
        }
        if (! empty($filters['assigned_user_id'])) {
            $builder->where('m.assigned_user_id', (int) $filters['assigned_user_id']);
        }
        if (! empty($filters['start'])) {
            $builder->where('m.meeting_date >=', substr((string) $filters['start'], 0, 10));
        }
        if (! empty($filters['end'])) {
            $builder->where('m.meeting_date <=', substr((string) $filters['end'], 0, 10));
        }

        $rows = $builder
            ->orderBy('m.meeting_date', 'DESC')
            ->orderBy('m.meeting_time', 'ASC')
            ->get()
            ->getResultArray();

        if (($filters['format'] ?? '') === 'calendar') {
            $events = [];
            foreach ($rows as $r) {
                $color = match ($r['status']) {
                    'Completed' => '#16A34A',
                    'Cancelled' => '#94A3B8',
                    default     => '#9224CC',
                };
                $start = $r['meeting_date'] . (! empty($r['meeting_time']) ? 'T' . $r['meeting_time'] : '');
                $events[] = [
                    'id'              => (int) $r['id'],
                    'title'           => $r['company_name'] . ' (' . $r['meeting_type'] . ')',
                    'start'           => $start,
                    'backgroundColor' => $color,
                    'borderColor'     => $color,
                    'extendedProps'   => $r,
                ];
            }

            return $this->response->setJSON($events);
        }

        return crm_json_success('Meetings loaded.', $rows);
    }

    public function createApi(): ResponseInterface
    {
        $input = $this->getPayload();
        $rules = [
            'lead_id'      => 'required|integer|greater_than[0]',
            'meeting_type' => 'required|in_list[Online,Offline]',
            'meeting_date' => 'required|valid_date[Y-m-d]',
            'status'       => 'permit_empty|in_list[Scheduled,Completed,Cancelled]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        $leadId = (int) $input['lead_id'];
        $lead   = model(LeadModel::class)->find($leadId);
        if ($lead === null) {
            return crm_json_error('Selected Lead does not exist.', ['lead_id' => 'Invalid lead.'], 422);
        }

        if ($input['meeting_type'] === 'Online' && trim((string) ($input['meeting_link'] ?? '')) === '') {
            return crm_json_error('Meeting Link is required for Online meetings.', ['meeting_link' => 'Please provide a meeting link.'], 422);
        }
        if ($input['meeting_type'] === 'Offline' && trim((string) ($input['meeting_location'] ?? '')) === '') {
            return crm_json_error('Meeting Location is required for Offline meetings.', ['meeting_location' => 'Please provide a meeting location.'], 422);
        }

        $actorId = (int) auth('session')->id();
        $data    = [
            'lead_id'          => $leadId,
            'meeting_type'     => $input['meeting_type'],
            'meeting_date'     => $input['meeting_date'],
            'meeting_time'     => ! empty($input['meeting_time']) ? $input['meeting_time'] : null,
            'meeting_link'     => $input['meeting_type'] === 'Online' ? trim((string) $input['meeting_link']) : null,
            'meeting_location' => $input['meeting_type'] === 'Offline' ? trim((string) $input['meeting_location']) : null,
            'assigned_user_id' => ! empty($input['assigned_user_id']) ? (int) $input['assigned_user_id'] : ($lead['assigned_user_id'] ?? $actorId),
            'agenda'           => trim((string) ($input['agenda'] ?? '')) ?: null,
            'notes'            => trim((string) ($input['notes'] ?? '')) ?: null,
            'status'           => $input['status'] ?? 'Scheduled',
            'created_by'       => $actorId,
        ];

        $id = (int) model(MeetingModel::class)->insert($data, true);
        (new ActivityLogService())->log(
            'meetings',
            'created',
            "Scheduled {$data['meeting_type']} meeting for {$lead['lead_code']} on {$data['meeting_date']}",
            $leadId,
            $actorId
        );

        return crm_json_success('Meeting scheduled successfully.', model(MeetingModel::class)->find($id), 201);
    }

    public function updateApi(int $id): ResponseInterface
    {
        $mdl      = model(MeetingModel::class);
        $existing = $mdl->find($id);
        if ($existing === null) {
            return crm_json_error('Meeting not found.', [], 404);
        }

        $input = $this->getPayload();
        $rules = [
            'meeting_type' => 'permit_empty|in_list[Online,Offline]',
            'meeting_date' => 'permit_empty|valid_date[Y-m-d]',
            'status'       => 'permit_empty|in_list[Scheduled,Completed,Cancelled]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        $type = (string) ($input['meeting_type'] ?? $existing['meeting_type']);
        $update = [
            'meeting_type'     => $type,
            'meeting_date'     => $input['meeting_date'] ?? $existing['meeting_date'],
            'meeting_time'     => array_key_exists('meeting_time', $input) ? ($input['meeting_time'] ?: null) : $existing['meeting_time'],
            'meeting_link'     => $type === 'Online' ? (trim((string) ($input['meeting_link'] ?? $existing['meeting_link'])) ?: null) : null,
            'meeting_location' => $type === 'Offline' ? (trim((string) ($input['meeting_location'] ?? $existing['meeting_location'])) ?: null) : null,
            'assigned_user_id' => ! empty($input['assigned_user_id']) ? (int) $input['assigned_user_id'] : $existing['assigned_user_id'],
            'agenda'           => array_key_exists('agenda', $input) ? (trim((string) $input['agenda']) ?: null) : $existing['agenda'],
            'notes'            => array_key_exists('notes', $input) ? (trim((string) $input['notes']) ?: null) : $existing['notes'],
            'status'           => $input['status'] ?? $existing['status'],
        ];

        $mdl->update($id, $update);
        (new ActivityLogService())->log(
            'meetings',
            'updated',
            "Updated meeting #{$id} (status: {$update['status']})",
            (int) $existing['lead_id'],
            (int) auth('session')->id()
        );

        return crm_json_success('Meeting updated successfully.', $mdl->find($id));
    }

    private function getPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }
        $raw = $this->request->getRawInput();

        return is_array($raw) && $raw !== [] ? $raw : (array) $this->request->getPost();
    }
}
