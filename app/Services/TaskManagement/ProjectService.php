<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use App\Models\TaskManagement\ProjectModel;
use Config\Database;

class ProjectService
{
    public function __construct(
        private readonly ProjectModel $projects = new ProjectModel(),
        private readonly SequenceService $sequences = new SequenceService(),
        private readonly AuditService $audit = new AuditService(),
        private readonly MilestoneService $milestoneService = new MilestoneService()
    ) {
    }

    public function listProjects(int $tenantId, array $filters = [], ?int $userId = null, bool $canViewAll = true): array
    {
        $db = Database::connect();
        $builder = $db->table('tm_projects p')
            ->select('p.*, u.full_name as manager_name, d.name as department_name, c.name as company_name, cl.company_name as client_name, cl.client_code')
            ->join('users u', 'u.id = p.manager_id', 'left')
            ->join('tm_departments d', 'd.id = p.department_id', 'left')
            ->join('tm_companies c', 'c.id = p.company_id', 'left')
            ->join('clients cl', 'cl.id = p.client_id', 'left')
            ->where('p.tenant_id', $tenantId)
            ->where('p.deleted_at', null);

        if (! $canViewAll && $userId !== null) {
            $memberTable = $db->prefixTable('tm_project_members');
            $builder->groupStart()
                ->where('p.manager_id', $userId)
                ->orWhere('p.created_by', $userId)
                ->orWhere("p.id IN (SELECT project_id FROM {$memberTable} WHERE user_id = " . (int) $userId . ')')
                ->groupEnd();
        }

        if (! empty($filters['status'])) {
            $builder->where('p.status', $filters['status']);
        } elseif (empty($filters['include_archived'])) {
            $builder->where('p.status !=', 'Archived');
        }
        if (! empty($filters['project_type'])) {
            $builder->where('p.project_type', $filters['project_type']);
        }
        if (! empty($filters['department_id'])) {
            $builder->where('p.department_id', (int) $filters['department_id']);
        }
        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $builder->groupStart()
                ->like('p.project_code', $s)
                ->orLike('p.name', $s)
                ->orLike('p.customer_name', $s)
                ->groupEnd();
        }

