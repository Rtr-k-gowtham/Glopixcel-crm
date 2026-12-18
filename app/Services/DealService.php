<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DealActivityModel;
use App\Models\DealAttachmentModel;
use App\Models\DealItemModel;
use App\Models\DealModel;
use App\Models\DealStageModel;
use App\Models\FollowUpModel;
use App\Models\LeadModel;
use App\Models\LeadNoteModel;
use App\Models\SalesOrderModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;

class DealService
{
    private BaseConnection $db;
    private DealModel $dealModel;
    private DealStageModel $stageModel;
    private DealActivityModel $activityModel;
    private ActivityLogService $activityLog;

    public function __construct()
    {
        $this->db            = db_connect();
        $this->dealModel     = model(DealModel::class);
        $this->stageModel    = model(DealStageModel::class);
        $this->activityModel = model(DealActivityModel::class);
        $this->activityLog   = new ActivityLogService();
    }

    public function generateNextCode(string $seqKey, string $prefix, string $table, string $col): string
    {
        $now = date('Y-m-d H:i:s');

        if ($this->db->getPlatform() === 'MySQLi') {
            $row = $this->db->query(
                'SELECT last_number FROM lead_sequences WHERE seq_key = ? FOR UPDATE',
                [$seqKey]
            )->getRowArray();
        } else {
            $row = $this->db->table('lead_sequences')->where('seq_key', $seqKey)->get()->getRowArray();
        }

        if ($row === null) {
            $nextNum = 1;
            $this->db->table('lead_sequences')->insert([
                'seq_key'     => $seqKey,
                'last_number' => $nextNum,
                'updated_at'  => $now,
            ]);
        } else {
            $nextNum = ((int) $row['last_number']) + 1;
            $this->db->table('lead_sequences')
                ->where('seq_key', $seqKey)
                ->update(['last_number' => $nextNum, 'updated_at' => $now]);
        }

        $code = sprintf('%s%04d', $prefix, $nextNum);
        while ($this->db->table($table)->where($col, $code)->countAllResults() > 0) {
            $nextNum++;
            $this->db->table('lead_sequences')
                ->where('seq_key', $seqKey)
                ->update(['last_number' => $nextNum, 'updated_at' => $now]);
            $code = sprintf('%s%04d', $prefix, $nextNum);
        }

        return $code;
    }

