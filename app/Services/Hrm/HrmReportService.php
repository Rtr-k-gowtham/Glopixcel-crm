<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use Config\Database;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class HrmReportService
{
    public const REPORTS = [
        'employee_master'      => 'Employee Master Report',
        'department_employees' => 'Department-wise Employee Report',
        'employee_joining'     => 'Employee Joining Report',
        'employee_exit'        => 'Employee Exit Report',
        'employee_turnover'    => 'Employee Turnover Report',
        'daily_attendance'     => 'Daily Attendance Report',
        'monthly_attendance'   => 'Monthly Attendance Report',
        'late_arrival'         => 'Late Arrival Report',
        'early_departure'      => 'Early Departure Report',
        'overtime'             => 'Overtime Report',
        'missing_punch'        => 'Missing Punch Report',
        'leave_balance'        => 'Leave Balance Report',
        'leave_utilization'    => 'Leave Utilization Report',
        'holiday_list'         => 'Holiday Report',
        'salary_register'      => 'Salary Register Report',
        'payroll_summary'      => 'Payroll Summary Report',
        'payroll_variance'     => 'Payroll Variance Report',
        'statutory_deductions' => 'Statutory Deduction Report',
        'salary_payments'      => 'Salary Payment Report',
        'department_payroll'   => 'Department-wise Salary Expenditure',
        'onboarding_progress'  => 'Employee Onboarding Report',
        'probation_status'     => 'Probation Report',
    ];

    public function getDashboardData(int $tenantId, array $filters = []): array
    {
        $db = Database::connect();
        $today = date('Y-m-d');
        $month = (int) date('m');
        $year  = (int) date('Y');

        $empQ = $db->table('hr_employees e')
            ->select('e.*, d.name as department_name')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->where('e.tenant_id', $tenantId)
            ->where('e.deleted_at', null);

        if (! empty($filters['department_id'])) {
            $empQ->where('e.department_id', (int) $filters['department_id']);
        }
        if (! empty($filters['branch_id'])) {
            $empQ->where('e.branch_id', (int) $filters['branch_id']);
        }
        $employees = $empQ->get()->getResultArray();

        $totalEmployees = count($employees);
        $activeEmployees = 0;
        $newJoiners = 0;
        $probationCount = 0;
        $deptDist = [];
        $birthdays = [];
        $anniversaries = [];
        $probationReminders = [];
        $thisMonthPrefix = date('Y-m');
        $mdToday = date('m-d');

        foreach ($employees as $e) {
            if (in_array($e['status'], ['Active', 'Probation', 'Onboarding'], true)) {
                $activeEmployees++;
            }
            if (substr((string) $e['date_of_joining'], 0, 7) === $thisMonthPrefix) {
                $newJoiners++;
            }
            if ($e['status'] === 'Probation' || (! empty($e['probation_end_date']) && $e['probation_end_date'] >= $today && empty($e['confirmation_date']))) {
                $probationCount++;
                if (! empty($e['probation_end_date']) && $e['probation_end_date'] <= date('Y-m-d', strtotime('+30 days'))) {
                    $probationReminders[] = $e;
                }
            }
            $dept = $e['department_name'] ?: 'Unassigned';
            $deptDist[$dept] = ($deptDist[$dept] ?? 0) + 1;

            if (! empty($e['dob']) && substr((string) $e['dob'], 5, 5) >= $mdToday) {
                $birthdays[] = $e;
            }
            if (! empty($e['date_of_joining']) && substr((string) $e['date_of_joining'], 5, 5) >= $mdToday && substr((string) $e['date_of_joining'], 0, 4) < date('Y')) {
                $anniversaries[] = $e;
            }
        }

        $attToday = $db->table('hr_attendance')->where('tenant_id', $tenantId)->where('attendance_date', $today)->get()->getResultArray();
        $presentToday = count(array_filter($attToday, static fn ($a) => in_array($a['status_code'], ['P', 'WFH', 'OD', 'HD'], true)));
        $lateArrivals = count(array_filter($attToday, static fn ($a) => (int) $a['late_minutes'] > 0));
        $onLeaveToday = $db->table('hr_leave_requests')->where('tenant_id', $tenantId)->where('status', 'Approved')->where('start_date <=', $today)->where('end_date >=', $today)->countAllResults();
        $absentToday  = max(0, $activeEmployees - $presentToday - $onLeaveToday);

        $pendingLeaves = $db->table('hr_leave_requests')->where('tenant_id', $tenantId)->where('status', 'Pending')->countAllResults();
        $pendingReg    = $db->table('hr_attendance_requests')->where('tenant_id', $tenantId)->where('status', 'Pending')->countAllResults();
        $pendingPay    = $db->table('hr_payroll_runs')->where('tenant_id', $tenantId)->where('status', 'Pending Approval')->countAllResults();
        $pendingApprovals = $pendingLeaves + $pendingReg + $pendingPay;

        $payrollRow = $db->table('hr_payroll_runs')->selectSum('total_net', 'net')->where('tenant_id', $tenantId)->where('payroll_month', $month)->where('payroll_year', $year)->whereNotIn('status', ['Reversed', 'Validation Failed'])->get()->getRowArray();
        $monthlyPayroll = (float) ($payrollRow['net'] ?? 0.0);

        // Last 7 days attendance trend
        $attTrend = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $cnt = $db->table('hr_attendance')->where('tenant_id', $tenantId)->where('attendance_date', $d)->whereIn('status_code', ['P', 'WFH', 'OD', 'HD'])->countAllResults();
            $attTrend[date('d M', strtotime($d))] = $cnt;
        }

        // Last 6 months payroll trend
        $payTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $ts = strtotime("-{$i} months");
            $m = (int) date('n', $ts);
            $y = (int) date('Y', $ts);
            $r = $db->table('hr_payroll_runs')->selectSum('total_net', 'net')->where('tenant_id', $tenantId)->where('payroll_month', $m)->where('payroll_year', $y)->whereNotIn('status', ['Reversed'])->get()->getRowArray();
            $payTrend[date('M y', $ts)] = (float) ($r['net'] ?? 0.0);
        }

        // Leave utilization by type
        $leaveUtilRows = $db->table('hr_leave_balances lb')
            ->select('lt.name, SUM(lb.used) as total_used')
            ->join('hr_leave_types lt', 'lt.id = lb.leave_type_id', 'inner')
            ->where('lb.tenant_id', $tenantId)
            ->where('lb.leave_year', $year)
            ->groupBy('lt.name')
            ->get()
            ->getResultArray();
        $leaveUtil = [];
        foreach ($leaveUtilRows as $lu) {
            $leaveUtil[$lu['name']] = (float) $lu['total_used'];
        }

        $holidays = $db->table('hr_holidays')->where('tenant_id', $tenantId)->where('holiday_date >=', $today)->orderBy('holiday_date', 'ASC')->limit(5)->get()->getResultArray();
        $pendingObTasks = $db->table('hr_onboarding_tasks ot')->select('ot.*, e.full_name')->join('hr_employees e', 'e.id = ot.employee_id')->where('ot.tenant_id', $tenantId)->where('ot.status !=', 'Completed')->limit(6)->get()->getResultArray();
        $recentLogs = $db->table('hr_audit_logs')->where('tenant_id', $tenantId)->orderBy('id', 'DESC')->limit(8)->get()->getResultArray();

        return [
            'kpis' => [
                'total_employees'     => $totalEmployees,
                'active_employees'    => $activeEmployees,
                'present_today'       => $presentToday,
                'absent_today'        => $absentToday,
                'on_leave_today'      => $onLeaveToday,
                'late_arrivals'       => $lateArrivals,
                'new_joiners'         => $newJoiners,
                'probation_count'     => $probationCount,
                'pending_approvals'   => $pendingApprovals,
                'monthly_payroll'     => $monthlyPayroll,
            ],
            'dept_dist'           => $deptDist,
            'att_trend'           => $attTrend,
            'pay_trend'           => $payTrend,
            'leave_util'          => $leaveUtil,
            'upcoming_holidays'   => $holidays,
            'birthdays'           => array_slice($birthdays, 0, 5),
            'anniversaries'       => array_slice($anniversaries, 0, 5),
            'probation_reminders' => array_slice($probationReminders, 0, 5),
            'pending_onboarding'  => $pendingObTasks,
            'recent_activity'     => $recentLogs,
        ];
    }

    public function generateReport(int $tenantId, string $reportKey, array $filters = []): array
    {
        $db = Database::connect();
        $dateFrom = $filters['date_from'] ?? date('Y-m-01');
        $dateTo   = $filters['date_to'] ?? date('Y-m-t');
        $month    = (int) ($filters['month'] ?: date('m'));
        $year     = (int) ($filters['year'] ?: date('Y'));

        return match ($reportKey) {
            'department_employees' => [
                'columns' => ['Department', 'Employees', 'Active', 'Probation / Onboarding'],
                'rows'    => array_map(static fn ($r) => [$r['dept_name'] ?: 'Unassigned', $r['total'], $r['active_cnt'], $r['prob_cnt']],
                    $db->table('hr_employees e')->select('d.name as dept_name, COUNT(e.id) as total, SUM(CASE WHEN e.status="Active" THEN 1 ELSE 0 END) as active_cnt, SUM(CASE WHEN e.status IN ("Probation","Onboarding") THEN 1 ELSE 0 END) as prob_cnt')->join('tm_departments d', 'd.id = e.department_id', 'left')->where('e.tenant_id', $tenantId)->where('e.deleted_at', null)->groupBy('d.name')->get()->getResultArray()),
            ],
            'daily_attendance', 'late_arrival', 'early_departure', 'overtime', 'missing_punch' => $this->attendanceReport($tenantId, $reportKey, $dateFrom, $dateTo),
            'monthly_attendance' => $this->monthlyAttendanceReport($tenantId, $month, $year),
            'leave_balance' => [
                'columns' => ['Employee Code', 'Employee', 'Leave Type', 'Year', 'Allocated', 'Accrued', 'Used', 'Balance'],
                'rows'    => array_map(static fn ($r) => [$r['employee_code'], $r['full_name'], $r['leave_name'], $r['leave_year'], $r['allocated'], $r['accrued'], $r['used'], $r['balance']],
                    $db->table('hr_leave_balances lb')->select('lb.*, e.employee_code, e.full_name, lt.name as leave_name')->join('hr_employees e', 'e.id = lb.employee_id')->join('hr_leave_types lt', 'lt.id = lb.leave_type_id')->where('lb.tenant_id', $tenantId)->where('lb.leave_year', $year)->get()->getResultArray()),
            ],
            'leave_utilization' => [
                'columns' => ['Employee', 'Leave Type', 'From', 'To', 'Days', 'Status'],
                'rows'    => array_map(static fn ($r) => [$r['full_name'], $r['leave_name'], $r['start_date'], $r['end_date'], $r['total_days'], $r['status']],
                    $db->table('hr_leave_requests lr')->select('lr.*, e.full_name, lt.name as leave_name')->join('hr_employees e', 'e.id = lr.employee_id')->join('hr_leave_types lt', 'lt.id = lr.leave_type_id')->where('lr.tenant_id', $tenantId)->where('lr.start_date >=', $dateFrom)->where('lr.start_date <=', $dateTo)->get()->getResultArray()),
            ],
            'holiday_list' => [
                'columns' => ['Date', 'Holiday Name', 'Type', 'Optional'],
                'rows'    => array_map(static fn ($r) => [$r['holiday_date'], $r['name'], $r['holiday_type'], $r['is_optional'] ? 'Yes' : 'No'],
                    $db->table('hr_holidays')->where('tenant_id', $tenantId)->orderBy('holiday_date', 'ASC')->get()->getResultArray()),
            ],
            'salary_register', 'payroll_summary', 'payroll_variance', 'statutory_deductions', 'department_payroll' => $this->payrollReport($tenantId, $reportKey, $month, $year),
            'salary_payments' => [
                'columns' => ['Payment Date', 'Employee', 'Amount', 'Mode', 'Reference'],
                'rows'    => array_map(static fn ($r) => [$r['payment_date'], $r['full_name'], $r['amount'], $r['payment_mode'], $r['reference_no'] ?? '-'],
                    $db->table('hr_salary_payments sp')->select('sp.*, e.full_name')->join('hr_employees e', 'e.id = sp.employee_id')->where('sp.tenant_id', $tenantId)->orderBy('sp.payment_date', 'DESC')->get()->getResultArray()),
            ],
            'onboarding_progress' => [
                'columns' => ['Employee Code', 'Name', 'Joined Date', 'Onboarding Status', 'Progress %'],
                'rows'    => array_map(static fn ($r) => [$r['employee_code'], $r['full_name'], $r['date_of_joining'], $r['status'], $r['progress_percent'] . '%'],
                    $db->table('hr_onboarding_records r')->select('r.*, e.employee_code, e.full_name, e.date_of_joining')->join('hr_employees e', 'e.id = r.employee_id')->where('r.tenant_id', $tenantId)->get()->getResultArray()),
            ],
            'probation_status' => [
                'columns' => ['Employee Code', 'Name', 'Probation Start', 'Probation End', 'Decision'],
                'rows'    => array_map(static fn ($r) => [$r['employee_code'], $r['full_name'], $r['probation_start_date'], $r['probation_end_date'], $r['decision']],
                    $db->table('hr_probation_reviews pr')->select('pr.*, e.employee_code, e.full_name')->join('hr_employees e', 'e.id = pr.employee_id')->where('pr.tenant_id', $tenantId)->get()->getResultArray()),
            ],
            'employee_exit', 'employee_turnover' => [
                'columns' => ['Employee Code', 'Name', 'Exit Type', 'Resignation Date', 'Last Working Date', 'Status'],
                'rows'    => array_map(static fn ($r) => [$r['employee_code'], $r['full_name'], $r['exit_type'], $r['resignation_date'], $r['last_working_date'], $r['status']],
                    $db->table('hr_offboarding_records ex')->select('ex.*, e.employee_code, e.full_name')->join('hr_employees e', 'e.id = ex.employee_id')->where('ex.tenant_id', $tenantId)->get()->getResultArray()),
            ],
            default => [
                'columns' => ['Emp Code', 'Full Name', 'Department', 'Designation', 'Joined Date', 'Work Mode', 'Status'],
                'rows'    => array_map(static fn ($r) => [$r['employee_code'], $r['full_name'], $r['dept'] ?: '-', $r['desig'] ?: '-', $r['date_of_joining'], $r['work_mode'], $r['status']],
                    $db->table('hr_employees e')->select('e.*, d.name as dept, g.name as desig')->join('tm_departments d', 'd.id = e.department_id', 'left')->join('hr_designations g', 'g.id = e.designation_id', 'left')->where('e.tenant_id', $tenantId)->where('e.deleted_at', null)->orderBy('e.employee_code', 'ASC')->get()->getResultArray()),
            ],
        };
    }

    private function attendanceReport(int $tenantId, string $key, string $from, string $to): array
    {
        $b = Database::connect()->table('hr_attendance a')
            ->select('a.*, e.employee_code, e.full_name')
            ->join('hr_employees e', 'e.id = a.employee_id')
            ->where('a.tenant_id', $tenantId)
            ->where('a.attendance_date >=', $from)
            ->where('a.attendance_date <=', $to);

        if ($key === 'late_arrival') {
            $b->where('a.late_minutes >', 0);
        } elseif ($key === 'early_departure') {
            $b->where('a.early_exit_mins >', 0);
        } elseif ($key === 'overtime') {
            $b->where('a.overtime_minutes >', 0);
        } elseif ($key === 'missing_punch') {
            $b->where('a.status_code', 'MP');
        }

        $rows = array_map(static fn ($r) => [
            $r['attendance_date'], $r['employee_code'], $r['full_name'], $r['check_in_at'] ?: '-', $r['check_out_at'] ?: '-',
            round(((int) $r['net_minutes']) / 60, 1) . 'h', $r['late_minutes'] . 'm', $r['overtime_minutes'] . 'm', $r['status_code'],
        ], $b->orderBy('a.attendance_date', 'DESC')->get()->getResultArray());

        return [
            'columns' => ['Date', 'Code', 'Employee', 'Check In', 'Check Out', 'Net Hrs', 'Late', 'Overtime', 'Status'],
            'rows'    => $rows,
        ];
    }

    private function monthlyAttendanceReport(int $tenantId, int $month, int $year): array
    {
        $matrix = (new AttendanceService())->getMonthlyMatrix($tenantId, $month, $year);
        $rows = [];
        foreach ($matrix['rows'] as $mr) {
            $s = $mr['summary'];
            $rows[] = [$mr['employee']['employee_code'], $mr['employee']['full_name'], $s['working_days'], $s['present'], $s['absent'], $s['paid_leave'], $s['unpaid_leave'], $s['holidays'], $s['weekly_offs'], $s['ot_hours'], $s['payable_days'], $s['lop_days']];
        }
        return [
            'columns' => ['Code', 'Employee', 'Work Days', 'Present', 'Absent', 'Paid Leave', 'Unpaid Leave', 'Holidays', 'Week Offs', 'OT Hrs', 'Payable Days', 'LOP Days'],
            'rows'    => $rows,
        ];
    }

    private function payrollReport(int $tenantId, string $key, int $month, int $year): array
    {
        $db = Database::connect();
        if ($key === 'payroll_summary' || $key === 'payroll_variance') {
            $runs = $db->table('hr_payroll_runs')->where('tenant_id', $tenantId)->orderBy('payroll_year', 'DESC')->orderBy('payroll_month', 'DESC')->get()->getResultArray();
            return [
                'columns' => ['Run Code', 'Period', 'Employees', 'Gross', 'Deductions', 'Employer Contrib', 'Net Salary', 'Status'],
                'rows'    => array_map(static fn ($r) => [$r['run_code'], sprintf('%02d/%04d', $r['payroll_month'], $r['payroll_year']), $r['employee_count'], $r['total_gross'], $r['total_deductions'], $r['total_employer'], $r['total_net'], $r['status']], $runs),
            ];
        }

        if ($key === 'department_payroll') {
            $rows = $db->table('hr_payroll_items pi')
                ->select('d.name as dept_name, COUNT(pi.id) as emp_cnt, SUM(pi.gross_earnings) as gross, SUM(pi.total_deductions) as ded, SUM(pi.net_salary) as net')
                ->join('hr_employees e', 'e.id = pi.employee_id')
                ->join('tm_departments d', 'd.id = e.department_id', 'left')
                ->where('pi.tenant_id', $tenantId)->where('pi.payroll_month', $month)->where('pi.payroll_year', $year)
                ->groupBy('d.name')->get()->getResultArray();
            return [
                'columns' => ['Department', 'Employees', 'Gross', 'Deductions', 'Net Payout'],
                'rows'    => array_map(static fn ($r) => [$r['dept_name'] ?: 'Unassigned', $r['emp_cnt'], $r['gross'], $r['ded'], $r['net']], $rows),
            ];
        }

        $items = $db->table('hr_payroll_items pi')
            ->select('pi.*, e.employee_code, e.full_name')
            ->join('hr_employees e', 'e.id = pi.employee_id')
            ->where('pi.tenant_id', $tenantId)->where('pi.payroll_month', $month)->where('pi.payroll_year', $year)
            ->get()->getResultArray();

        return [
            'columns' => ['Code', 'Employee', 'Payable/Month Days', 'LOP', 'Gross', 'Deductions', 'Employer Contrib', 'Net Salary', 'Pay Status'],
            'rows'    => array_map(static fn ($r) => [$r['employee_code'], $r['full_name'], $r['payable_days'] . '/' . $r['month_days'], $r['lop_days'], $r['gross_earnings'], $r['total_deductions'], $r['employer_contrib'], $r['net_salary'], $r['payment_status']], $items),
        ];
    }

    public function exportReport(string $title, array $columns, array $rows, string $format = 'csv'): array
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('HR Report');
        foreach ($columns as $i => $h) {
            $sheet->setCellValue([$i + 1, 1], crm_safe_cell((string) $h));
        }
        foreach ($rows as $rIdx => $row) {
            foreach ($row as $cIdx => $v) {
                $sheet->setCellValue([$cIdx + 1, $rIdx + 2], crm_safe_cell((string) $v));
            }
        }
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $title) ?: 'hr_report') . '_' . date('Ymd_His');

        if ($format === 'xlsx') {
            ob_start();
            (new Xlsx($spreadsheet))->save('php://output');
            return ['mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'filename' => $slug . '.xlsx', 'content' => (string) ob_get_clean()];
        }
        if ($format === 'pdf') {
            $html = '<html><head><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;}table{width:100%;border-collapse:collapse;}th,td{border:1px solid #cbd5e1;padding:4px 6px;text-align:left;}th{background:#f1f5f9;font-weight:bold;}</style></head><body>';
            $html .= '<h3 style="color:#9224CC;margin:0 0 8px 0;">Glopixcel HRM — ' . esc($title) . '</h3><table><thead><tr>';
            foreach ($columns as $c) $html .= '<th>' . esc((string) $c) . '</th>';
            $html .= '</tr></thead><tbody>';
            foreach ($rows as $r) {
                $html .= '<tr>';
                foreach ($r as $val) $html .= '<td>' . esc((string) $val) . '</td>';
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
