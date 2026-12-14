<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportingService
{
    public const REPORTS = [
        'task_summary'          => 'Task Summary Report',
        'employee_productivity' => 'Employee Productivity Report',
        'department_performance'=> 'Department Performance Report',
        'project_progress'      => 'Project Progress Report',
        'milestone_progress'    => 'Milestone Progress Report',
        'overdue_tasks'         => 'Overdue Task Report',
        'task_completion'       => 'Task Completion Report',
        'estimated_vs_actual'   => 'Estimated vs Actual Hours Report',
        'workload'              => 'Employee Workload Report',
        'timesheet'             => 'Timesheet & Billable Hours Report',
        'approval_turnaround'   => 'Approval Turnaround Report',
        'recurring_tasks'       => 'Recurring Task Report',
        'task_aging'            => 'Task Aging Report',
        'deadline_compliance'   => 'Deadline Compliance Report',
        'task_reassignment'     => 'Task Reassignment Report',
    ];

    public function getDashboardData(int $tenantId, array $filters = [], ?int $userId = null, bool $canViewAll = true): array
    {
        $db = Database::connect();
        $today = date('Y-m-d');

        $tasksQ = $db->table('tm_tasks t')
            ->select('t.*, p.name as project_name, d.name as department_name, u.full_name as assignee_name')
            ->join('tm_projects p', 'p.id = t.project_id', 'left')
            ->join('tm_departments d', 'd.id = t.department_id', 'left')
            ->join('users u', 'u.id = t.primary_assignee_id', 'left')
            ->where('t.tenant_id', $tenantId)
            ->where('t.deleted_at', null)
            ->where('t.is_template', 0)
            ->where('t.is_archived', 0);

        if (! $canViewAll && $userId !== null) {
            $tasksQ->groupStart()->where('t.primary_assignee_id', $userId)->orWhere('t.owner_id', $userId)->groupEnd();
        }
        if (! empty($filters['department_id'])) {
            $tasksQ->where('t.department_id', (int) $filters['department_id']);
        }
        if (! empty($filters['project_id'])) {
            $tasksQ->where('t.project_id', (int) $filters['project_id']);
        }
        if (! empty($filters['assignee_id'])) {
            $tasksQ->where('t.primary_assignee_id', (int) $filters['assignee_id']);
        }
        if (! empty($filters['date_from'])) {
            $tasksQ->where('t.due_date >=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $tasksQ->where('t.due_date <=', $filters['date_to']);
        }

        $tasks = $tasksQ->get()->getResultArray();

        $kpis = [
            'total_tasks'       => count($tasks),
            'pending_tasks'     => 0,
            'scheduled_tasks'   => 0,
            'in_progress_tasks' => 0,
            'completed_tasks'   => 0,
            'overdue_tasks'     => 0,
            'blocked_tasks'     => 0,
            'awaiting_approval' => 0,
            'active_projects'   => $db->table('tm_projects')->where('tenant_id', $tenantId)->where('status', 'Active')->where('deleted_at', null)->countAllResults(),
            'upcoming_milestones'=> $db->table('tm_milestones')->where('tenant_id', $tenantId)->where('status !=', 'Completed')->where('due_date >=', $today)->where('deleted_at', null)->countAllResults(),
            'estimated_hours'   => 0.0,
            'actual_hours'      => 0.0,
        ];

        $statusDist = [];
        $deptDist = [];
        $priorityDist = ['Low' => 0, 'Medium' => 0, 'High' => 0, 'Critical' => 0];
        $overdueList = [];
        $upcomingDeadlines = [];
        $myToday = [];

        foreach ($tasks as $t) {
            $st = $t['status'];
            $statusDist[$st] = ($statusDist[$st] ?? 0) + 1;
            $dept = $t['department_name'] ?: 'Unassigned';
            $deptDist[$dept] = ($deptDist[$dept] ?? 0) + 1;
            $priorityDist[$t['priority']] = ($priorityDist[$t['priority']] ?? 0) + 1;

            if ($t['parent_task_id'] === null) {
                $kpis['estimated_hours'] += (float) $t['estimated_hours'];
                $kpis['actual_hours'] += (float) $t['actual_hours'];
            }

            if (in_array($st, ['Draft', 'Assigned', 'Acknowledged'], true)) {
                $kpis['pending_tasks']++;
            }
            if ($st === 'Scheduled' || $t['schedule_state'] === 'Future Scheduled') {
                $kpis['scheduled_tasks']++;
            }
            if ($st === 'In Progress') {
                $kpis['in_progress_tasks']++;
            }
            if (in_array($st, ['Completed', 'Approved'], true)) {
                $kpis['completed_tasks']++;
            }
            if ($st === 'Blocked') {
                $kpis['blocked_tasks']++;
            }
            if ($st === 'Submitted for Review') {
                $kpis['awaiting_approval']++;
            }

            $isDone = in_array($st, ['Completed', 'Cancelled'], true);
            if (! $isDone && ! empty($t['due_date'])) {
                if ($t['due_date'] < $today) {
                    $kpis['overdue_tasks']++;
                    $overdueList[] = $t;
                } elseif ($t['due_date'] === $today && ($userId === null || (int) $t['primary_assignee_id'] === $userId)) {
                    $myToday[] = $t;
                } else {
                    $upcomingDeadlines[] = $t;
                }
            }
        }

        $kpis['estimated_hours'] = round($kpis['estimated_hours'], 1);
        $kpis['actual_hours'] = round($kpis['actual_hours'], 1);

        $projects = $db->table('tm_projects')->where('tenant_id', $tenantId)->where('status', 'Active')->where('deleted_at', null)->orderBy('expected_end_date', 'ASC')->limit(6)->get()->getResultArray();
        $milestones = $db->table('tm_milestones m')->select('m.*, p.name as project_name')->join('tm_projects p', 'p.id = m.project_id')->where('m.tenant_id', $tenantId)->where('m.status !=', 'Completed')->where('m.deleted_at', null)->orderBy('m.due_date', 'ASC')->limit(6)->get()->getResultArray();
        $activities = $db->table('tm_task_activity_logs al')->select('al.*, u.full_name as user_name')->join('users u', 'u.id = al.user_id', 'left')->where('al.tenant_id', $tenantId)->orderBy('al.created_at', 'DESC')->limit(10)->get()->getResultArray();
        $pendingApprovals = (new ApprovalService())->listPendingApprovals($tenantId, $canViewAll ? null : $userId);
        $workload = (new WorkloadService())->getTeamWorkload($tenantId, date('Y-m-d', strtotime('monday this week')), date('Y-m-d', strtotime('sunday this week')));

        // Weekly completion trend (last 6 weeks in PHP so 100% portable across MySQL & SQLite)
        $weeklyTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $wkStart = date('Y-m-d', strtotime("-{$i} weeks monday this week"));
            $wkEnd   = date('Y-m-d', strtotime($wkStart . ' +6 days'));
            $cnt = 0;
            foreach ($tasks as $t) {
                if (! empty($t['completed_at']) && substr((string) $t['completed_at'], 0, 10) >= $wkStart && substr((string) $t['completed_at'], 0, 10) <= $wkEnd) {
                    $cnt++;
                }
            }
            $weeklyTrend[date('M d', strtotime($wkStart))] = $cnt;
        }

        return [
            'kpis'              => $kpis,
            'status_dist'       => $statusDist,
            'dept_dist'         => $deptDist,
            'priority_dist'     => $priorityDist,
            'weekly_trend'      => $weeklyTrend,
            'my_today'          => array_slice($myToday, 0, 8),
            'upcoming_deadlines'=> array_slice($upcomingDeadlines, 0, 8),
            'overdue_list'      => array_slice($overdueList, 0, 8),
            'projects'          => $projects,
            'milestones'        => $milestones,
            'pending_approvals' => array_slice($pendingApprovals, 0, 8),
            'activities'        => $activities,
            'workload'          => array_slice($workload, 0, 8),
        ];
    }

    public function generateReport(int $tenantId, string $reportKey, array $filters = []): array
    {
        $db = Database::connect();
        $today = date('Y-m-d');
        $dateFrom = $filters['date_from'] ?? date('Y-m-01');
        $dateTo   = $filters['date_to'] ?? date('Y-m-t');

        return match ($reportKey) {
            'project_progress' => [
                'columns' => ['Project Code', 'Project Name', 'Type', 'Manager', 'Start Date', 'Target End', 'Status', 'Est Hours', 'Progress %'],
                'rows'    => array_map(static fn (array $r): array => [
                    $r['project_code'], $r['name'], $r['project_type'], $r['manager_name'] ?? '-',
                    $r['start_date'] ?? '-', $r['expected_end_date'] ?? '-', $r['status'], $r['estimated_hours'], $r['progress_percent'] . '%',
                ], $db->table('tm_projects p')->select('p.*, u.full_name as manager_name')->join('users u', 'u.id = p.manager_id', 'left')->where('p.tenant_id', $tenantId)->where('p.deleted_at', null)->get()->getResultArray()),
            ],
            'milestone_progress' => [
                'columns' => ['Milestone Code', 'Project', 'Name', 'Owner', 'Due Date', 'Weight', 'Status', 'Progress %'],
                'rows'    => array_map(static fn (array $r): array => [
                    $r['milestone_code'], $r['project_name'], $r['name'], $r['owner_name'] ?? '-',
                    $r['due_date'] ?? '-', $r['weight'], $r['status'], $r['progress_percent'] . '%',
                ], $db->table('tm_milestones m')->select('m.*, p.name as project_name, u.full_name as owner_name')->join('tm_projects p', 'p.id = m.project_id')->join('users u', 'u.id = m.owner_id', 'left')->where('m.tenant_id', $tenantId)->where('m.deleted_at', null)->get()->getResultArray()),
            ],
            'workload' => [
                'columns' => ['Employee', 'Department', 'Available Hrs', 'Assigned Effort', 'Remaining Effort', 'Completed Hrs', 'Active Tasks', 'Overdue Tasks', 'Workload %', 'Status'],
                'rows'    => array_map(static fn (array $r): array => [
                    $r['name'], $r['department_name'], $r['available_hours'], $r['assigned_effort'],
                    $r['remaining_effort'], $r['completed_hours'], $r['active_tasks'], $r['overdue_tasks'], $r['workload_pct'] . '%', $r['capacity_band'],
                ], (new WorkloadService())->getTeamWorkload($tenantId, $dateFrom, $dateTo, ! empty($filters['department_id']) ? (int) $filters['department_id'] : null)),
            ],
            'timesheet' => [
                'columns' => ['Employee', 'Period Start', 'Period End', 'Total Hrs', 'Billable Hrs', 'Status', 'Submitted At'],
                'rows'    => array_map(static fn (array $r): array => [
                    $r['user_name'] ?? '-', $r['period_start'], $r['period_end'],
                    round(((int) $r['total_minutes']) / 60, 2), round(((int) $r['billable_minutes']) / 60, 2),
                    $r['status'], $r['submitted_at'] ?? '-',
                ], $db->table('tm_timesheets ts')->select('ts.*, u.full_name as user_name')->join('users u', 'u.id = ts.user_id', 'left')->where('ts.tenant_id', $tenantId)->orderBy('ts.period_start', 'DESC')->get()->getResultArray()),
            ],
            'approval_turnaround' => [
                'columns' => ['Task Code', 'Title', 'Submitted By', 'Status', 'Submitted At', 'Decided At', 'Turnaround (Hrs)'],
                'rows'    => array_map(static function (array $r): array {
                    $hrs = (! empty($r['submitted_at']) && ! empty($r['decided_at']))
                        ? round((strtotime((string) $r['decided_at']) - strtotime((string) $r['submitted_at'])) / 3600, 1)
                        : '-';
                    return [$r['task_code'], $r['title'], $r['user_name'] ?? '-', $r['status'], $r['submitted_at'] ?? '-', $r['decided_at'] ?? '-', $hrs];
                }, $db->table('tm_task_approvals a')->select('a.*, t.task_code, t.title, u.full_name as user_name')->join('tm_tasks t', 't.id = a.task_id')->join('users u', 'u.id = a.submitted_by', 'left')->where('a.tenant_id', $tenantId)->orderBy('a.id', 'DESC')->get()->getResultArray()),
            ],
            'recurring_tasks' => [
                'columns' => ['Rule Title', 'Frequency', 'Start Date', 'Next Run', 'Generated Count', 'Status'],
                'rows'    => array_map(static fn (array $r): array => [
                    $r['title'], $r['frequency'], $r['start_date'], $r['next_run_date'] ?? '-', $r['occurrences_generated'], $r['status'],
                ], $db->table('tm_task_recurrence_rules')->where('tenant_id', $tenantId)->get()->getResultArray()),
            ],
            'task_reassignment' => [
                'columns' => ['Task Code', 'Title', 'Action', 'From', 'To', 'Changed By', 'Reason', 'Timestamp'],
                'rows'    => array_map(static fn (array $r): array => [
                    $r['task_code'], $r['title'], $r['action'], $r['from_name'] ?? '-', $r['to_name'] ?? '-', $r['by_name'] ?? '-', $r['reason'] ?? '-', $r['created_at'],
                ], $db->table('tm_task_assignment_history h')->select('h.*, t.task_code, t.title, f.full_name as from_name, tu.full_name as to_name, bu.full_name as by_name')->join('tm_tasks t', 't.id = h.task_id')->join('users f', 'f.id = h.from_user_id', 'left')->join('users tu', 'tu.id = h.to_user_id', 'left')->join('users bu', 'bu.id = h.changed_by', 'left')->where('h.tenant_id', $tenantId)->orderBy('h.created_at', 'DESC')->get()->getResultArray()),
            ],
            default => $this->buildTaskMetricReport($tenantId, $reportKey, $filters, $today),
        };
    }

    private function buildTaskMetricReport(int $tenantId, string $reportKey, array $filters, string $today): array
    {
        $db = Database::connect();
        $builder = $db->table('tm_tasks t')
            ->select('t.*, p.name as project_name, d.name as department_name, u.full_name as assignee_name')
            ->join('tm_projects p', 'p.id = t.project_id', 'left')
            ->join('tm_departments d', 'd.id = t.department_id', 'left')
            ->join('users u', 'u.id = t.primary_assignee_id', 'left')
            ->where('t.tenant_id', $tenantId)
            ->where('t.deleted_at', null)
            ->where('t.is_template', 0);

        if (! empty($filters['department_id'])) {
            $builder->where('t.department_id', (int) $filters['department_id']);
        }
        if (! empty($filters['project_id'])) {
            $builder->where('t.project_id', (int) $filters['project_id']);
        }
        if (! empty($filters['assignee_id'])) {
            $builder->where('t.primary_assignee_id', (int) $filters['assignee_id']);
        }
        if ($reportKey === 'overdue_tasks') {
            $builder->where('t.due_date <', $today)->whereNotIn('t.status', ['Completed', 'Cancelled']);
        } elseif ($reportKey === 'task_completion') {
            $builder->whereIn('t.status', ['Completed', 'Approved']);
        }

        $tasks = $builder->get()->getResultArray();

        if ($reportKey === 'employee_productivity') {
            $byEmp = [];
            foreach ($tasks as $t) {
                $name = $t['assignee_name'] ?: 'Unassigned';
                $byEmp[$name] ??= ['name' => $name, 'total' => 0, 'completed' => 0, 'on_time' => 0, 'est' => 0.0, 'act' => 0.0];
                $byEmp[$name]['total']++;
                if (in_array($t['status'], ['Completed', 'Approved'], true)) {
                    $byEmp[$name]['completed']++;
                    if (empty($t['due_date']) || empty($t['completed_at']) || substr((string) $t['completed_at'], 0, 10) <= $t['due_date']) {
                        $byEmp[$name]['on_time']++;
                    }
                }
                if ($t['parent_task_id'] === null) {
                    $byEmp[$name]['est'] += (float) $t['estimated_hours'];
                    $byEmp[$name]['act'] += (float) $t['actual_hours'];
                }
            }
            $rows = [];
            foreach ($byEmp as $e) {
                $compRate = $e['total'] > 0 ? round(($e['completed'] / $e['total']) * 100, 1) : 0;
                $onTimeRate = $e['completed'] > 0 ? round(($e['on_time'] / $e['completed']) * 100, 1) : 0;
                $rows[] = [$e['name'], $e['total'], $e['completed'], $compRate . '%', $onTimeRate . '%', round($e['est'], 1), round($e['act'], 1)];
            }
            return [
                'columns' => ['Employee', 'Assigned Tasks', 'Completed', 'Completion %', 'On-Time SLA %', 'Est Hours', 'Actual Hours'],
                'rows'    => $rows,
            ];
        }

        if ($reportKey === 'department_performance') {
            $byDept = [];
            foreach ($tasks as $t) {
                $name = $t['department_name'] ?: 'Unassigned';
                $byDept[$name] ??= ['name' => $name, 'total' => 0, 'completed' => 0, 'overdue' => 0, 'act' => 0.0];
                $byDept[$name]['total']++;
                if (in_array($t['status'], ['Completed', 'Approved'], true)) {
                    $byDept[$name]['completed']++;
                } elseif (! empty($t['due_date']) && $t['due_date'] < $today) {
                    $byDept[$name]['overdue']++;
                }
                if ($t['parent_task_id'] === null) {
                    $byDept[$name]['act'] += (float) $t['actual_hours'];
                }
            }
            $rows = [];
            foreach ($byDept as $d) {
                $rows[] = [$d['name'], $d['total'], $d['completed'], $d['overdue'], round($d['act'], 1)];
            }
            return [
                'columns' => ['Department', 'Total Tasks', 'Completed', 'Overdue', 'Logged Hours'],
                'rows'    => $rows,
            ];
        }

        $rows = [];
        foreach ($tasks as $t) {
            $ageDays = ! empty($t['created_at']) ? max(0, (int) floor((time() - strtotime((string) $t['created_at'])) / 86400)) : 0;
            $sla = (! empty($t['due_date']) && ! empty($t['completed_at']))
                ? (substr((string) $t['completed_at'], 0, 10) <= $t['due_date'] ? 'On Time' : 'Late')
                : ((! empty($t['due_date']) && $t['due_date'] < $today && ! in_array($t['status'], ['Completed', 'Cancelled'], true)) ? 'Overdue' : 'In Window');

            $rows[] = [
                $t['task_code'], $t['title'], $t['project_name'] ?: '-', $t['department_name'] ?: '-',
                $t['assignee_name'] ?: 'Unassigned', $t['priority'], $t['status'],
                $t['due_date'] ?: '-', (float) $t['estimated_hours'], (float) $t['actual_hours'],
                $t['progress_percent'] . '%', $ageDays . 'd', $sla,
            ];
        }

        return [
            'columns' => ['Task ID', 'Title', 'Project', 'Department', 'Assignee', 'Priority', 'Status', 'Due Date', 'Est Hrs', 'Actual Hrs', 'Progress', 'Age', 'SLA'],
            'rows'    => $rows,
        ];
    }

    public function exportReport(string $title, array $columns, array $rows, string $format = 'csv'): array
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('TM Report');

        $colIdx = 1;
        foreach ($columns as $h) {
            $sheet->setCellValue([$colIdx, 1], crm_safe_cell((string) $h));
            $colIdx++;
        }
        $rowIdx = 2;
        foreach ($rows as $row) {
            $c = 1;
            foreach ($row as $val) {
                $sheet->setCellValue([$c, $rowIdx], crm_safe_cell((string) $val));
                $c++;
            }
            $rowIdx++;
        }

        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $title) ?: 'tm_report') . '_' . date('Ymd_His');
        if ($format === 'xlsx') {
            ob_start();
            (new Xlsx($spreadsheet))->save('php://output');
            return ['mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'filename' => $slug . '.xlsx', 'content' => (string) ob_get_clean()];
        }

        if ($format === 'pdf') {
            $html = '<html><head><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;}table{width:100%;border-collapse:collapse;}th,td{border:1px solid #cbd5e1;padding:4px 6px;text-align:left;}th{background:#f1f5f9;font-weight:bold;}</style></head><body>';
            $html .= '<h3 style="color:#9224CC;margin:0 0 8px 0;">Glopixcel Task Management — ' . esc($title) . '</h3><table><thead><tr>';
            foreach ($columns as $c) {
                $html .= '<th>' . esc((string) $c) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $html .= '<tr>';
                foreach ($r as $val) {
                    $html .= '<td>' . esc((string) $val) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></body></html>';
            $dompdf = new Dompdf();
            $dompdf->loadHtml($html);
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            return ['mime' => 'application/pdf', 'filename' => $slug . '.pdf', 'content' => $dompdf->output()];
        }

        ob_start();
        (new Csv($spreadsheet))->save('php://output');
        return ['mime' => 'text/csv', 'filename' => $slug . '.csv', 'content' => (string) ob_get_clean()];
    }
}
