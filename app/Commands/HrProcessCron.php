<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Hrm\EmployeeService;
use App\Services\Hrm\LeaveService;
use App\Services\Hrm\NotificationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class HrProcessCron extends BaseCommand
{
    protected $group       = 'HRM';
    protected $name        = 'hr:cron';
    protected $description = 'Runs HR scheduled operations: leave accruals, probation & onboarding reminders, missing attendance, and effective-date exits.';
    protected $usage       = 'hr:cron';

    public function run(array $params): void
    {
        $lockFile = WRITEPATH . 'cache/hr_cron.lock';
        if (! is_dir(dirname($lockFile))) {
            mkdir(dirname($lockFile), 0775, true);
        }
        $fp = fopen($lockFile, 'c+');
        if (! $fp || ! flock($fp, LOCK_EX | LOCK_NB)) {
            CLI::write('HR Cron already running; skipping.', 'yellow');
            return;
        }

        $db = Database::connect();
        $startedAt = date('Y-m-d H:i:s');
        $today     = date('Y-m-d');
        $stats = [
            'leave_accrued'      => 0,
            'probation_alerts'   => 0,
            'onboarding_alerts'  => 0,
            'holiday_alerts'     => 0,
            'exits_deactivated'  => 0,
        ];

        try {
            // 1. Idempotent Monthly Leave Accrual
            $stats['leave_accrued'] = (new LeaveService())->accrueMonthlyLeaves();

            $notifier = new NotificationService();

            // 2. Probation completion reminders (within next 7 days)
            $soon = date('Y-m-d', strtotime('+7 days'));
            $probReviews = $db->table('hr_probation_reviews pr')
                ->select('pr.*, e.employee_code, e.full_name, e.reporting_manager_id')
                ->join('hr_employees e', 'e.id = pr.employee_id', 'inner')
                ->where('pr.decision', 'Pending')
                ->where('pr.probation_end_date <=', $soon)
                ->get()
                ->getResultArray();
            foreach ($probReviews as $pr) {
                if (! empty($pr['reporting_manager_id'])) {
                    $notifier->notifyEmployee((int) $pr['reporting_manager_id'], 'Probation Review Due: ' . $pr['employee_code'], "{$pr['full_name']} probation ends on {$pr['probation_end_date']}.", '/hr/probation');
                    $stats['probation_alerts']++;
                }
            }

            // 3. Overdue onboarding tasks
            $obOverdue = $db->table('hr_onboarding_tasks ot')
                ->select('ot.*, e.employee_code')
                ->join('hr_employees e', 'e.id = ot.employee_id', 'inner')
                ->where('ot.status !=', 'Completed')
                ->where('ot.due_date <', $today)
                ->get()
                ->getResultArray();
            foreach ($obOverdue as $obt) {
                if (! empty($obt['assigned_user_id'])) {
                    $notifier->notifyUser((int) $obt['assigned_user_id'], 'Overdue Onboarding Task', "{$obt['employee_code']}: {$obt['title']} was due {$obt['due_date']}.", '/hr/onboarding/tasks', 'warning');
                    $stats['onboarding_alerts']++;
                }
            }

            // 4. Effective-date employee exit deactivation (only on/after approved last_working_date)
            $dueExits = $db->table('hr_offboarding_records')
                ->where('status', 'Approved')
                ->where('access_deactivated', 0)
                ->where('last_working_date <=', $today)
                ->get()
                ->getResultArray();
            $empSvc = new EmployeeService();
            foreach ($dueExits as $ex) {
                if ($empSvc->finalizeEmployeeExit((int) $ex['tenant_id'], (int) $ex['id'])) {
                    $stats['exits_deactivated']++;
                }
            }

            $db->table('hr_cron_logs')->insert([
                'job_name'        => 'hr:cron',
                'status'          => 'Success',
                'processed_count' => array_sum($stats),
                'details_json'    => json_encode($stats),
                'started_at'      => $startedAt,
                'completed_at'    => date('Y-m-d H:i:s'),
            ]);
            CLI::write('HR Cron completed: ' . json_encode($stats), 'green');
        } catch (\Throwable $e) {
            $db->table('hr_cron_logs')->insert([
                'job_name'      => 'hr:cron',
                'status'        => 'Failed',
                'error_message' => $e->getMessage(),
                'started_at'    => $startedAt,
                'completed_at'  => date('Y-m-d H:i:s'),
            ]);
            CLI::error('HR Cron failed: ' . $e->getMessage());
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }
}
