<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\TaskManagement\AutomationService;
use App\Services\TaskManagement\NotificationService;
use App\Services\TaskManagement\RecurrenceService;
use App\Services\TaskManagement\SchedulingService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class TmProcessCron extends BaseCommand
{
    protected $group       = 'TaskManagement';
    protected $name        = 'tm:cron';
    protected $description = 'Runs scheduled task activation, recurring generation, reminders, overdue escalations, and automation rules.';
    protected $usage       = 'tm:cron';

    public function run(array $params): void
    {
        $lockFile = WRITEPATH . 'cache/tm_cron.lock';
        if (! is_dir(dirname($lockFile))) {
            mkdir(dirname($lockFile), 0775, true);
        }

        $fp = fopen($lockFile, 'c+');
        if (! $fp || ! flock($fp, LOCK_EX | LOCK_NB)) {
            CLI::write('TM Cron already running; skipping.', 'yellow');
            return;
        }

        $db = Database::connect();
        $startedAt = date('Y-m-d H:i:s');
        $stats = [
            'activated_scheduled' => 0,
            'recurrence_generated'=> 0,
            'upcoming_reminders'  => 0,
            'overdue_alerts'      => 0,
            'escalations'         => 0,
            'automations'         => 0,
        ];

        try {
            // 1. Activate future scheduled tasks
            $scheduling = new SchedulingService();
            $stats['activated_scheduled'] = $scheduling->activateDueScheduledTasks();

            // 2. Generate recurring task instances
            $recurrence = new RecurrenceService();
            $stats['recurrence_generated'] = $recurrence->generateDueInstances();

            // 3. Process upcoming reminders, overdue alerts, and multi-level escalations
            $notifier = new NotificationService();
            $automation = new AutomationService($notifier);
            $today = date('Y-m-d');
            $tomorrow = date('Y-m-d', strtotime('+1 day'));

            $openTasks = $db->table('tm_tasks t')
                ->select('t.*, ep.reporting_manager_id')
                ->join('tm_employee_profiles ep', 'ep.user_id = t.primary_assignee_id', 'left')
                ->where('t.deleted_at', null)
                ->where('t.is_template', 0)
                ->whereNotIn('t.status', ['Completed', 'Cancelled', 'Draft'])
                ->where('t.due_date !=', null)
                ->get()
                ->getResultArray();

            foreach ($openTasks as $t) {
                $tid = (int) $t['id'];
                $tenantId = (int) $t['tenant_id'];
                $assigneeId = (int) ($t['primary_assignee_id'] ?? 0);

                // Upcoming deadline (today or tomorrow)
                if (($t['due_date'] === $today || $t['due_date'] === $tomorrow) && $assigneeId > 0) {
                    $ok = $notifier->notifyUser(
                        $assigneeId,
                        'Upcoming Deadline: ' . $t['task_code'],
                        "\"{$t['title']}\" is due on {$t['due_date']}.",
                        '/tasks/' . $tid,
                        'warning',
                        "rem-due-{$tid}-{$t['due_date']}",
                        $tenantId,
                        $tid,
                        'upcoming_deadline'
                    );
                    if ($ok) {
                        $stats['upcoming_reminders']++;
                        $stats['automations'] += $automation->dispatch('due_approaching', $tenantId, $t);
                    }
                }

                // Overdue alerts + escalations
                if ($t['due_date'] < $today) {
                    $daysOverdue = (int) floor((strtotime($today) - strtotime((string) $t['due_date'])) / 86400);

                    if ($assigneeId > 0) {
                        $ok = $notifier->notifyUser(
                            $assigneeId,
                            'Overdue Task: ' . $t['task_code'],
                            "\"{$t['title']}\" was due on {$t['due_date']}.",
                            '/tasks/' . $tid,
                            'error',
                            "rem-od-{$tid}-{$today}",
                            $tenantId,
                            $tid,
                            'overdue',
                            0
                        );
                        if ($ok) {
                            $stats['overdue_alerts']++;
                            $stats['automations'] += $automation->dispatch('task_overdue', $tenantId, $t);
                        }
                    }

                    // Level 1 escalation (>= 1 day overdue) -> Reporting manager / Task owner
                    $managerId = (int) ($t['reporting_manager_id'] ?? $t['owner_id'] ?? 0);
                    if ($daysOverdue >= 1 && $managerId > 0 && $managerId !== $assigneeId) {
                        $ok = $notifier->notifyUser(
                            $managerId,
                            'Escalation L1 (Overdue): ' . $t['task_code'],
                            "\"{$t['title']}\" is {$daysOverdue} day(s) overdue.",
                            '/tasks/' . $tid,
                            'error',
                            "esc-l1-{$tid}-{$today}",
                            $tenantId,
                            $tid,
                            'escalation',
                            1
                        );
                        if ($ok) {
                            $stats['escalations']++;
                        }
                    }

                    // Level 2 escalation (>= 3 days overdue) -> Tenant owner / assigned_by
                    $adminId = (int) ($t['assigned_by'] ?? $t['created_by'] ?? 0);
                    if ($daysOverdue >= 3 && $adminId > 0 && $adminId !== $managerId) {
                        $ok = $notifier->notifyUser(
                            $adminId,
                            'Escalation L2 (Critical Overdue): ' . $t['task_code'],
                            "\"{$t['title']}\" has been overdue for {$daysOverdue} days.",
                            '/tasks/' . $tid,
                            'error',
                            "esc-l2-{$tid}-{$today}",
                            $tenantId,
                            $tid,
                            'escalation',
                            2
                        );
                        if ($ok) {
                            $stats['escalations']++;
                        }
                    }
                }
            }

            $total = array_sum($stats);
            $db->table('tm_cron_logs')->insert([
                'job_name'        => 'tm:cron',
                'status'          => 'Success',
                'processed_count' => $total,
                'details_json'    => json_encode($stats),
                'started_at'      => $startedAt,
                'completed_at'    => date('Y-m-d H:i:s'),
            ]);

            CLI::write('TM Cron completed: ' . json_encode($stats), 'green');
        } catch (\Throwable $e) {
            $db->table('tm_cron_logs')->insert([
                'job_name'        => 'tm:cron',
                'status'          => 'Failed',
                'processed_count' => 0,
                'error_message'   => $e->getMessage(),
                'started_at'      => $startedAt,
                'completed_at'    => date('Y-m-d H:i:s'),
            ]);
            CLI::error('TM Cron failed: ' . $e->getMessage());
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
