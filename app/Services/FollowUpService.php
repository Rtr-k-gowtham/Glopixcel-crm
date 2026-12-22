<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\FollowUpModel;
use App\Models\LeadModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class FollowUpService
{
    private BaseConnection $db;
    private FollowUpModel $followUpModel;
    private ActivityLogService $activityLog;

    public function __construct()
    {
        $this->db            = db_connect();
        $this->followUpModel = model(FollowUpModel::class);
        $this->activityLog   = new ActivityLogService();
    }

    /**
     * Summary counters: Today, Upcoming, Overdue, Completed.
     *
     * @return array<string, int>
     */
    public function getCounters(?int $userId = null): array
    {
        $today = date('Y-m-d');
        $nowTime = date('H:i:s');

        $base = function () use ($userId) {
            $b = $this->db->table('follow_ups f')
                ->join('leads l', 'l.id = f.lead_id AND l.deleted_at IS NULL', 'inner');
            if ($userId !== null && $userId > 0) {
                $b->where('f.assigned_user_id', $userId);
            }

            return $b;
        };

        $todayCount = $base()
            ->where('f.status', 'Pending')
            ->where('f.follow_up_date', $today)
            ->countAllResults();

        $upcomingCount = $base()
            ->where('f.status', 'Pending')
            ->where('f.follow_up_date >', $today)
            ->countAllResults();

        $overdueCount = $base()
            ->where('f.status', 'Pending')
            ->groupStart()
            ->where('f.follow_up_date <', $today)
            ->orGroupStart()
            ->where('f.follow_up_date', $today)
            ->where('f.follow_up_time IS NOT NULL')
            ->where('f.follow_up_time <', $nowTime)
            ->groupEnd()
            ->groupEnd()
            ->countAllResults();

        $completedCount = $base()
            ->where('f.status', 'Completed')
            ->countAllResults();

        return [
            'today'     => $todayCount,
            'upcoming'  => $upcomingCount,
            'overdue'   => $overdueCount,
            'completed' => $completedCount,
        ];
    }

    /**
     * List follow-ups with dynamic is_overdue flag.
     *
     * @return list<array<string, mixed>>
     */
    public function listFollowUps(array $filters = []): array
    {
        $today   = date('Y-m-d');
        $nowTime = date('H:i:s');

        $builder = $this->db->table('follow_ups f')
            ->select(
                'f.*, l.lead_code, l.company_name, l.contact_person, l.phone_number, ' .
                'lt.name AS lead_type_name, lt.color AS lead_type_color, ' .
                'u.full_name AS assigned_user_name'
            )
            ->join('leads l', 'l.id = f.lead_id AND l.deleted_at IS NULL', 'inner')
            ->join('lead_types lt', 'lt.id = l.lead_type_id', 'left')
            ->join('users u', 'u.id = f.assigned_user_id', 'left');

        if (! empty($filters['lead_id'])) {
            $builder->where('f.lead_id', (int) $filters['lead_id']);
        }
        if (! empty($filters['assigned_user_id'])) {
            $builder->where('f.assigned_user_id', (int) $filters['assigned_user_id']);
        }
        if (! empty($filters['search'])) {
            $q = trim((string) $filters['search']);
            $builder->groupStart()
                ->like('l.company_name', $q)
                ->orLike('l.contact_person', $q)
                ->orLike('l.phone_number', $q)
                ->orLike('l.lead_code', $q)
                ->groupEnd();
        }

        $bucket = (string) ($filters['bucket'] ?? '');
        if ($bucket === 'today') {
            $builder->where('f.status', 'Pending')->where('f.follow_up_date', $today);
        } elseif ($bucket === 'upcoming') {
            $builder->where('f.status', 'Pending')->where('f.follow_up_date >', $today);
        } elseif ($bucket === 'overdue') {
            $builder->where('f.status', 'Pending')
                ->groupStart()
                ->where('f.follow_up_date <', $today)
                ->orGroupStart()
                ->where('f.follow_up_date', $today)
                ->where('f.follow_up_time IS NOT NULL')
                ->where('f.follow_up_time <', $nowTime)
                ->groupEnd()
                ->groupEnd();
        } elseif ($bucket === 'completed') {
            $builder->where('f.status', 'Completed');
        } elseif (! empty($filters['status'])) {
            $builder->where('f.status', (string) $filters['status']);
        }

        if (! empty($filters['start'])) {
            $builder->where('f.follow_up_date >=', substr((string) $filters['start'], 0, 10));
        }
        if (! empty($filters['end'])) {
            $builder->where('f.follow_up_date <=', substr((string) $filters['end'], 0, 10));
        }

        $rows = $builder
            ->orderBy('f.follow_up_date', 'ASC')
            ->orderBy('f.follow_up_time', 'ASC')
            ->orderBy('f.id', 'DESC')
            ->get()
            ->getResultArray();

        $nowTs = time();
        foreach ($rows as &$row) {
            $isOverdue = false;
            if ($row['status'] === 'Pending') {
                $dtStr = $row['follow_up_date'] . ' ' . ($row['follow_up_time'] ?: '23:59:59');
                $isOverdue = strtotime($dtStr) < $nowTs;
            }
            $row['is_overdue'] = $isOverdue;
        }

        return $rows;
    }

    /**
     * Create a new follow-up record (never overwrites historical records).
     *
     * @return array<string, mixed>
     */
    public function create(array $input, int $actorId): array
    {
        $leadId = (int) ($input['lead_id'] ?? 0);
        $lead   = model(LeadModel::class)->find($leadId);
        if ($lead === null) {
            throw new RuntimeException('Selected Lead does not exist.');
        }

        $this->db->transBegin();
        try {
            $status = (string) ($input['status'] ?? 'Pending');
            $data   = [
                'lead_id'          => $leadId,
                'follow_up_date'   => $input['follow_up_date'],
                'follow_up_time'   => ! empty($input['follow_up_time']) ? $input['follow_up_time'] : null,
                'assigned_user_id' => ! empty($input['assigned_user_id']) ? (int) $input['assigned_user_id'] : ($lead['assigned_user_id'] ?? $actorId),
                'status'           => in_array($status, ['Pending', 'Completed', 'Cancelled'], true) ? $status : 'Pending',
                'notes'            => trim((string) ($input['notes'] ?? '')) ?: null,
                'completed_at'     => $status === 'Completed' ? date('Y-m-d H:i:s') : null,
                'created_by'       => $actorId,
            ];

            $id = (int) $this->followUpModel->insert($data, true);
            $this->activityLog->log(
                'follow_ups',
                'created',
                "Scheduled follow-up for {$lead['lead_code']} on {$data['follow_up_date']}",
                $leadId,
                $actorId
            );
            $this->db->transCommit();

            $createdFu = $this->followUpModel->find($id) ?? [];

            try {
                (new \App\Services\Meetings\MeetingAutomationService())->evaluateLeadTrigger((int) ($lead['tenant_id'] ?? 1), 'followup_created', array_merge($lead, [
                    'follow_up_date' => $data['follow_up_date'],
                    'follow_up_time' => $data['follow_up_time'],
                ]), [], $actorId);
            } catch (\Throwable $e) {
                log_message('warning', 'Meeting automation followup trigger failed: ' . $e->getMessage());
            }

            return $createdFu;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function update(int $id, array $input, int $actorId): array
    {
        $existing = $this->followUpModel->find($id);
        if ($existing === null) {
            throw new RuntimeException('Follow-up record not found.');
        }

        $status = (string) ($input['status'] ?? $existing['status']);
        if (! in_array($status, ['Pending', 'Completed', 'Cancelled'], true)) {
            $status = $existing['status'];
        }

        $update = [
            'follow_up_date'   => $input['follow_up_date'] ?? $existing['follow_up_date'],
            'follow_up_time'   => array_key_exists('follow_up_time', $input) ? ($input['follow_up_time'] ?: null) : $existing['follow_up_time'],
            'assigned_user_id' => ! empty($input['assigned_user_id']) ? (int) $input['assigned_user_id'] : $existing['assigned_user_id'],
            'status'           => $status,
            'notes'            => array_key_exists('notes', $input) ? (trim((string) $input['notes']) ?: null) : $existing['notes'],
            'completed_at'     => $status === 'Completed' ? ($existing['completed_at'] ?? date('Y-m-d H:i:s')) : null,
        ];

        $this->followUpModel->update($id, $update);
        $this->activityLog->log(
            'follow_ups',
            'updated',
            "Updated follow-up #{$id} (status: {$status})",
            (int) $existing['lead_id'],
            $actorId
        );

        return $this->followUpModel->find($id) ?? [];
    }
}