    /**
     * Transactional Lead -> Deal conversion.
     *
     * @return array<string, mixed>
     */
    public function convertLeadToDeal(int $leadId, array $input, int $actorId): array
    {
        $leadModel = model(LeadModel::class);
        $lead      = $leadModel->findWithRelations($leadId);
        if ($lead === null) {
            throw new RuntimeException('Lead not found.');
        }

        // Prevent duplicate active deals for the same lead_id
        $existingDeal = $this->dealModel
            ->where('lead_id', $leadId)
            ->where('deleted_at', null)
            ->first();
        if ($existingDeal !== null || ($lead['lead_status'] ?? 'Open') === 'Converted') {
            throw new RuntimeException('This lead has already been converted to Deal ' . ($existingDeal['deal_code'] ?? '') . '.');
        }

        $stageId = ! empty($input['stage_id']) ? (int) $input['stage_id'] : $this->getDefaultStageId();
        $stage   = $this->stageModel->find($stageId);
        if ($stage === null) {
            throw new RuntimeException('Selected pipeline stage is invalid.');
        }

        $dealValue   = max(0.0, (float) ($input['deal_value'] ?? 0));
        $probability = (int) ($stage['probability'] ?? 10);
        $weighted    = round($dealValue * $probability / 100, 2);
        $ownerId     = ! empty($input['owner_id']) ? (int) $input['owner_id'] : ((int) ($lead['assigned_user_id'] ?? 0) ?: $actorId);
        $defaultTitle = trim($lead['company_name'] . (! empty($lead['product_name']) ? ' - ' . $lead['product_name'] : ''));
        $title       = trim((string) ($input['title'] ?? '')) ?: $defaultTitle;

        $this->db->transBegin();
        try {
            $year     = date('Y');
            $dealCode = $this->generateNextCode("deal_code_{$year}", "DL-{$year}-", 'deals', 'deal_code');

            $dealData = [
                'deal_code'           => $dealCode,
                'lead_id'             => $leadId,
                'title'               => $title,
                'company_name'        => trim((string) ($input['company_name'] ?? $lead['company_name'])),
                'contact_person'      => trim((string) ($input['contact_person'] ?? $lead['contact_person'] ?? '')) ?: null,
                'phone_number'        => trim((string) ($input['phone_number'] ?? $lead['phone_number'] ?? '')),
                'email'               => trim((string) ($input['email'] ?? $lead['email'] ?? '')) ?: null,
                'state_id'            => ! empty($input['state_id']) ? (int) $input['state_id'] : ($lead['state_id'] ? (int) $lead['state_id'] : null),
                'district_id'         => ! empty($input['district_id']) ? (int) $input['district_id'] : ($lead['district_id'] ? (int) $lead['district_id'] : null),
                'product_id'          => ! empty($input['product_id']) ? (int) $input['product_id'] : ($lead['product_id'] ? (int) $lead['product_id'] : null),
                'volume_id'           => ! empty($input['volume_id']) ? (int) $input['volume_id'] : ($lead['volume_id'] ? (int) $lead['volume_id'] : null),
                'meeting_type'        => trim((string) ($input['meeting_type'] ?? $lead['meeting_type'] ?? 'Online')) ?: 'Online',
                'stage_id'            => $stageId,
                'deal_value'          => $dealValue,
                'probability'         => $probability,
                'weighted_value'      => $weighted,
                'expected_close_date' => ! empty($input['expected_close_date']) ? (string) $input['expected_close_date'] : null,
                'status'              => 'open',
                'is_locked'           => 0,
                'owner_id'            => $ownerId,
                'notes'               => trim((string) ($input['notes'] ?? '')) ?: null,
                'created_by'          => $actorId,
            ];

            $dealId = (int) $this->dealModel->insert($dealData, true);
            if ($dealId <= 0) {
                throw new RuntimeException('Unable to create deal record.');
            }

            // Initial conversion activity
            $this->activityModel->insert([
                'deal_id'       => $dealId,
                'activity_type' => 'conversion',
                'title'         => "Converted from Lead {$lead['lead_code']}",
                'description'   => "Lead {$lead['lead_code']} ({$lead['company_name']}) converted to Deal {$dealCode} in stage {$stage['name']}.",
                'user_id'       => $actorId,
            ]);

            // Copy existing lead notes to deal timeline
            $leadNotes = model(LeadNoteModel::class)->where('lead_id', $leadId)->orderBy('id', 'ASC')->findAll();
            foreach ($leadNotes as $ln) {
                $this->activityModel->insert([
                    'deal_id'       => $dealId,
                    'activity_type' => 'note',
                    'title'         => 'Lead Note (Imported)',
                    'description'   => (string) $ln['note'],
                    'user_id'       => (int) ($ln['created_by'] ?? $actorId),
                ]);
            }

            // Copy existing lead follow-ups to deal timeline
            $followUps = model(FollowUpModel::class)->where('lead_id', $leadId)->orderBy('id', 'ASC')->findAll();
            foreach ($followUps as $fu) {
                $this->activityModel->insert([
                    'deal_id'        => $dealId,
                    'activity_type'  => 'follow_up',
                    'title'          => 'Lead Follow-up (' . ($fu['status'] ?? 'Pending') . ')',
                    'description'    => (string) ($fu['notes'] ?? ''),
                    'follow_up_date' => $fu['follow_up_date'] ?? null,
                    'follow_up_time' => $fu['follow_up_time'] ?? null,
                    'is_completed'   => ($fu['status'] ?? '') === 'Completed' ? 1 : 0,
                    'user_id'        => (int) ($fu['assigned_user_id'] ?? $actorId),
                ]);
            }

            // Copy recent lead activity logs into deal timeline
            $logs = $this->db->table('activity_logs')
                ->where('lead_id', $leadId)
                ->orderBy('id', 'ASC')
                ->get()
                ->getResultArray();
            foreach ($logs as $lg) {
                $this->activityModel->insert([
                    'deal_id'       => $dealId,
                    'activity_type' => 'audit',
                    'title'         => 'Lead History: ' . ucfirst(str_replace('_', ' ', (string) $lg['action'])),
                    'description'   => (string) $lg['description'],
                    'user_id'       => $lg['user_id'] ? (int) $lg['user_id'] : $actorId,
                ]);
            }

            // Mark lead as Converted
            $leadModel->update($leadId, [
                'lead_status'       => 'Converted',
                'converted_deal_id' => $dealId,
                'converted_at'      => date('Y-m-d H:i:s'),
            ]);

            $this->activityLog->log(
                'deals',
                'lead_converted',
                "Converted Lead {$lead['lead_code']} to Deal {$dealCode}",
                $leadId,
                $actorId,
                ['deal_id' => $dealId, 'deal_code' => $dealCode]
            );

            $this->db->transCommit();

            return $this->getDealDetail($dealId);
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Create standalone deal directly from Deals module.
     *
     * @return array<string, mixed>
     */
    public function createDeal(array $input, int $actorId): array
    {
        $stageId = ! empty($input['stage_id']) ? (int) $input['stage_id'] : $this->getDefaultStageId();
        $stage   = $this->stageModel->find($stageId);
        if ($stage === null) {
            throw new RuntimeException('Selected pipeline stage is invalid.');
        }

        $dealValue   = max(0.0, (float) ($input['deal_value'] ?? 0));
        $probability = (int) ($stage['probability'] ?? 10);
        $weighted    = round($dealValue * $probability / 100, 2);
        $ownerId     = ! empty($input['owner_id']) ? (int) $input['owner_id'] : $actorId;

        $this->db->transBegin();
        try {
            $year     = date('Y');
            $dealCode = $this->generateNextCode("deal_code_{$year}", "DL-{$year}-", 'deals', 'deal_code');

            $dealData = [
                'deal_code'           => $dealCode,
                'lead_id'             => ! empty($input['lead_id']) ? (int) $input['lead_id'] : null,
                'converted_client_id' => ! empty($input['converted_client_id']) ? (int) $input['converted_client_id'] : null,
                'title'               => trim((string) $input['title']),
                'company_name'        => trim((string) $input['company_name']),
                'contact_person'      => trim((string) ($input['contact_person'] ?? '')) ?: null,
                'phone_number'        => trim((string) ($input['phone_number'] ?? '')),
                'email'               => trim((string) ($input['email'] ?? '')) ?: null,
                'state_id'            => ! empty($input['state_id']) ? (int) $input['state_id'] : null,
                'district_id'         => ! empty($input['district_id']) ? (int) $input['district_id'] : null,
                'product_id'          => ! empty($input['product_id']) ? (int) $input['product_id'] : null,
                'volume_id'           => ! empty($input['volume_id']) ? (int) $input['volume_id'] : null,
                'meeting_type'        => trim((string) ($input['meeting_type'] ?? 'Online')) ?: 'Online',
                'stage_id'            => $stageId,
                'deal_value'          => $dealValue,
                'probability'         => $probability,
                'weighted_value'      => $weighted,
                'expected_close_date' => ! empty($input['expected_close_date']) ? (string) $input['expected_close_date'] : null,
                'status'              => 'open',
                'is_locked'           => 0,
                'owner_id'            => $ownerId,
                'notes'               => trim((string) ($input['notes'] ?? '')) ?: null,
                'created_by'          => $actorId,
            ];

            $dealId = (int) $this->dealModel->insert($dealData, true);
            $this->activityModel->insert([
                'deal_id'       => $dealId,
                'activity_type' => 'audit',
                'title'         => 'Deal Created',
                'description'   => "Deal {$dealCode} created in stage {$stage['name']} with value " . crm_format_inr($dealValue) . '.',
                'user_id'       => $actorId,
            ]);

            $this->activityLog->log('deals', 'created', "Created Deal {$dealCode} ({$dealData['title']})", null, $actorId, ['deal_id' => $dealId]);
            $this->db->transCommit();

            return $this->getDealDetail($dealId);
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Get filtered deals, stage aggregations, and KPI metrics for Kanban & List views.
     *
     * @return array<string, mixed>
     */
    public function getKanbanAndList(array $filters = []): array
    {
        $stages = $this->stageModel->where('is_active', 1)->orderBy('sort_order', 'ASC')->findAll();

        $builder = $this->db->table('deals d')
            ->select(
                'd.*, ds.name AS stage_name, ds.slug AS stage_slug, ds.color AS stage_color, ds.is_won, ds.is_lost, ' .
                's.name AS state_name, dt.name AS district_name, p.name AS product_name, p.product_code, ' .
                'v.name AS volume_name, u.full_name AS owner_name, u.username AS owner_username'
            )
            ->join('deal_stages ds', 'ds.id = d.stage_id', 'left')
            ->join('states s', 's.id = d.state_id', 'left')
            ->join('districts dt', 'dt.id = d.district_id', 'left')
            ->join('products p', 'p.id = d.product_id', 'left')
            ->join('volumes v', 'v.id = d.volume_id', 'left')
            ->join('users u', 'u.id = d.owner_id', 'left')
            ->where('d.deleted_at', null);

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $builder->groupStart()
                ->like('d.deal_code', $search)
                ->orLike('d.title', $search)
                ->orLike('d.company_name', $search)
                ->orLike('d.contact_person', $search)
                ->orLike('d.phone_number', $search)
                ->groupEnd();
        }
        if (! empty($filters['owner_id'])) {
            $builder->where('d.owner_id', (int) $filters['owner_id']);
        }
        if (! empty($filters['product_id'])) {
            $builder->where('d.product_id', (int) $filters['product_id']);
        }
        if (! empty($filters['district_id'])) {
            $builder->where('d.district_id', (int) $filters['district_id']);
        }
        if (! empty($filters['volume_id'])) {
            $builder->where('d.volume_id', (int) $filters['volume_id']);
        }
        if (! empty($filters['date_from'])) {
            $builder->where('d.expected_close_date >=', (string) $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $builder->where('d.expected_close_date <=', (string) $filters['date_to']);
        }

        $deals = $builder->orderBy('d.id', 'DESC')->get()->getResultArray();

        // Compute next follow-up indicator per deal
        $dealIds = array_column($deals, 'id');
        $followUpMap = [];
        if ($dealIds !== []) {
            $fuRows = $this->db->table('deal_activities')
                ->whereIn('deal_id', $dealIds)
                ->where('follow_up_date !=', null)
                ->where('is_completed', 0)
                ->orderBy('follow_up_date', 'ASC')
                ->get()
                ->getResultArray();
            foreach ($fuRows as $fu) {
                $did = (int) $fu['deal_id'];
                if (! isset($followUpMap[$did])) {
                    $followUpMap[$did] = $fu;
                }
            }
        }

        $today = date('Y-m-d');
        foreach ($deals as &$deal) {
            $did = (int) $deal['id'];
            $fu  = $followUpMap[$did] ?? null;
            if ($fu === null) {
                $deal['followup_status'] = 'none';
                $deal['next_follow_up_date'] = null;
            } elseif ($fu['follow_up_date'] < $today) {
                $deal['followup_status'] = 'overdue';
                $deal['next_follow_up_date'] = $fu['follow_up_date'];
            } else {
                $deal['followup_status'] = 'scheduled';
                $deal['next_follow_up_date'] = $fu['follow_up_date'];
            }
        }
        unset($deal);

        // Stage aggregations
        $stageAgg = [];
        foreach ($stages as $st) {
            $stageAgg[(int) $st['id']] = [
                'stage'          => $st,
                'count'          => 0,
                'total_value'    => 0.0,
                'weighted_value' => 0.0,
                'deals'          => [],
            ];
        }

        $openPipeline     = 0.0;
        $weightedForecast = 0.0;
        $closedWonRev     = 0.0;
        $wonCount         = 0;
        $lostCount        = 0;

        foreach ($deals as $d) {
            $sid = (int) $d['stage_id'];
            $val = (float) $d['deal_value'];
            $wgt = (float) $d['weighted_value'];

            if (isset($stageAgg[$sid])) {
                $stageAgg[$sid]['count']++;
                $stageAgg[$sid]['total_value']    += $val;
                $stageAgg[$sid]['weighted_value'] += $wgt;
                $stageAgg[$sid]['deals'][]         = $d;
            }

            if ($d['status'] === 'won') {
                $closedWonRev += $val;
                $wonCount++;
            } elseif ($d['status'] === 'lost') {
                $lostCount++;
            } else {
                $openPipeline     += $val;
                $weightedForecast += $wgt;
            }
        }

        $closedTotal = $wonCount + $lostCount;
        $winRate     = $closedTotal > 0 ? round(($wonCount / $closedTotal) * 100, 1) : 0.0;

        return [
            'stages' => array_values($stageAgg),
            'deals'  => $deals,
            'kpis'   => [
                'open_pipeline'      => round($openPipeline, 2),
                'weighted_forecast'  => round($weightedForecast, 2),
                'closed_won_revenue' => round($closedWonRev, 2),
                'win_rate'           => $winRate,
                'total_count'        => count($deals),
                'won_count'          => $wonCount,
                'lost_count'         => $lostCount,
            ],
        ];
    }

    /**
     * Get full deal detail including activities, items, attachments, and sales order.
     *
     * @return array<string, mixed>|null
     */
    public function getDealDetail(int $dealId): ?array
    {
        $deal = $this->db->table('deals d')
            ->select(
                'd.*, ds.name AS stage_name, ds.slug AS stage_slug, ds.color AS stage_color, ds.is_won, ds.is_lost, ' .
                'l.lead_code, s.name AS state_name, dt.name AS district_name, p.name AS product_name, p.product_code, ' .
                'v.name AS volume_name, u.full_name AS owner_name, u.username AS owner_username'
            )
            ->join('deal_stages ds', 'ds.id = d.stage_id', 'left')
            ->join('leads l', 'l.id = d.lead_id', 'left')
            ->join('states s', 's.id = d.state_id', 'left')
            ->join('districts dt', 'dt.id = d.district_id', 'left')
            ->join('products p', 'p.id = d.product_id', 'left')
            ->join('volumes v', 'v.id = d.volume_id', 'left')
            ->join('users u', 'u.id = d.owner_id', 'left')
            ->where('d.id', $dealId)
            ->where('d.deleted_at', null)
            ->get()
            ->getRowArray();

        if (! $deal) {
            return null;
        }

        $activities = $this->db->table('deal_activities da')
            ->select('da.*, u.full_name AS user_name, u.username')
            ->join('users u', 'u.id = da.user_id', 'left')
            ->where('da.deal_id', $dealId)
            ->orderBy('da.id', 'DESC')
            ->get()
            ->getResultArray();

        $items       = model(DealItemModel::class)->where('deal_id', $dealId)->orderBy('id', 'ASC')->findAll();
        $attachments = model(DealAttachmentModel::class)->where('deal_id', $dealId)->orderBy('id', 'DESC')->findAll();
        $salesOrder  = model(SalesOrderModel::class)->where('deal_id', $dealId)->first();

        return [
            'deal'        => $deal,
            'activities'  => $activities,
            'items'       => $items,
            'attachments' => $attachments,
            'sales_order' => $salesOrder,
        ];
    }

    /**
     * Update deal fields with automatic audit logging.
     */
    public function updateDeal(int $dealId, array $input, int $actorId): array
    {
        $deal = $this->dealModel->where('deleted_at', null)->find($dealId);
        if ($deal === null) {
            throw new RuntimeException('Deal not found.');
        }
        if ((int) $deal['is_locked'] === 1) {
            throw new RuntimeException('This deal is closed and locked. Only an Admin can reopen it.');
        }

        $update = [];
        $audits = [];

        $textFields = [
            'title'               => 'Deal Title',
            'company_name'        => 'Company Name',
            'contact_person'      => 'Contact Person',
            'phone_number'        => 'Phone Number',
            'email'               => 'Email',
            'meeting_type'        => 'Meeting Type',
            'expected_close_date' => 'Expected Close Date',
            'notes'               => 'Notes',
        ];
        foreach ($textFields as $field => $label) {
            if (array_key_exists($field, $input)) {
                $newVal = trim((string) $input[$field]);
                if (in_array($field, ['contact_person', 'email', 'expected_close_date', 'notes'], true) && $newVal === '') {
                    $newVal = null;
                }
                if ($newVal != $deal[$field]) {
                    $update[$field] = $newVal;
                    if (in_array($field, ['expected_close_date', 'title'], true)) {
                        $audits[] = "{$label} changed from '" . ($deal[$field] ?: '-') . "' to '" . ($newVal ?: '-') . "'";
                    }
                }
            }
        }

        foreach (['state_id', 'district_id', 'product_id', 'volume_id', 'owner_id'] as $intField) {
            if (array_key_exists($intField, $input)) {
                $newInt = ! empty($input[$intField]) ? (int) $input[$intField] : null;
                if ($newInt !== ($deal[$intField] !== null ? (int) $deal[$intField] : null)) {
                    $update[$intField] = $newInt;
                    if ($intField === 'owner_id') {
                        $audits[] = "Deal Owner reassigned (User #{$newInt})";
                    }
                }
            }
        }

        $prob = (int) $deal['probability'];
        if (array_key_exists('stage_id', $input) && (int) $input['stage_id'] !== (int) $deal['stage_id']) {
            $newStage = $this->stageModel->find((int) $input['stage_id']);
            if ($newStage !== null && (int) $newStage['is_won'] === 0 && (int) $newStage['is_lost'] === 0) {
                $update['stage_id']    = (int) $newStage['id'];
                $prob                  = (int) $newStage['probability'];
                $update['probability'] = $prob;
                $audits[]              = "Stage changed to '{$newStage['name']}' ({$prob}%)";
            }
        }

        $val = array_key_exists('deal_value', $input) ? max(0.0, (float) $input['deal_value']) : (float) $deal['deal_value'];
        if (array_key_exists('deal_value', $input) && $val !== (float) $deal['deal_value']) {
            $update['deal_value'] = $val;
            $audits[]             = 'Deal Value updated from ' . crm_format_inr($deal['deal_value']) . ' to ' . crm_format_inr($val);
        }

        $update['weighted_value'] = round($val * $prob / 100, 2);

        if ($update !== []) {
            $this->dealModel->update($dealId, $update);
            foreach ($audits as $msg) {
                $this->activityModel->insert([
                    'deal_id'       => $dealId,
                    'activity_type' => 'audit',
                    'title'         => 'Deal Updated',
                    'description'   => $msg,
                    'user_id'       => $actorId,
                ]);
            }
            $this->activityLog->log('deals', 'updated', "Updated Deal {$deal['deal_code']}", null, $actorId, ['deal_id' => $dealId]);
        }

        return $this->getDealDetail($dealId) ?? [];
    }

    /**
     * Drag-and-drop stage transition (for open pipeline stages).
     */
    public function changeStage(int $dealId, int $stageId, int $actorId): array
    {
        $deal = $this->dealModel->where('deleted_at', null)->find($dealId);
        if ($deal === null) {
            throw new RuntimeException('Deal not found.');
        }
        if ((int) $deal['is_locked'] === 1) {
            throw new RuntimeException('This deal is closed and locked. Reopen it first to move stages.');
        }

        $newStage = $this->stageModel->find($stageId);
        if ($newStage === null) {
            throw new RuntimeException('Target stage not found.');
        }
        if ((int) $newStage['is_won'] === 1 || (int) $newStage['is_lost'] === 1) {
            throw new RuntimeException('Use the Close Deal confirmation workflow for Closed Won / Closed Lost.');
        }

        $oldStage = $this->stageModel->find((int) $deal['stage_id']);
        $prob     = (int) $newStage['probability'];
        $weighted = round(((float) $deal['deal_value']) * $prob / 100, 2);

        $this->dealModel->update($dealId, [
            'stage_id'       => $stageId,
            'probability'    => $prob,
            'weighted_value' => $weighted,
        ]);

        $this->activityModel->insert([
            'deal_id'       => $dealId,
            'activity_type' => 'stage_change',
            'title'         => 'Stage Changed',
            'description'   => ($oldStage['name'] ?? 'Unknown') . ' → ' . $newStage['name'] . " ({$prob}%)",
            'user_id'       => $actorId,
        ]);

        $this->activityLog->log('deals', 'stage_changed', "Deal {$deal['deal_code']} moved to {$newStage['name']}", null, $actorId, ['deal_id' => $dealId]);

        return $this->getDealDetail($dealId) ?? [];
    }

    /**
     * Close Deal as Won (creates sales_orders + locks) or Lost (records reason + locks).
     */
    public function closeDeal(int $dealId, array $input, int $actorId): array
    {
        $deal = $this->dealModel->where('deleted_at', null)->find($dealId);
        if ($deal === null) {
            throw new RuntimeException('Deal not found.');
        }
        if ((int) $deal['is_locked'] === 1) {
            throw new RuntimeException('Deal is already closed and locked.');
        }

        $outcome = strtolower(trim((string) ($input['outcome'] ?? '')));
        if (! in_array($outcome, ['won', 'lost'], true)) {
            throw new RuntimeException('Invalid close outcome. Expected won or lost.');
        }

        $this->db->transBegin();
        try {
            if ($outcome === 'won') {
                $wonStage = $this->stageModel->where('is_won', 1)->first();
                if ($wonStage === null) {
                    throw new RuntimeException('Closed Won stage is not configured.');
                }

                $finalValue = max(0.0, (float) ($input['final_deal_value'] ?? $deal['deal_value']));
                $advance    = max(0.0, (float) ($input['advance_amount'] ?? 0));
                $balance    = max(0.0, round($finalValue - $advance, 2));
                $closeDate  = ! empty($input['actual_close_date']) ? (string) $input['actual_close_date'] : date('Y-m-d');
                $poNumber   = trim((string) ($input['po_number'] ?? '')) ?: null;

                $this->dealModel->update($dealId, [
                    'stage_id'          => (int) $wonStage['id'],
                    'deal_value'        => $finalValue,
                    'probability'       => 100,
                    'weighted_value'    => $finalValue,
                    'actual_close_date' => $closeDate,
                    'status'            => 'won',
                    'is_locked'         => 1,
                ]);

                // Create sales order if not exists
                $salesMdl = model(SalesOrderModel::class);
                if ($salesMdl->where('deal_id', $dealId)->first() === null) {
                    $year      = date('Y');
                    $orderCode = $this->generateNextCode("order_code_{$year}", "SO-{$year}-", 'sales_orders', 'order_code');
                    $prodName  = null;
                    if (! empty($deal['product_id'])) {
                        $pRow = $this->db->table('products')->select('name')->where('id', (int) $deal['product_id'])->get()->getRowArray();
                        $prodName = $pRow['name'] ?? null;
                    }

                    $salesMdl->insert([
                        'order_code'        => $orderCode,
                        'deal_id'           => $dealId,
                        'lead_id'           => $deal['lead_id'],
                        'company_name'      => $deal['company_name'],
                        'contact_person'    => $deal['contact_person'],
                        'phone_number'      => $deal['phone_number'],
                        'email'             => $deal['email'],
                        'product_id'        => $deal['product_id'],
                        'product_name'      => $prodName,
                        'final_deal_value'  => $finalValue,
                        'advance_amount'    => $advance,
                        'balance_due'       => $balance,
                        'po_number'         => $poNumber,
                        'actual_close_date' => $closeDate,
                        'status'            => 'pending_billing',
                        'owner_id'          => $deal['owner_id'],
                        'created_by'        => $actorId,
                    ]);
                }

                $this->activityModel->insert([
                    'deal_id'       => $dealId,
                    'activity_type' => 'stage_change',
                    'title'         => 'Deal Closed Won & Sales Order Created',
                    'description'   => 'Closed Won at ' . crm_format_inr($finalValue) . ($poNumber ? " (PO: {$poNumber})" : '') . '. Deal is now locked.',
                    'user_id'       => $actorId,
                ]);
                $this->activityLog->log('deals', 'closed_won', "Deal {$deal['deal_code']} Closed Won (" . crm_format_inr($finalValue) . ')', null, $actorId, ['deal_id' => $dealId]);
            } else {
                $lostStage = $this->stageModel->where('is_lost', 1)->first();
                if ($lostStage === null) {
                    throw new RuntimeException('Closed Lost stage is not configured.');
                }

                $reason = trim((string) ($input['loss_reason'] ?? ''));
                if ($reason === '') {
                    throw new RuntimeException('Loss Reason is required when marking a deal as Closed Lost.');
                }
                $lossNotes = trim((string) ($input['loss_notes'] ?? '')) ?: null;

                $this->dealModel->update($dealId, [
                    'stage_id'          => (int) $lostStage['id'],
                    'probability'       => 0,
                    'weighted_value'    => 0,
                    'actual_close_date' => date('Y-m-d'),
                    'status'            => 'lost',
                    'loss_reason'       => $reason,
                    'loss_notes'        => $lossNotes,
                    'is_locked'         => 1,
                ]);

                $this->activityModel->insert([
                    'deal_id'       => $dealId,
                    'activity_type' => 'stage_change',
                    'title'         => 'Deal Closed Lost',
                    'description'   => "Reason: {$reason}" . ($lossNotes ? " — {$lossNotes}" : ''),
                    'user_id'       => $actorId,
                ]);
                $this->activityLog->log('deals', 'closed_lost', "Deal {$deal['deal_code']} Closed Lost ({$reason})", null, $actorId, ['deal_id' => $dealId]);
            }

            $this->db->transCommit();

            return $this->getDealDetail($dealId) ?? [];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Admin-only reopen / unlock closed deal.
     */
    public function reopenDeal(int $dealId, int $actorId): array
    {
        $deal = $this->dealModel->where('deleted_at', null)->find($dealId);
        if ($deal === null) {
            throw new RuntimeException('Deal not found.');
        }

        $negStage = $this->stageModel->where('slug', 'negotiation')->first() ?: $this->stageModel->where('is_won', 0)->where('is_lost', 0)->orderBy('sort_order', 'DESC')->first();
        $stageId  = (int) ($negStage['id'] ?? $deal['stage_id']);
        $prob     = (int) ($negStage['probability'] ?? 50);
        $weighted = round(((float) $deal['deal_value']) * $prob / 100, 2);

        $this->dealModel->update($dealId, [
            'stage_id'       => $stageId,
            'probability'    => $prob,
            'weighted_value' => $weighted,
            'status'         => 'open',
            'is_locked'      => 0,
        ]);

        $this->activityModel->insert([
            'deal_id'       => $dealId,
            'activity_type' => 'audit',
            'title'         => 'Deal Reopened by Admin',
            'description'   => 'Deal unlocked and moved back to ' . ($negStage['name'] ?? 'Open') . '.',
            'user_id'       => $actorId,
        ]);

        return $this->getDealDetail($dealId) ?? [];
    }

    public function addActivity(int $dealId, array $input, int $actorId): array
    {
        $deal = $this->dealModel->where('deleted_at', null)->find($dealId);
        if ($deal === null) {
            throw new RuntimeException('Deal not found.');
        }

        $type  = trim((string) ($input['activity_type'] ?? 'note')) ?: 'note';
        $title = trim((string) ($input['title'] ?? '')) ?: ucfirst($type);

        $id = (int) $this->activityModel->insert([
            'deal_id'        => $dealId,
            'activity_type'  => $type,
            'title'          => $title,
            'description'    => trim((string) ($input['description'] ?? '')) ?: null,
            'follow_up_date' => ! empty($input['follow_up_date']) ? (string) $input['follow_up_date'] : null,
            'follow_up_time' => ! empty($input['follow_up_time']) ? (string) $input['follow_up_time'] : null,
            'is_completed'   => 0,
            'user_id'        => $actorId,
        ], true);

        return $this->activityModel->find($id) ?? [];
    }

    public function toggleActivityComplete(int $dealId, int $activityId): void
    {
        $act = $this->activityModel->where('deal_id', $dealId)->find($activityId);
        if ($act !== null) {
            $this->activityModel->update($activityId, ['is_completed' => ((int) $act['is_completed']) === 1 ? 0 : 1]);
        }
    }

    public function addItem(int $dealId, array $input, int $actorId): array
    {
        $deal = $this->dealModel->where('deleted_at', null)->find($dealId);
        if ($deal === null) {
            throw new RuntimeException('Deal not found.');
        }
        if ((int) $deal['is_locked'] === 1) {
            throw new RuntimeException('Cannot modify items on a locked deal.');
        }

        $qty      = max(0.01, (float) ($input['quantity'] ?? 1));
        $price    = max(0.0, (float) ($input['unit_price'] ?? 0));
        $discount = min(100.0, max(0.0, (float) ($input['discount_percent'] ?? 0)));
        $gst      = min(100.0, max(0.0, (float) ($input['gst_percent'] ?? 18)));

        $sub       = $qty * $price * (1 - ($discount / 100));
        $lineTotal = round($sub * (1 + ($gst / 100)), 2);

        $itemModel = model(DealItemModel::class);
        $itemModel->insert([
            'deal_id'          => $dealId,
            'product_id'       => ! empty($input['product_id']) ? (int) $input['product_id'] : null,
            'item_name'        => trim((string) $input['item_name']),
            'quantity'         => $qty,
            'unit_price'       => $price,
            'discount_percent' => $discount,
            'gst_percent'      => $gst,
            'line_total'       => $lineTotal,
        ]);

        if (! empty($input['sync_deal_value'])) {
            $this->recalculateValueFromItems($dealId, $actorId);
        }

        return $this->getDealDetail($dealId) ?? [];
    }

    public function deleteItem(int $dealId, int $itemId, bool $syncValue, int $actorId): array
    {
        $deal = $this->dealModel->where('deleted_at', null)->find($dealId);
        if ($deal === null || (int) $deal['is_locked'] === 1) {
            throw new RuntimeException('Deal not found or locked.');
        }
        model(DealItemModel::class)->where('deal_id', $dealId)->where('id', $itemId)->delete();
        if ($syncValue) {
            $this->recalculateValueFromItems($dealId, $actorId);
        }

        return $this->getDealDetail($dealId) ?? [];
    }

    private function recalculateValueFromItems(int $dealId, int $actorId): void
    {
        $row   = $this->db->table('deal_items')->selectSum('line_total', 'total')->where('deal_id', $dealId)->get()->getRowArray();
        $total = round((float) ($row['total'] ?? 0), 2);
        $deal  = $this->dealModel->find($dealId);
        if ($deal !== null) {
            $weighted = round($total * ((int) $deal['probability']) / 100, 2);
            $this->dealModel->update($dealId, [
                'deal_value'     => $total,
                'weighted_value' => $weighted,
            ]);
            $this->activityModel->insert([
                'deal_id'       => $dealId,
                'activity_type' => 'audit',
                'title'         => 'Deal Value Synced from Line Items',
                'description'   => 'Deal Value updated to ' . crm_format_inr($total) . ' from quote line items.',
                'user_id'       => $actorId,
            ]);
        }
    }

    public function uploadAttachment(int $dealId, UploadedFile $file, int $actorId): array
    {
        $deal = $this->dealModel->where('deleted_at', null)->find($dealId);
        if ($deal === null) {
            throw new RuntimeException('Deal not found.');
        }
        if (! $file->isValid() || $file->hasMoved()) {
            throw new RuntimeException('Invalid uploaded file.');
        }

        $ext = strtolower($file->getExtension());
        if (! in_array($ext, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg'], true)) {
            throw new RuntimeException('Unsupported file type. Allowed: PDF, Word, Excel, PNG, JPG.');
        }

        $dir = FCPATH . 'uploads/deals/' . $dealId;
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $newName = $file->getRandomName();
        $orig    = $file->getClientName();
        $size    = (int) $file->getSize();
        $file->move($dir, $newName);

        model(DealAttachmentModel::class)->insert([
            'deal_id'     => $dealId,
            'file_name'   => $orig,
            'file_path'   => '/uploads/deals/' . $dealId . '/' . $newName,
            'file_size'   => $size,
            'uploaded_by' => $actorId,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        $this->activityModel->insert([
            'deal_id'       => $dealId,
            'activity_type' => 'note',
            'title'         => 'Attachment Uploaded',
            'description'   => "Uploaded proposal/file: {$orig}",
            'user_id'       => $actorId,
        ]);

        return $this->getDealDetail($dealId) ?? [];
    }

    private function getDefaultStageId(): int
    {
        $stage = $this->stageModel->where('is_active', 1)->orderBy('sort_order', 'ASC')->first();
        if ($stage === null) {
            throw new RuntimeException('No deal stages configured.');
        }

        return (int) $stage['id'];
    }
}
