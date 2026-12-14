<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use App\Models\TaskManagement\RecurrenceRuleModel;
use Config\Database;

class RecurrenceService
{
    public function __construct(
        private readonly RecurrenceRuleModel $rules = new RecurrenceRuleModel()
    ) {
    }

    public function listRules(int $tenantId): array
    {
        return $this->rules->where('tenant_id', $tenantId)->orderBy('created_at', 'DESC')->findAll();
    }

    public function createRule(int $tenantId, array $data, int $userId): array
    {
        $payload = [
            'title'               => trim((string) ($data['title'] ?? '')),
            'description'         => $data['description'] ?? null,
            'task_type'           => 'Recurring Task',
            'project_id'          => ! empty($data['project_id']) ? (int) $data['project_id'] : null,
            'milestone_id'        => ! empty($data['milestone_id']) ? (int) $data['milestone_id'] : null,
            'department_id'       => ! empty($data['department_id']) ? (int) $data['department_id'] : null,
            'primary_assignee_id' => ! empty($data['primary_assignee_id']) ? (int) $data['primary_assignee_id'] : null,
            'priority'            => $data['priority'] ?? 'Medium',
            'estimated_hours'     => (float) ($data['estimated_hours'] ?? 1.0),
            'approval_required'   => ! empty($data['approval_required']) ? 1 : 0,
        ];

        $startDate = $data['start_date'] ?? date('Y-m-d');
        $this->rules->insert([
            'tenant_id'             => $tenantId,
            'title'                 => $payload['title'],
            'template_payload_json' => json_encode($payload),
            'frequency'             => $data['frequency'] ?? 'weekly',
            'interval_value'        => max(1, (int) ($data['interval_value'] ?? 1)),
            'weekdays_json'         => ! empty($data['weekdays']) ? json_encode((array) $data['weekdays']) : null,
            'working_day_rule'      => $data['working_day_rule'] ?? 'none',
            'start_date'            => $startDate,
            'end_date'              => ! empty($data['end_date']) ? $data['end_date'] : null,
            'max_occurrences'       => ! empty($data['max_occurrences']) ? (int) $data['max_occurrences'] : null,
            'due_offset_days'       => max(0, (int) ($data['due_offset_days'] ?? 1)),
            'holiday_policy'        => $data['holiday_policy'] ?? 'skip_to_next_working',
            'missed_policy'         => $data['missed_policy'] ?? 'generate_latest',
            'status'                => 'Active',
            'occurrences_generated' => 0,
            'next_run_date'         => $startDate,
            'created_by'            => $userId,
        ]);

        $id = (int) $this->rules->getInsertID();
        return ['ok' => true, 'id' => $id, 'rule' => $this->rules->find($id)];
    }

    public function updateStatus(int $tenantId, int $ruleId, string $status): array
    {
        $rule = $this->rules->where('tenant_id', $tenantId)->find($ruleId);
        if (! $rule) {
            return ['ok' => false, 'message' => 'Recurrence rule not found.'];
        }
        if (! in_array($status, ['Active', 'Paused', 'Cancelled'], true)) {
            return ['ok' => false, 'message' => 'Invalid status.'];
        }
        $this->rules->update($ruleId, ['status' => $status]);
        return ['ok' => true, 'rule' => $this->rules->find($ruleId)];
    }