        return $builder->orderBy('p.created_at', 'DESC')->get()->getResultArray();
    }

    public function create(int $tenantId, array $data, int $userId): array
    {
        $db = Database::connect();
        $db->transStart();

        $clientId = ! empty($data['client_id']) ? (int) $data['client_id'] : null;
        $customerName = trim((string) ($data['customer_name'] ?? ''));
        if ($clientId !== null && $customerName === '') {
            $clRow = $db->table('clients')->select('company_name')->where('id', $clientId)->get()->getRowArray();
            $customerName = (string) ($clRow['company_name'] ?? '');
        }

        $code = $this->sequences->nextCode('PRJ', $tenantId);
        $insert = [
            'tenant_id'         => $tenantId,
            'project_code'      => $code,
            'name'              => trim((string) ($data['name'] ?? '')),
            'description'       => $data['description'] ?? null,
            'project_type'      => $data['project_type'] ?? 'Client',
            'lead_id'           => ! empty($data['lead_id']) ? (int) $data['lead_id'] : null,
            'deal_id'           => ! empty($data['deal_id']) ? (int) $data['deal_id'] : null,
            'client_id'         => $clientId,
            'customer_name'     => $customerName !== '' ? $customerName : null,
            'company_id'        => ! empty($data['company_id']) ? (int) $data['company_id'] : null,
            'branch_id'         => ! empty($data['branch_id']) ? (int) $data['branch_id'] : null,
            'department_id'     => ! empty($data['department_id']) ? (int) $data['department_id'] : null,
            'manager_id'        => ! empty($data['manager_id']) ? (int) $data['manager_id'] : $userId,
            'start_date'        => ! empty($data['start_date']) ? $data['start_date'] : date('Y-m-d'),
            'expected_end_date' => ! empty($data['expected_end_date']) ? $data['expected_end_date'] : null,
            'estimated_hours'   => (float) ($data['estimated_hours'] ?? 0),
            'budget'            => (float) ($data['budget'] ?? 0),
            'priority'          => $data['priority'] ?? 'Medium',
            'status'            => $data['status'] ?? 'Active',
            'progress_percent'  => 0,
            'billing_type'      => $data['billing_type'] ?? 'Fixed Cost',
            'tags_text'         => $data['tags_text'] ?? null,
            'is_template'       => ! empty($data['is_template']) ? 1 : 0,
            'created_by'        => $userId,
        ];

        $this->projects->insert($insert);
        $projectId = (int) $this->projects->getInsertID();

        $members = array_unique(array_filter(array_map('intval', (array) ($data['member_ids'] ?? [$insert['manager_id']]))));
        foreach ($members as $mid) {
            $db->table('tm_project_members')->insert([
                'tenant_id'  => $tenantId,
                'project_id' => $projectId,
                'user_id'    => $mid,
                'role'       => $mid === (int) $insert['manager_id'] ? 'Project Manager' : 'Member',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        $this->audit->logTaskActivity(
            $tenantId,
            null,
            $projectId,
            null,
            $userId,
            'project_created',
            "Created project {$code}: {$insert['name']}"
        );

        $db->transComplete();

        return ['ok' => true, 'id' => $projectId, 'project' => $this->projects->find($projectId)];
    }

    public function update(int $tenantId, int $projectId, array $data, int $userId): array
    {
        $project = $this->projects->where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return ['ok' => false, 'message' => 'Project not found.'];
        }

        $fields = [
            'name', 'description', 'project_type', 'client_id', 'customer_name', 'company_id',
            'branch_id', 'department_id', 'manager_id', 'start_date', 'expected_end_date',
            'actual_end_date', 'estimated_hours', 'budget', 'priority', 'status',
            'billing_type', 'tags_text', 'is_template',
        ];
        $update = ['updated_by' => $userId];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $update[$f] = $data[$f] === '' ? null : $data[$f];
            }
        }
        if (! empty($update['client_id']) && empty(trim((string) ($update['customer_name'] ?? '')))) {
            $clRow = Database::connect()->table('clients')->select('company_name')->where('id', (int) $update['client_id'])->get()->getRowArray();
            if ($clRow) {
                $update['customer_name'] = $clRow['company_name'];
            }
        }
        $this->projects->update($projectId, $update);

        if (isset($data['member_ids']) && is_array($data['member_ids'])) {
            $db = Database::connect();
            $db->table('tm_project_members')->where('project_id', $projectId)->delete();
            $members = array_unique(array_filter(array_map('intval', $data['member_ids'])));
            foreach ($members as $mid) {
                $db->table('tm_project_members')->insert([
                    'tenant_id'  => $tenantId,
                    'project_id' => $projectId,
                    'user_id'    => $mid,
                    'role'       => $mid === (int) ($update['manager_id'] ?? $project['manager_id']) ? 'Project Manager' : 'Member',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }
        }

        $this->audit->logTaskActivity($tenantId, null, $projectId, null, $userId, 'project_updated', "Updated project {$project['project_code']}");

        return ['ok' => true, 'project' => $this->projects->find($projectId)];
    }

    public function archiveOrRestore(int $tenantId, int $projectId, bool $archive, int $userId): array
    {
        $project = $this->projects->where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return ['ok' => false, 'message' => 'Project not found.'];
        }
        $newStatus = $archive ? 'Archived' : 'Active';
        $this->projects->update($projectId, ['status' => $newStatus, 'updated_by' => $userId]);
        $this->audit->logTaskActivity($tenantId, null, $projectId, null, $userId, $archive ? 'project_archived' : 'project_restored', "Project {$project['project_code']} status -> {$newStatus}");
        return ['ok' => true, 'status' => $newStatus];
    }

    public function duplicateProject(int $tenantId, int $sourceProjectId, int $userId, ?string $newName = null): array
    {
        $source = $this->projects->where('tenant_id', $tenantId)->find($sourceProjectId);
        if (! $source) {
            return ['ok' => false, 'message' => 'Source project not found.'];
        }

        $copyData = $source;
        unset($copyData['id'], $copyData['project_code'], $copyData['created_at'], $copyData['updated_at'], $copyData['deleted_at']);
        $copyData['name']        = $newName ?: ($source['name'] . ' (Copy)');
        $copyData['status']      = 'Planned';
        $copyData['is_template'] = 0;

        $created = $this->create($tenantId, $copyData, $userId);
        $newProjectId = (int) $created['id'];

        // Copy milestones preserving order
        $milestones = $this->milestoneService->listByProject($tenantId, $sourceProjectId);
        $milestoneMap = [];
        foreach ($milestones as $m) {
            $res = $this->milestoneService->create($tenantId, $newProjectId, [
                'name'                => $m['name'],
                'description'         => $m['description'],
                'owner_id'            => $m['owner_id'],
                'estimated_hours'     => $m['estimated_hours'],
                'weight'              => $m['weight'],
                'completion_criteria' => $m['completion_criteria'],
                'deliverables'        => $m['deliverables'],
                'sort_order'          => $m['sort_order'],
            ], $userId);
            if (! empty($res['id'])) {
                $milestoneMap[(int) $m['id']] = (int) $res['id'];
            }
        }

        return ['ok' => true, 'id' => $newProjectId, 'project' => $this->projects->find($newProjectId), 'milestone_map' => $milestoneMap];
    }

    public function getProjectDetail(int $tenantId, int $projectId): ?array
    {
        $db = Database::connect();
        $project = $db->table('tm_projects p')
            ->select('p.*, u.full_name as manager_name, d.name as department_name, c.name as company_name, b.name as branch_name, cl.company_name as client_name, cl.client_code')
            ->join('users u', 'u.id = p.manager_id', 'left')
            ->join('tm_departments d', 'd.id = p.department_id', 'left')
            ->join('tm_companies c', 'c.id = p.company_id', 'left')
            ->join('tm_branches b', 'b.id = p.branch_id', 'left')
            ->join('clients cl', 'cl.id = p.client_id', 'left')
            ->where('p.tenant_id', $tenantId)
            ->where('p.id', $projectId)
            ->where('p.deleted_at', null)
            ->get()
            ->getRowArray();

        if (! $project) {
            return null;
        }

        $members = $db->table('tm_project_members pm')
            ->select('pm.*, u.full_name, u.username, ep.designation')
            ->join('users u', 'u.id = pm.user_id', 'inner')
            ->join('tm_employee_profiles ep', 'ep.user_id = pm.user_id', 'left')
            ->where('pm.project_id', $projectId)
            ->get()
            ->getResultArray();

        $milestones = $this->milestoneService->listByProject($tenantId, $projectId);

        $tasks = $db->table('tm_tasks t')
            ->select('t.*, u.full_name as assignee_name, m.name as milestone_name')
            ->join('users u', 'u.id = t.primary_assignee_id', 'left')
            ->join('tm_milestones m', 'm.id = t.milestone_id', 'left')
            ->where('t.tenant_id', $tenantId)
            ->where('t.project_id', $projectId)
            ->where('t.deleted_at', null)
            ->where('t.is_template', 0)
            ->orderBy('t.due_date', 'ASC')
            ->get()
            ->getResultArray();

        $timeLogs = $db->table('tm_time_entries te')
            ->select('te.*, u.full_name as user_name, t.task_code, t.title as task_title')
            ->join('users u', 'u.id = te.user_id', 'left')
            ->join('tm_tasks t', 't.id = te.task_id', 'left')
            ->where('te.tenant_id', $tenantId)
            ->where('te.project_id', $projectId)
            ->orderBy('te.work_date', 'DESC')
            ->limit(50)
            ->get()
            ->getResultArray();

        $files = $db->table('tm_task_attachments a')
            ->select('a.*, u.full_name as uploaded_by_name')
            ->join('users u', 'u.id = a.uploaded_by', 'left')
            ->where('a.tenant_id', $tenantId)
            ->where('a.project_id', $projectId)
            ->orderBy('a.created_at', 'DESC')
            ->get()
            ->getResultArray();

        $activities = $db->table('tm_task_activity_logs al')
            ->select('al.*, u.full_name as user_name')
            ->join('users u', 'u.id = al.user_id', 'left')
            ->where('al.tenant_id', $tenantId)
            ->where('al.project_id', $projectId)
            ->orderBy('al.created_at', 'DESC')
            ->limit(60)
            ->get()
            ->getResultArray();

        return [
            'project'    => $project,
            'members'    => $members,
            'milestones' => $milestones,
            'tasks'      => $tasks,
            'time_logs'  => $timeLogs,
            'files'      => $files,
            'activities' => $activities,
        ];
    }

    public function recalculateProgress(int $tenantId, int $projectId): int
    {
        $db = Database::connect();
        $project = $this->projects->where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return 0;
        }

        $tasks = $db->table('tm_tasks')
            ->select('status, progress_percent')
            ->where('tenant_id', $tenantId)
            ->where('project_id', $projectId)
            ->where('deleted_at', null)
            ->where('is_template', 0)
            ->where('parent_task_id', null)
            ->get()
            ->getResultArray();

        $pct = 0;
        if ($tasks !== []) {
            $sum = 0.0;
            $done = 0;
            foreach ($tasks as $t) {
                $isDone = in_array($t['status'], ['Completed', 'Approved'], true);
                if ($isDone) {
                    $done++;
                }
                $sum += $isDone ? 100.0 : (float) $t['progress_percent'];
            }
            $pct = (int) round($sum / count($tasks));
            $update = ['progress_percent' => $pct];
            if ($done === count($tasks) && $project['status'] === 'Active') {
                $update['status'] = 'Completed';
                $update['actual_end_date'] = date('Y-m-d');
            }
            $this->projects->update($projectId, $update);
        }

        return $pct;
    }
}
