<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use App\Models\Hrm\OnboardingRecordModel;
use App\Services\TaskManagement\TaskService;
use Config\Database;

class OnboardingService
{
    public function __construct(
        private readonly OnboardingRecordModel $records = new OnboardingRecordModel(),
        private readonly AuditService $audit = new AuditService(),
        private readonly NotificationService $notifications = new NotificationService()
    ) {
    }

    public function getDashboard(int $tenantId): array
    {
        $db = Database::connect();
        $today = date('Y-m-d');
        $recs = $db->table('hr_onboarding_records r')
            ->select('r.*, e.employee_code, e.full_name, e.date_of_joining, e.status as emp_status, d.name as department_name')
            ->join('hr_employees e', 'e.id = r.employee_id', 'inner')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->where('r.tenant_id', $tenantId)
            ->orderBy('r.id', 'DESC')
            ->get()
            ->getResultArray();

        return [
            'kpis' => [
                'total_new_joiners' => $db->table('hr_employees')->where('tenant_id', $tenantId)->where('date_of_joining >=', date('Y-m-01'))->where('deleted_at', null)->countAllResults(),
                'pending'           => count(array_filter($recs, static fn ($r) => $r['status'] === 'Pending')),
                'in_progress'       => count(array_filter($recs, static fn ($r) => $r['status'] === 'In Progress')),
                'completed'         => count(array_filter($recs, static fn ($r) => $r['status'] === 'Completed')),
                'overdue_tasks'     => $db->table('hr_onboarding_tasks')->where('tenant_id', $tenantId)->where('status !=', 'Completed')->where('due_date <', $today)->countAllResults(),
                'pending_docs'      => $db->table('hr_employee_documents')->where('tenant_id', $tenantId)->where('verified_status', 'Pending')->countAllResults(),
            ],
            'records' => $recs,
        ];
    }

    public function startOnboarding(int $tenantId, int $employeeId, int $templateId, int $actorUserId): array
    {
        $db = Database::connect();
        $emp = $db->table('hr_employees')->where('id', $employeeId)->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $emp) {
            return ['ok' => false, 'message' => 'Employee not found.'];
        }

        $now = date('Y-m-d H:i:s');
        $existing = $this->records->where('employee_id', $employeeId)->first();
        if ($existing) {
            return ['ok' => true, 'id' => (int) $existing['id']];
        }

        $this->records->insert([
            'tenant_id'        => $tenantId,
            'employee_id'      => $employeeId,
            'template_id'      => $templateId,
            'status'           => 'In Progress',
            'progress_percent' => 0,
            'started_at'       => $now,
        ]);
        $obId = (int) $this->records->getInsertID();

        $tplTasks = $db->table('hr_onboarding_template_tasks')->where('template_id', $templateId)->orderBy('sort_order', 'ASC')->get()->getResultArray();
        $taskSvc = new TaskService();
        $doj = $emp['date_of_joining'] ?: date('Y-m-d');

