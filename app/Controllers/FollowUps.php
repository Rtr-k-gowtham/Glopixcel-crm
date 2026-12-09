<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\LeadModel;
use App\Models\UserModel;
use App\Services\FollowUpService;
use CodeIgniter\HTTP\ResponseInterface;

class FollowUps extends BaseController
{
    private FollowUpService $followUpService;

    public function __construct()
    {
        $this->followUpService = new FollowUpService();
    }

    public function index(): string
    {
        $counters = $this->followUpService->getCounters();
        $leads    = model(LeadModel::class)
            ->select('id, lead_code, company_name, phone_number')
            ->orderBy('id', 'DESC')
            ->findAll(200);

        return view('followups/index', [
            'title'       => 'Follow-ups',
            'breadcrumbs' => [['label' => 'Follow-ups']],
            'counters'    => $counters,
            'leads'       => $leads,
            'users'       => model(UserModel::class)->getActiveAssignees(),
        ]);
    }

    public function listApi(): ResponseInterface
    {
        $filters = $this->request->getGet();
        $rows    = $this->followUpService->listFollowUps($filters);

        if (($filters['format'] ?? '') === 'calendar') {
            $events = [];
            foreach ($rows as $r) {
                $color = '#2563EB';
                if ($r['status'] === 'Completed') {
                    $color = '#16A34A';
                } elseif ($r['status'] === 'Cancelled') {
                    $color = '#94A3B8';
                } elseif (! empty($r['is_overdue'])) {
                    $color = '#DC2626';
                } elseif ($r['follow_up_date'] === date('Y-m-d')) {
                    $color = '#D97706';
                }

                $start = $r['follow_up_date'] . (! empty($r['follow_up_time']) ? 'T' . $r['follow_up_time'] : '');
                $events[] = [
                    'id'              => (int) $r['id'],
                    'title'           => $r['company_name'] . ' (' . $r['lead_code'] . ')',
                    'start'           => $start,
                    'backgroundColor' => $color,
                    'borderColor'     => $color,
                    'extendedProps'   => $r,
                ];
            }

            return $this->response->setJSON($events);
        }

        $counters = $this->followUpService->getCounters(
            ! empty($filters['assigned_user_id']) ? (int) $filters['assigned_user_id'] : null
        );

        return crm_json_success('Follow-ups loaded.', [
            'items'    => $rows,
            'counters' => $counters,
        ]);
    }

    public function createApi(): ResponseInterface
    {
        $input = $this->getPayload();
        $rules = [
            'lead_id'        => 'required|integer|greater_than[0]',
            'follow_up_date' => 'required|valid_date[Y-m-d]',
            'status'         => 'permit_empty|in_list[Pending,Completed,Cancelled]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        try {
            $created = $this->followUpService->create($input, (int) auth('session')->id());

            return crm_json_success('Follow-up scheduled successfully.', $created, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function updateApi(int $id): ResponseInterface
    {
        $input = $this->getPayload();
        $rules = [
            'follow_up_date' => 'permit_empty|valid_date[Y-m-d]',
            'status'         => 'permit_empty|in_list[Pending,Completed,Cancelled]',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        try {
            $updated = $this->followUpService->update($id, $input, (int) auth('session')->id());

            return crm_json_success('Follow-up updated successfully.', $updated);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 404);
        }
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