    /**
     * Generates recurring task instances idempotently up to $asOfDate (defaults to today).
     */
    public function generateDueInstances(?string $asOfDate = null, ?TaskService $taskService = null): int
    {
        $db = Database::connect();
        $today = $asOfDate ?: date('Y-m-d');
        $taskService ??= new TaskService();

        $activeRules = $this->rules
            ->where('status', 'Active')
            ->where('next_run_date <=', $today)
            ->findAll();

        $generated = 0;

        foreach ($activeRules as $rule) {
            $ruleId   = (int) $rule['id'];
            $tenantId = (int) $rule['tenant_id'];
            $runDate  = (string) $rule['next_run_date'];

            if (! empty($rule['end_date']) && $runDate > $rule['end_date']) {
                $this->rules->update($ruleId, ['status' => 'Completed']);
                continue;
            }
            if (! empty($rule['max_occurrences']) && (int) $rule['occurrences_generated'] >= (int) $rule['max_occurrences']) {
                $this->rules->update($ruleId, ['status' => 'Completed']);
                continue;
            }

            // Adjust date for holiday policy if needed
            $effectiveDate = $this->applyHolidayPolicy($db, $tenantId, $runDate, (string) $rule['holiday_policy']);
            if ($effectiveDate === null) {
                // Skip this occurrence completely and advance next_run_date
                $nextRun = $this->computeNextRunDate($rule, $runDate);
                $this->rules->update($ruleId, ['next_run_date' => $nextRun]);
                continue;
            }

            // Idempotency guard via unique (rule_id, occurrence_date)
            $existingInst = $db->table('tm_task_recurrence_instances')
                ->where('rule_id', $ruleId)
                ->where('occurrence_date', $effectiveDate)
                ->get()
                ->getRowArray();

            if (! $existingInst) {
                $payload = json_decode((string) $rule['template_payload_json'], true) ?: [];
                $payload['task_type'] = 'Recurring Task';
                $payload['recurrence_rule_id'] = $ruleId;
                $payload['planned_start_date'] = $effectiveDate;
                $payload['due_date'] = date('Y-m-d', strtotime($effectiveDate . ' +' . (int) $rule['due_offset_days'] . ' days'));
                $payload['status'] = ! empty($payload['primary_assignee_id']) ? 'Assigned' : 'Draft';

                $created = $taskService->createTask($tenantId, $payload, (int) ($rule['created_by'] ?? 1));
                if (! empty($created['ok']) && ! empty($created['id'])) {
                    $occNum = ((int) $rule['occurrences_generated']) + 1;
                    $db->table('tm_task_recurrence_instances')->insert([
                        'tenant_id'         => $tenantId,
                        'rule_id'           => $ruleId,
                        'task_id'           => (int) $created['id'],
                        'occurrence_date'   => $effectiveDate,
                        'occurrence_number' => $occNum,
                        'created_at'        => date('Y-m-d H:i:s'),
                    ]);

                    $nextRun = $this->computeNextRunDate($rule, $runDate);
                    $update = [
                        'occurrences_generated' => $occNum,
                        'last_generated_at'     => date('Y-m-d H:i:s'),
                        'next_run_date'         => $nextRun,
                    ];
                    if (! empty($rule['max_occurrences']) && $occNum >= (int) $rule['max_occurrences']) {
                        $update['status'] = 'Completed';
                    }
                    $this->rules->update($ruleId, $update);
                    $generated++;
                }
            } else {
                // Already generated for this occurrence date; simply ensure next_run_date advances
                $nextRun = $this->computeNextRunDate($rule, $runDate);
                $this->rules->update($ruleId, ['next_run_date' => $nextRun]);
            }
        }

        return $generated;
    }

    private function applyHolidayPolicy($db, int $tenantId, string $date, string $policy): ?string
    {
        if ($policy === 'run_anyway') {
            return $date;
        }

        $isOff = static function (string $d) use ($db, $tenantId): bool {
            if ((int) date('w', strtotime($d)) === 0) {
                return true;
            }
            return $db->table('tm_holidays')
                ->where('tenant_id', $tenantId)
                ->where('holiday_date', $d)
                ->where('is_optional', 0)
                ->countAllResults() > 0;
        };

        if (! $isOff($date)) {
            return $date;
        }

        if ($policy === 'skip_occurrence') {
            return null;
        }

        // skip_to_next_working
        $probe = $date;
        for ($i = 0; $i < 14; $i++) {
            $probe = date('Y-m-d', strtotime($probe . ' +1 day'));
            if (! $isOff($probe)) {
                return $probe;
            }
        }

        return $date;
    }

    private function computeNextRunDate(array $rule, string $currentRun): string
    {
        $interval = max(1, (int) ($rule['interval_value'] ?? 1));
        return match ($rule['frequency']) {
            'daily'   => date('Y-m-d', strtotime($currentRun . " +{$interval} days")),
            'weekly'  => date('Y-m-d', strtotime($currentRun . " +{$interval} weeks")),
            'monthly' => date('Y-m-d', strtotime($currentRun . " +{$interval} months")),
            'yearly'  => date('Y-m-d', strtotime($currentRun . " +{$interval} years")),
            default   => date('Y-m-d', strtotime($currentRun . " +{$interval} days")),
        };
    }
}