        foreach ($tplTasks as $tt) {
            $dueDate = date('Y-m-d', strtotime($doj . ' +' . (int) $tt['due_offset_days'] . ' days'));
            $tmTaskId = null;
            // Sync onboarding task directly into existing CRM Task Manager
            $createdTm = $taskSvc->createTask($tenantId, [
                'title'               => '[Onboarding] ' . $emp['employee_code'] . ': ' . $tt['title'],
                'description'         => $tt['description'],
                'task_type'           => 'Internal Operations',
                'department_id'       => $emp['department_id'],
                'primary_assignee_id' => ! empty($emp['user_id']) ? (int) $emp['user_id'] : $actorUserId,
                'due_date'            => $dueDate,
                'priority'            => 'High',
            ], $actorUserId);
            if (! empty($createdTm['ok'])) {
                $tmTaskId = (int) $createdTm['id'];
            }

            $db->table('hr_onboarding_tasks')->insert([
                'tenant_id'        => $tenantId,
                'onboarding_id'    => $obId,
                'employee_id'      => $employeeId,
                'tm_task_id'       => $tmTaskId,
                'title'            => $tt['title'],
                'description'      => $tt['description'],
                'assigned_role'    => $tt['assigned_role'],
                'assigned_user_id' => ! empty($emp['user_id']) ? (int) $emp['user_id'] : $actorUserId,
                'due_date'         => $dueDate,
                'is_mandatory'     => (int) $tt['is_mandatory'],
                'status'           => 'Pending',
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
        }

        // Create probation review tracker if probation > 0
        if ((int) ($emp['probation_months'] ?? 0) > 0 && ! empty($emp['probation_end_date'])) {
            $db->table('hr_probation_reviews')->insert([
                'tenant_id'            => $tenantId,
                'employee_id'          => $employeeId,
                'probation_start_date' => $doj,
                'probation_end_date'   => $emp['probation_end_date'],
                'decision'             => 'Pending',
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
        }

        $this->notifications->notifyEmployee($employeeId, 'Welcome to Onboarding', 'Your onboarding checklist is ready.', '/hr/ess');
        return ['ok' => true, 'id' => $obId];
    }

    public function completeTask(int $tenantId, int $taskId, int $actorUserId, ?string $notes = null): array
    {
        $db = Database::connect();
        $task = $db->table('hr_onboarding_tasks')->where('id', $taskId)->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $task) {
            return ['ok' => false, 'message' => 'Onboarding task not found.'];
        }
        $now = date('Y-m-d H:i:s');
        $db->table('hr_onboarding_tasks')->where('id', $taskId)->update([
            'status'       => 'Completed',
            'completed_at' => $now,
            'completed_by' => $actorUserId,
            'notes'        => $notes ?? $task['notes'],
            'updated_at'   => $now,
        ]);

        if (! empty($task['tm_task_id'])) {
            (new TaskService())->changeStatus($tenantId, (int) $task['tm_task_id'], 'Completed', $actorUserId, 'Completed via HR Onboarding', null, true);
        }

        $all = $db->table('hr_onboarding_tasks')->where('onboarding_id', (int) $task['onboarding_id'])->get()->getResultArray();
        $done = count(array_filter($all, static fn ($r) => $r['status'] === 'Completed'));
        $pct = $all !== [] ? (int) round(($done / count($all)) * 100) : 100;

        $update = ['progress_percent' => $pct];
        if ($pct === 100) {
            $update['status'] = 'Completed';
            $update['completed_at'] = $now;
            $update['approved_by'] = $actorUserId;
        }
        $this->records->update((int) $task['onboarding_id'], $update);

        return ['ok' => true, 'progress_percent' => $pct];
    }

    public function decideProbation(int $tenantId, int $reviewId, array $data, int $actorUserId): array
    {
        $db = Database::connect();
        $rev = $db->table('hr_probation_reviews')->where('id', $reviewId)->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $rev) {
            return ['ok' => false, 'message' => 'Probation record not found.'];
        }
        $decision = $data['decision'] ?? 'Confirmed';
        $now = date('Y-m-d H:i:s');

        $db->table('hr_probation_reviews')->where('id', $reviewId)->update([
            'decision'         => $decision,
            'manager_feedback' => $data['manager_feedback'] ?? $rev['manager_feedback'],
            'hr_notes'         => $data['hr_notes'] ?? null,
            'extended_until'   => $decision === 'Extended' ? ($data['extended_until'] ?? null) : null,
            'approved_by'      => $actorUserId,
            'decided_at'       => $now,
            'updated_at'       => $now,
        ]);

        if ($decision === 'Confirmed') {
            $db->table('hr_employees')->where('id', (int) $rev['employee_id'])->update([
                'status'            => 'Active',
                'confirmation_date' => date('Y-m-d'),
                'updated_at'        => $now,
            ]);
            $this->audit->recordEmployeeHistory($tenantId, (int) $rev['employee_id'], 'confirmed', 'Probation confirmed', [], ['confirmation_date' => date('Y-m-d')], $actorUserId);
            $this->notifications->notifyEmployee((int) $rev['employee_id'], 'Probation Confirmed', 'Congratulations! Your employment status is now Active.');
        } elseif ($decision === 'Extended' && ! empty($data['extended_until'])) {
            $db->table('hr_employees')->where('id', (int) $rev['employee_id'])->update([
                'probation_end_date' => $data['extended_until'],
                'status'             => 'Probation',
                'updated_at'         => $now,
            ]);
        }

        return ['ok' => true];
    }
}
