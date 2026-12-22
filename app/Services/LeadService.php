<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DistrictModel;
use App\Models\FollowUpModel;
use App\Models\LeadModel;
use App\Models\LeadNoteModel;
use App\Models\LeadTypeModel;
use App\Models\ProductModel;
use App\Models\StateModel;
use App\Models\VolumeModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class LeadService
{
    private BaseConnection $db;
    private LeadModel $leadModel;
    private ActivityLogService $activityLog;

    /**
     * Whitelisted DataTable sort columns mapping column index/name to SQL column.
     */
    private const SORT_WHITELIST = [
        'lead_code'      => 'l.lead_code',
        'company_name'   => 'l.company_name',
        'phone_number'   => 'l.phone_number',
        'contact_person' => 'l.contact_person',
        'state_name'     => 's.name',
        'district_name'  => 'd.name',
        'email'          => 'l.email',
        'lead_type_name' => 'lt.name',
        'meeting_type'   => 'l.meeting_type',
        'volume_name'    => 'v.name',
        'product_name'   => 'p.name',
        'created_at'     => 'l.created_at',
    ];

    public function __construct()
    {
        $this->db          = db_connect();
        $this->leadModel   = model(LeadModel::class);
        $this->activityLog = new ActivityLogService();
    }

    /**
     * Generate next unique Lead ID (e.g. GLX-LD-00001) safely inside transaction.
     */
    public function generateNextLeadCode(): string
    {
        $prefix = (string) (setting('Crm.leadPrefix') ?: 'GLX-LD-');
        $now    = date('Y-m-d H:i:s');

        if ($this->db->getPlatform() === 'MySQLi') {
            $row = $this->db->query(
                "SELECT last_number FROM lead_sequences WHERE seq_key = 'lead_code' FOR UPDATE"
            )->getRowArray();
        } else {
            $row = $this->db->table('lead_sequences')
                ->where('seq_key', 'lead_code')
                ->get()
                ->getRowArray();
        }

        if ($row === null) {
            $maxRow  = $this->db->table('leads')->selectMax('id')->get()->getRowArray();
            $nextNum = ((int) ($maxRow['id'] ?? 0)) + 1;
            $this->db->table('lead_sequences')->insert([
                'seq_key'     => 'lead_code',
                'last_number' => $nextNum,
                'updated_at'  => $now,
            ]);
        } else {
            $nextNum = ((int) $row['last_number']) + 1;
            $this->db->table('lead_sequences')
                ->where('seq_key', 'lead_code')
                ->update([
                    'last_number' => $nextNum,
                    'updated_at'  => $now,
                ]);
        }

        $code = sprintf('%s%05d', $prefix, $nextNum);

        // Guard against manual gaps
        while ($this->db->table('leads')->where('lead_code', $code)->countAllResults() > 0) {
            $nextNum++;
            $this->db->table('lead_sequences')
                ->where('seq_key', 'lead_code')
                ->update(['last_number' => $nextNum, 'updated_at' => $now]);
            $code = sprintf('%s%05d', $prefix, $nextNum);
        }

        return $code;
    }

    /**
     * Create lead (plus optional initial follow-up & note) inside transaction.
     *
     * @return array<string, mixed>
     */
    public function createLead(array $input, int $actorId): array
    {
        $this->db->transBegin();
        try {
            $leadCode = $this->generateNextLeadCode();

            $leadData = [
                'lead_code'        => $leadCode,
                'company_name'     => trim((string) $input['company_name']),
                'phone_number'     => trim((string) $input['phone_number']),
                'contact_person'   => $this->nullIfEmpty($input['contact_person'] ?? null),
                'email'            => $this->nullIfEmpty($input['email'] ?? null),
                'state_id'         => ! empty($input['state_id']) ? (int) $input['state_id'] : null,
                'district_id'      => ! empty($input['district_id']) ? (int) $input['district_id'] : null,
                'lead_type_id'     => (int) $input['lead_type_id'],
                'meeting_type'     => $input['meeting_type'] ?? 'Online',
                'volume_id'        => ! empty($input['volume_id']) ? (int) $input['volume_id'] : null,
                'product_id'       => ! empty($input['product_id']) ? (int) $input['product_id'] : null,
                'assigned_user_id' => ! empty($input['assigned_user_id']) ? (int) $input['assigned_user_id'] : $actorId,
                'created_by'       => $actorId,
            ];

            $leadId = (int) $this->leadModel->insert($leadData, true);
            if ($leadId <= 0) {
                throw new RuntimeException('Failed to insert lead record.');
            }

            // Optional initial follow-up
            if (! empty($input['follow_up_date'])) {
                model(FollowUpModel::class)->insert([
                    'lead_id'          => $leadId,
                    'follow_up_date'   => $input['follow_up_date'],
                    'follow_up_time'   => ! empty($input['follow_up_time']) ? $input['follow_up_time'] : null,
                    'assigned_user_id' => ! empty($input['followup_assigned_user_id'])
                        ? (int) $input['followup_assigned_user_id']
                        : $leadData['assigned_user_id'],
                    'status'           => $input['follow_up_status'] ?? 'Pending',
                    'notes'            => $this->nullIfEmpty($input['notes'] ?? null),
                    'completed_at'     => ($input['follow_up_status'] ?? '') === 'Completed' ? date('Y-m-d H:i:s') : null,
                    'created_by'       => $actorId,
                ]);
            }

            // Optional initial note
            if (! empty($input['notes']) && trim((string) $input['notes']) !== '') {
                model(LeadNoteModel::class)->insert([
                    'lead_id'    => $leadId,
                    'note'       => trim((string) $input['notes']),
                    'created_by' => $actorId,
                ]);
            }

            $this->activityLog->log(
                'leads',
                'created',
                "Created lead {$leadCode} ({$leadData['company_name']})",
                $leadId,
                $actorId
            );

            if ($leadData['assigned_user_id'] !== null && $leadData['assigned_user_id'] !== $actorId) {
                $this->activityLog->notify(
                    (int) $leadData['assigned_user_id'],
                    'New Lead Assigned',
                    "{$leadData['company_name']} ({$leadCode}) has been assigned to you.",
                    '/leads/view/' . $leadId,
                    'info'
                );
            }

            $this->db->transCommit();

            $createdLead = $this->leadModel->findWithRelations($leadId) ?? ['id' => $leadId, 'lead_code' => $leadCode];

            // Fire Meeting Automation triggers post-commit (non-blocking)
            try {
                $auto = new \App\Services\Meetings\MeetingAutomationService();
                $tid  = (int) ($createdLead['tenant_id'] ?? 1);
                $auto->evaluateLeadTrigger($tid, 'lead_created', $createdLead, [], $actorId);
                if (! empty($leadData['assigned_user_id'])) {
                    $auto->evaluateLeadTrigger($tid, 'lead_assigned', $createdLead, [], $actorId);
                }
            } catch (\Throwable $e) {
                log_message('warning', 'Meeting automation trigger failed after lead_created: ' . $e->getMessage());
            }

            return $createdLead;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Update an existing lead inside transaction.
     *
     * @return array<string, mixed>
     */
    public function updateLead(int $id, array $input, int $actorId): array
    {
        $existing = $this->leadModel->find($id);
        if ($existing === null) {
            throw new RuntimeException('Lead not found.');
        }

        $this->db->transBegin();
        try {
            $updateData = [
                'company_name'     => trim((string) $input['company_name']),
                'phone_number'     => trim((string) $input['phone_number']),
                'contact_person'   => $this->nullIfEmpty($input['contact_person'] ?? null),
                'email'            => $this->nullIfEmpty($input['email'] ?? null),
                'state_id'         => ! empty($input['state_id']) ? (int) $input['state_id'] : null,
                'district_id'      => ! empty($input['district_id']) ? (int) $input['district_id'] : null,
                'lead_type_id'     => (int) $input['lead_type_id'],
                'meeting_type'     => $input['meeting_type'] ?? $existing['meeting_type'],
                'volume_id'        => ! empty($input['volume_id']) ? (int) $input['volume_id'] : null,
                'product_id'       => ! empty($input['product_id']) ? (int) $input['product_id'] : null,
                'assigned_user_id' => ! empty($input['assigned_user_id']) ? (int) $input['assigned_user_id'] : $existing['assigned_user_id'],
            ];

            $this->leadModel->update($id, $updateData);

            $this->activityLog->log(
                'leads',
                'updated',
                "Updated lead {$existing['lead_code']} ({$updateData['company_name']})",
                $id,
                $actorId
            );

            $this->db->transCommit();

            $updatedLead = $this->leadModel->findWithRelations($id) ?? [];

            // Fire Meeting Automation triggers post-commit (non-blocking)
            try {
                $auto = new \App\Services\Meetings\MeetingAutomationService();
                $tid  = (int) ($updatedLead['tenant_id'] ?? 1);
                if (! empty($updateData['assigned_user_id']) && (int) $updateData['assigned_user_id'] !== (int) ($existing['assigned_user_id'] ?? 0)) {
                    $auto->evaluateLeadTrigger($tid, 'lead_assigned', $updatedLead, [], $actorId);
                }
                if (! empty($input['lead_status']) && (string) $input['lead_status'] !== (string) ($existing['lead_status'] ?? '')) {
                    $auto->evaluateLeadTrigger($tid, 'lead_status_changed', $updatedLead, [], $actorId);
                }
            } catch (\Throwable $e) {
                log_message('warning', 'Meeting automation trigger failed after lead_updated: ' . $e->getMessage());
            }

            return $updatedLead;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function deleteLead(int $id, int $actorId): void
    {
        $existing = $this->leadModel->find($id);
        if ($existing === null) {
            throw new RuntimeException('Lead not found.');
        }

        $this->db->transBegin();
        try {
            $this->leadModel->delete($id);
            $this->activityLog->log(
                'leads',
                'deleted',
                "Soft-deleted lead {$existing['lead_code']} ({$existing['company_name']})",
                $id,
                $actorId
            );
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function bulkAction(string $action, array $ids, ?int $assignedUserId, int $actorId): int
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($v) => $v > 0)));
        if ($cleanIds === []) {
            return 0;
        }

        $this->db->transBegin();
        try {
            $affected = 0;
            if ($action === 'delete') {
                foreach ($cleanIds as $id) {
                    if ($this->leadModel->delete($id)) {
                        $affected++;
                    }
                }
                $this->activityLog->log('leads', 'bulk_deleted', "Bulk soft-deleted {$affected} lead(s)", null, $actorId, ['ids' => $cleanIds]);
            } elseif ($action === 'assign' && $assignedUserId !== null) {
                $this->db->table('leads')
                    ->whereIn('id', $cleanIds)
                    ->where('deleted_at', null)
                    ->update(['assigned_user_id' => $assignedUserId, 'updated_at' => date('Y-m-d H:i:s')]);
                $affected = $this->db->affectedRows();
                $this->activityLog->log('leads', 'bulk_assigned', "Bulk assigned {$affected} lead(s) to user #{$assignedUserId}", null, $actorId, ['ids' => $cleanIds]);
            }
            $this->db->transCommit();

            return $affected;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /**
     * Validate relational master and location references.
     *
     * @return array<string, string>
     */
    public function validateRelations(array $input, bool $allowInactiveOnEdit = false, ?array $existing = null): array
    {
        $errors = [];

        $leadTypeId = (int) ($input['lead_type_id'] ?? 0);
        if ($leadTypeId <= 0) {
            $errors['lead_type_id'] = 'Please select a Lead Type.';
        } else {
            $lt = model(LeadTypeModel::class)->find($leadTypeId);
            if ($lt === null || (! $allowInactiveOnEdit && (int) $lt['is_active'] !== 1 && ($existing['lead_type_id'] ?? null) != $leadTypeId)) {
                $errors['lead_type_id'] = 'Selected Lead Type is invalid or inactive.';
            }
        }

        if (! empty($input['volume_id'])) {
            $volId = (int) $input['volume_id'];
            $vol   = model(VolumeModel::class)->find($volId);
            if ($vol === null || (! $allowInactiveOnEdit && (int) $vol['is_active'] !== 1 && ($existing['volume_id'] ?? null) != $volId)) {
                $errors['volume_id'] = 'Selected Volume is invalid or inactive.';
            }
        }

        if (! empty($input['product_id'])) {
            $prodId = (int) $input['product_id'];
            $prod   = model(ProductModel::class)->find($prodId);
            if ($prod === null || (! $allowInactiveOnEdit && (int) $prod['is_active'] !== 1 && ($existing['product_id'] ?? null) != $prodId)) {
                $errors['product_id'] = 'Selected Product is invalid or inactive.';
            }
        }

        if (! empty($input['state_id'])) {
            $stateId = (int) $input['state_id'];
            if (model(StateModel::class)->find($stateId) === null) {
                $errors['state_id'] = 'Selected State is invalid.';
            } elseif (! empty($input['district_id'])) {
                $districtId = (int) $input['district_id'];
                if (! model(DistrictModel::class)->belongsToState($districtId, $stateId)) {
                    $errors['district_id'] = 'Selected District does not belong to the chosen State.';
                }
            }
        } elseif (! empty($input['district_id'])) {
            $errors['state_id'] = 'Please select a State before selecting a District.';
        }

        return $errors;
    }

    /**
     * Server-side DataTables processor with whitelisted sorting and filters.
     *
     * @return array<string, mixed>
     */
    public function getDataTableResult(array $params): array
    {
        $draw   = (int) ($params['draw'] ?? 1);
        $start  = max(0, (int) ($params['start'] ?? 0));
        $length = (int) ($params['length'] ?? 25);
        if (! in_array($length, [10, 25, 50, 100], true)) {
            $length = 25;
        }

        $totalCount = $this->db->table('leads')->where('deleted_at', null)->countAllResults();

        $builder = $this->baseListBuilder($params);
        $filteredCount = $builder->countAllResults(false);

        // Whitelisted sorting
        $orderColKey = (string) ($params['sort_col'] ?? 'created_at');
        $orderDir    = strtolower((string) ($params['sort_dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';

        if (! empty($params['order'][0]['column']) && ! empty($params['columns'])) {
            $colIdx  = (int) $params['order'][0]['column'];
            $colData = (string) ($params['columns'][$colIdx]['data'] ?? '');
            if (isset(self::SORT_WHITELIST[$colData])) {
                $orderColKey = $colData;
                $orderDir    = strtolower((string) ($params['order'][0]['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
            }
        }

        $sortColumn = self::SORT_WHITELIST[$orderColKey] ?? 'l.created_at';
        $builder->orderBy($sortColumn, $orderDir)->orderBy('l.id', 'DESC');
        $builder->limit($length, $start);

        $rows = $builder->get()->getResultArray();

        return [
            'draw'            => $draw,
            'recordsTotal'    => $totalCount,
            'recordsFiltered' => $filteredCount,
            'data'            => $rows,
        ];
    }

    /**
     * Get filtered leads for Export / Reports.
     *
     * @return list<array<string, mixed>>
     */
    public function getFilteredLeads(array $filters, int $limit = 5000): array
    {
        return $this->baseListBuilder($filters)
            ->orderBy('l.created_at', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    private function baseListBuilder(array $filters): BaseBuilder
    {
        $fuTable       = $this->db->prefixTable('follow_ups');
        $notesTable    = $this->db->prefixTable('lead_notes');
        $cmTable       = $this->db->prefixTable('crm_meetings');
        $fuCountSub    = "(SELECT COUNT(*) FROM {$fuTable} fu WHERE fu.lead_id = l.id)";
        $latestNoteSub = "(SELECT ln.note FROM {$notesTable} ln WHERE ln.lead_id = l.id ORDER BY ln.id DESC LIMIT 1)";
        $nextMtgIdSub  = "(SELECT cm.id FROM {$cmTable} cm WHERE cm.lead_id = l.id AND cm.deleted_at IS NULL AND cm.meeting_status IN ('Scheduled','Rescheduled','Pending Confirmation') ORDER BY cm.start_datetime ASC LIMIT 1)";
        $nextMtgAtSub  = "(SELECT cm.start_datetime FROM {$cmTable} cm WHERE cm.lead_id = l.id AND cm.deleted_at IS NULL AND cm.meeting_status IN ('Scheduled','Rescheduled','Pending Confirmation') ORDER BY cm.start_datetime ASC LIMIT 1)";
        $nextMtgStSub  = "(SELECT cm.meeting_status FROM {$cmTable} cm WHERE cm.lead_id = l.id AND cm.deleted_at IS NULL AND cm.meeting_status IN ('Scheduled','Rescheduled','Pending Confirmation') ORDER BY cm.start_datetime ASC LIMIT 1)";
        $nextMtgUrlSub = "(SELECT cm.google_meet_link FROM {$cmTable} cm WHERE cm.lead_id = l.id AND cm.deleted_at IS NULL AND cm.meeting_status IN ('Scheduled','Rescheduled','Pending Confirmation') ORDER BY cm.start_datetime ASC LIMIT 1)";

        $builder = $this->db->table('leads l')
            ->select(
                'l.id, l.lead_code, l.company_name, l.phone_number, l.whatsapp_number, l.contact_person, l.email, ' .
                'l.meeting_type, l.created_at, l.assigned_user_id, l.lead_status, l.converted_deal_id, l.external_provider, ' .
                'l.state_id, l.district_id, l.lead_type_id, l.volume_id, l.product_id, ' .
                's.name AS state_name, d.name AS district_name, ' .
                'lt.name AS lead_type_name, lt.color AS lead_type_color, ' .
                'v.name AS volume_name, p.name AS product_name, p.product_code, ' .
                'u.full_name AS assigned_user_name, ' .
                "{$fuCountSub} AS follow_up_count, {$latestNoteSub} AS latest_note, " .
                "{$nextMtgIdSub} AS next_meeting_id, {$nextMtgAtSub} AS next_meeting_at, {$nextMtgStSub} AS next_meeting_status, {$nextMtgUrlSub} AS next_meeting_link",
                false
            )
            ->join('states s', 's.id = l.state_id', 'left')
            ->join('districts d', 'd.id = l.district_id', 'left')
            ->join('lead_types lt', 'lt.id = l.lead_type_id', 'left')
            ->join('volumes v', 'v.id = l.volume_id', 'left')
            ->join('products p', 'p.id = l.product_id', 'left')
            ->join('users u', 'u.id = l.assigned_user_id', 'left')
            ->where('l.deleted_at', null);

        $search = trim((string) ($filters['search_text'] ?? $filters['search']['value'] ?? ''));
        if ($search !== '') {
            $builder->groupStart()
                ->like('l.lead_code', $search)
                ->orLike('l.company_name', $search)
                ->orLike('l.phone_number', $search)
                ->orLike('l.contact_person', $search)
                ->orLike('l.email', $search)
                ->groupEnd();
        }

        if (! empty($filters['state_id'])) {
            $builder->where('l.state_id', (int) $filters['state_id']);
        }
        if (! empty($filters['district_id'])) {
            $builder->where('l.district_id', (int) $filters['district_id']);
        }
        if (! empty($filters['lead_type_id'])) {
            $builder->where('l.lead_type_id', (int) $filters['lead_type_id']);
        }
        if (! empty($filters['meeting_type'])) {
            $builder->where('l.meeting_type', (string) $filters['meeting_type']);
        }
        if (! empty($filters['volume_id'])) {
            $builder->where('l.volume_id', (int) $filters['volume_id']);
        }
        if (! empty($filters['product_id'])) {
            $builder->where('l.product_id', (int) $filters['product_id']);
        }
        if (! empty($filters['assigned_user_id'])) {
            $builder->where('l.assigned_user_id', (int) $filters['assigned_user_id']);
        }
        if (! empty($filters['date_from'])) {
            $builder->where('l.created_at >=', $filters['date_from'] . ' 00:00:00');
        }
        if (! empty($filters['date_to'])) {
            $builder->where('l.created_at <=', $filters['date_to'] . ' 23:59:59');
        }

        return $builder;
    }

    private function nullIfEmpty(mixed $val): ?string
    {
        $s = trim((string) ($val ?? ''));

        return $s === '' ? null : $s;
    }
}
