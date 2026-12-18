<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use App\Models\Hrm\PayrollRunModel;
use App\Services\TaskManagement\SequenceService;
use Config\Database;

class PayrollService
{
    public function __construct(
        private readonly PayrollRunModel $runs = new PayrollRunModel(),
        private readonly SequenceService $sequences = new SequenceService(),
        private readonly AttendanceService $attendance = new AttendanceService(),
        private readonly AuditService $audit = new AuditService(),
        private readonly NotificationService $notifications = new NotificationService()
    ) {
    }

    /**
     * Assigns a salary template (or custom components) preserving historical structures.
     */
    public function assignTemplateToEmployee(
        int $tenantId,
        int $employeeId,
        int $templateId,
        string $effectiveFrom,
        string $reason,
        int $actorUserId,
        array $overrides = []
    ): array {
        $db = Database::connect();
        $tplItems = $db->table('hr_salary_template_items ti')
            ->select('ti.amount, c.id as component_id, c.code, c.name, c.category')
            ->join('hr_salary_components c', 'c.id = ti.component_id', 'inner')
            ->where('ti.template_id', $templateId)
            ->orderBy('c.sort_order', 'ASC')
            ->get()
            ->getResultArray();

        if ($tplItems === []) {
            return ['ok' => false, 'message' => 'Salary template has no components configured.'];
        }

        $gross = '0.00';
        $ded   = '0.00';
        $empCr = '0.00';
        $lines = [];

        foreach ($tplItems as $it) {
            $amtStr = isset($overrides[$it['code']])
                ? $this->fmt($overrides[$it['code']])
                : $this->fmt($it['amount']);

            $lines[] = [
                'component_id'   => (int) $it['component_id'],
                'component_code' => $it['code'],
                'component_name' => $it['name'],
                'category'       => $it['category'],
                'amount'         => $amtStr,
            ];
            if ($it['category'] === 'Earning') {
                $gross = bcadd($gross, $amtStr, 2);
            } elseif ($it['category'] === 'Deduction') {
                $ded = bcadd($ded, $amtStr, 2);
            } elseif ($it['category'] === 'Employer') {
                $empCr = bcadd($empCr, $amtStr, 2);
            }
        }

        $net = bcsub($gross, $ded, 2);
        if (bccomp($net, '0.00', 2) < 0) {
            $net = '0.00';
        }
        $annualCtc = bcmul(bcadd($gross, $empCr, 2), '12', 2);

        $now = date('Y-m-d H:i:s');
        $db->transStart();

        // Mark old structure non-current without deleting historical snapshot
        $prevEnd = date('Y-m-d', strtotime($effectiveFrom . ' -1 day'));
        $db->table('hr_employee_salaries')
            ->where('employee_id', $employeeId)
            ->where('is_current', 1)
            ->update(['is_current' => 0, 'effective_to' => $prevEnd]);

        $db->table('hr_employee_salaries')->insert([
            'tenant_id'        => $tenantId,
            'employee_id'      => $employeeId,
            'template_id'      => $templateId,
            'effective_from'   => $effectiveFrom,
            'monthly_gross'    => $gross,
            'total_deductions' => $ded,
            'employer_contrib' => $empCr,
            'net_salary'       => $net,
            'annual_ctc'       => $annualCtc,
            'revision_reason'  => $reason,
            'is_current'       => 1,
            'created_by'       => $actorUserId,
            'created_at'       => $now,
        ]);
        $salId = (int) $db->insertID();

        foreach ($lines as $l) {
            $db->table('hr_employee_salary_items')->insert(array_merge($l, [
                'tenant_id'          => $tenantId,
                'employee_salary_id' => $salId,
            ]));
        }

        $db->transComplete();

        return ['ok' => true, 'salary_id' => $salId, 'monthly_gross' => $gross, 'net_salary' => $net];
    }

    /**
     * Multi-step payroll creation + validation + exact bcmath calculation.
     */
    public function processMonthlyPayroll(int $tenantId, int $month, int $year, array $scope, int $actorUserId): array
    {
        $db = Database::connect();
        $daysInMonth = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
        $periodStart = sprintf('%04d-%02d-01', $year, $month);
        $periodEnd   = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);

        $empQ = $db->table('hr_employees')
            ->where('tenant_id', $tenantId)
            ->where('deleted_at', null)
            ->where('date_of_joining <=', $periodEnd)
            ->groupStart()->where('last_working_date', null)->orWhere('last_working_date >=', $periodStart)->groupEnd()
            ->whereNotIn('status', ['Draft', 'Suspended']);

        if (! empty($scope['company_id'])) {
            $empQ->where('company_id', (int) $scope['company_id']);
        }
        if (! empty($scope['branch_id'])) {
            $empQ->where('branch_id', (int) $scope['branch_id']);
        }
        if (! empty($scope['department_id'])) {
            $empQ->where('department_id', (int) $scope['department_id']);
        }
        $employees = $empQ->get()->getResultArray();
        if ($employees === []) {
            return ['ok' => false, 'message' => 'No eligible active employees found for this payroll period.'];
        }

        $runCode = $this->sequences->nextCode('PAY', $tenantId, 4);
        $now = date('Y-m-d H:i:s');

        $db->transStart();

        $this->runs->insert([
            'tenant_id'     => $tenantId,
            'run_code'      => $runCode,
            'payroll_month' => $month,
            'payroll_year'  => $year,
            'company_id'    => ! empty($scope['company_id']) ? (int) $scope['company_id'] : null,
            'branch_id'     => ! empty($scope['branch_id']) ? (int) $scope['branch_id'] : null,
            'department_id' => ! empty($scope['department_id']) ? (int) $scope['department_id'] : null,
            'status'        => 'Processing',
            'processed_by'  => $actorUserId,
        ]);
        $runId = (int) $this->runs->getInsertID();

        $matrix = $this->attendance->getMonthlyMatrix($tenantId, $month, $year, ! empty($scope['department_id']) ? (int) $scope['department_id'] : null);
        $matrixByEmp = [];
        foreach ($matrix['rows'] as $mr) {
            $matrixByEmp[(int) $mr['employee']['id']] = $mr;
        }

        $warnings = [];
        $runGross = '0.00';
        $runDed   = '0.00';
        $runEr    = '0.00';
        $runNet   = '0.00';
        $empCount = 0;

        foreach ($employees as $emp) {
            $eid = (int) $emp['id'];

            // Prevent duplicate non-reversed payroll for same employee & month/year
            $dup = $db->table('hr_payroll_items pi')
                ->join('hr_payroll_runs pr', 'pr.id = pi.payroll_run_id', 'inner')
                ->where('pi.employee_id', $eid)
                ->where('pi.payroll_month', $month)
                ->where('pi.payroll_year', $year)
                ->where('pi.is_reversed', 0)
                ->where('pr.status !=', 'Reversed')
                ->countAllResults();

            if ($dup > 0) {
                $warnings[] = "{$emp['employee_code']}: Skipped (payroll already exists for {$month}/{$year}).";
                continue;
            }

            $salary = $db->table('hr_employee_salaries')
                ->where('employee_id', $eid)
                ->where('effective_from <=', $periodEnd)
                ->groupStart()->where('effective_to >=', $periodStart)->orWhere('effective_to', null)->groupEnd()
                ->orderBy('effective_from', 'DESC')
                ->get()
                ->getRowArray();

            if (! $salary) {
                $warnings[] = "{$emp['employee_code']}: Missing salary structure.";
                continue;
            }

            $salItems = $db->table('hr_employee_salary_items')->where('employee_salary_id', (int) $salary['id'])->get()->getResultArray();
            $mRow = $matrixByEmp[$eid] ?? null;
            $payableDays = $mRow ? (float) $mRow['summary']['payable_days'] : (float) $daysInMonth;
            $lopDays     = $mRow ? (float) $mRow['summary']['lop_days'] : 0.0;
            $paidLeave   = $mRow ? (float) $mRow['summary']['paid_leave'] : 0.0;
            $otHours     = $mRow ? (float) $mRow['summary']['ot_hours'] : 0.0;

            // Exact decimal prorate factor = payable_days / month_days (never double-deduct LOP!)
            $prorateFactor = bcdiv((string) $payableDays, (string) $daysInMonth, 6);

            $empGross = '0.00';
            $empDed   = '0.00';
            $empCont  = '0.00';
            $compBreakdown = [];

            foreach ($salItems as $si) {
                $baseAmt = $this->fmt($si['amount']);
                if ($si['category'] === 'Earning') {
                    // Earnings prorated by payableDays / monthDays (handles LOP, mid-month join, mid-month exit cleanly)
                    $calcAmt = $this->roundRupee(bcmul($baseAmt, $prorateFactor, 6));
                    $empGross = bcadd($empGross, $calcAmt, 2);
                } elseif ($si['category'] === 'Deduction') {
                    $calcAmt = $this->roundRupee($baseAmt);
                    $empDed = bcadd($empDed, $calcAmt, 2);
                } else {
                    $calcAmt = $this->roundRupee($baseAmt);
                    $empCont = bcadd($empCont, $calcAmt, 2);
                }
                $compBreakdown[] = [
                    'component_code' => $si['component_code'],
                    'component_name' => $si['component_name'],
                    'category'       => $si['category'],
                    'amount'         => $calcAmt,
                ];
            }

            // Overtime addition if eligible (> 0 hours)
            $otPay = '0.00';
            if ($otHours > 0 && bccomp($salary['monthly_gross'], '0.00', 2) > 0) {
                $hourlyRate = bcdiv($salary['monthly_gross'], (string) ($daysInMonth * 8), 6);
                $otPay = $this->roundRupee(bcmul($hourlyRate, (string) $otHours, 6));
                if (bccomp($otPay, '0.00', 2) > 0) {
                    $empGross = bcadd($empGross, $otPay, 2);
                    $compBreakdown[] = ['component_code' => 'OT', 'component_name' => 'Overtime Pay', 'category' => 'Earning', 'amount' => $otPay];
                }
            }

            // Active Loan EMI & Advance Recovery
            $activeLoans = $db->table('hr_employee_loans')->where('employee_id', $eid)->where('status', 'Active')->where('outstanding_amount >', 0)->get()->getResultArray();
            foreach ($activeLoans as $ln) {
                $emi = bccomp($this->fmt($ln['monthly_emi']), $this->fmt($ln['outstanding_amount']), 2) > 0 ? $this->fmt($ln['outstanding_amount']) : $this->fmt($ln['monthly_emi']);
                $empDed = bcadd($empDed, $emi, 2);
                $compBreakdown[] = ['component_code' => 'LOAN', 'component_name' => $ln['loan_title'], 'category' => 'Deduction', 'amount' => $emi];
            }

            $net = bcsub($empGross, $empDed, 2);
            if (bccomp($net, '0.00', 2) < 0) {
                $net = '0.00';
            }

            $db->table('hr_payroll_items')->insert([
                'tenant_id'        => $tenantId,
                'payroll_run_id'   => $runId,
                'employee_id'      => $eid,
                'payroll_month'    => $month,
                'payroll_year'     => $year,
                'month_days'       => $daysInMonth,
                'payable_days'     => $payableDays,
                'lop_days'         => $lopDays,
                'paid_leave_days'  => $paidLeave,
                'overtime_hours'   => $otHours,
                'overtime_pay'     => $otPay,
                'gross_earnings'   => $empGross,
                'total_deductions' => $empDed,
                'employer_contrib' => $empCont,
                'net_salary'       => $net,
                'created_at'       => $now,
            ]);
            $itemId = (int) $db->insertID();

            foreach ($compBreakdown as $cb) {
                $db->table('hr_payroll_item_components')->insert(array_merge($cb, [
                    'tenant_id'       => $tenantId,
                    'payroll_item_id' => $itemId,
                ]));
            }

            $runGross = bcadd($runGross, $empGross, 2);
            $runDed   = bcadd($runDed, $empDed, 2);
            $runEr    = bcadd($runEr, $empCont, 2);
            $runNet   = bcadd($runNet, $net, 2);
            $empCount++;
        }

        if ($empCount === 0) {
            $this->runs->update($runId, ['status' => 'Validation Failed', 'validation_json' => json_encode($warnings)]);
            $db->transComplete();
            return ['ok' => false, 'run_id' => $runId, 'message' => implode(' ', $warnings) ?: 'No items calculated.', 'warnings' => $warnings];
        }

        $this->runs->update($runId, [
            'status'           => 'Pending Approval',
            'employee_count'   => $empCount,
            'total_gross'      => $runGross,
            'total_deductions' => $runDed,
            'total_employer'   => $runEr,
            'total_net'        => $runNet,
            'validation_json'  => json_encode($warnings),
        ]);

        $db->transComplete();

        return ['ok' => true, 'run_id' => $runId, 'run' => $this->runs->find($runId), 'warnings' => $warnings];
    }

    public function adjustPayrollItem(int $tenantId, int $itemId, string $adjustmentAmount, string $reason, int $actorUserId): array
    {
        if (trim($reason) === '') {
            return ['ok' => false, 'message' => 'Mandatory reason is required for payroll adjustment.'];
        }
        $db = Database::connect();
        $item = $db->table('hr_payroll_items pi')->select('pi.*, pr.status as run_status')->join('hr_payroll_runs pr', 'pr.id = pi.payroll_run_id')->where('pi.id', $itemId)->where('pi.tenant_id', $tenantId)->get()->getRowArray();
        if (! $item) {
            return ['ok' => false, 'message' => 'Payroll item not found.'];
        }
        if (in_array($item['run_status'], ['Finalized', 'Paid', 'Partially Paid'], true)) {
            return ['ok' => false, 'message' => 'Finalized payroll is immutable and cannot be directly edited.'];
        }

        $adj = $this->fmt($adjustmentAmount);
        $newGross = bcadd($this->fmt($item['gross_earnings']), $adj, 2);
        $newNet   = bcsub($newGross, $this->fmt($item['total_deductions']), 2);
        if (bccomp($newNet, '0.00', 2) < 0) {
            $newNet = '0.00';
        }

        $db->table('hr_payroll_items')->where('id', $itemId)->update([
            'adjustment_amount' => $adj,
            'adjustment_reason' => $reason,
            'gross_earnings'    => $newGross,
            'net_salary'        => $newNet,
        ]);

        $this->recalculateRunTotals((int) $item['payroll_run_id']);
        $this->audit->log($tenantId, 'payroll_item', $itemId, $actorUserId, 'adjusted', "Adjusted payroll item by {$adj}: {$reason}");
        return ['ok' => true];
    }

    public function approveRun(int $tenantId, int $runId, int $actorUserId): array
    {
        $run = $this->runs->where('tenant_id', $tenantId)->find($runId);
        if (! $run || $run['status'] !== 'Pending Approval') {
            return ['ok' => false, 'message' => 'Payroll run must be in Pending Approval state.'];
        }
        $this->runs->update($runId, ['status' => 'Approved', 'approved_by' => $actorUserId]);
        $this->audit->log($tenantId, 'payroll_run', $runId, $actorUserId, 'approved', "Approved payroll {$run['run_code']}");
        return ['ok' => true];
    }

    public function finalizeRun(int $tenantId, int $runId, int $actorUserId): array
    {
        $db = Database::connect();
        $run = $this->runs->where('tenant_id', $tenantId)->find($runId);
        if (! $run || ! in_array($run['status'], ['Approved', 'Pending Approval'], true)) {
            return ['ok' => false, 'message' => 'Payroll run must be approved before finalization.'];
        }

        $now = date('Y-m-d H:i:s');
        $db->transStart();

        $this->runs->update($runId, [
            'status'       => 'Finalized',
            'finalized_by' => $actorUserId,
            'finalized_at' => $now,
        ]);

        $items = $db->table('hr_payroll_items pi')
            ->select('pi.*, e.department_id')
            ->join('hr_employees e', 'e.id = pi.employee_id', 'inner')
            ->where('pi.payroll_run_id', $runId)
            ->get()
            ->getResultArray();

        $deptTotals = [];
        foreach ($items as $it) {
            // Generate payslip idempotently
            $psExists = $db->table('hr_payslips')->where('payroll_item_id', (int) $it['id'])->get()->getRowArray();
            if (! $psExists) {
                $psNo = sprintf('PS-%04d%02d-%04d', (int) $it['payroll_year'], (int) $it['payroll_month'], (int) $it['id']);
                $db->table('hr_payslips')->insert([
                    'tenant_id'       => $tenantId,
                    'payslip_number'  => $psNo,
                    'payroll_run_id'  => $runId,
                    'payroll_item_id' => (int) $it['id'],
                    'employee_id'     => (int) $it['employee_id'],
                    'payroll_month'   => (int) $it['payroll_month'],
                    'payroll_year'    => (int) $it['payroll_year'],
                    'generated_at'    => $now,
                ]);
            }

            $deptKey = (int) ($it['department_id'] ?? 0);
            $deptTotals[$deptKey] = bcadd($deptTotals[$deptKey] ?? '0.00', $this->fmt($it['net_salary']), 2);

            $this->notifications->notifyEmployee((int) $it['employee_id'], 'Payslip Available', sprintf('Your payslip for %02d/%04d is ready.', (int) $it['payroll_month'], (int) $it['payroll_year']), '/hr/ess');
        }

        // Idempotent Finance Salary Expense Posting (department-wise + overall)
        foreach ($deptTotals as $deptId => $amt) {
            $ref = sprintf('PAYRUN-%04d-%02d-R%d-D%d', (int) $run['payroll_year'], (int) $run['payroll_month'], $runId, $deptId);
            if (! $db->table('hr_finance_postings')->where('posting_ref', $ref)->get()->getRowArray()) {
                $db->table('hr_finance_postings')->insert([
                    'tenant_id'      => $tenantId,
                    'payroll_run_id' => $runId,
                    'posting_ref'    => $ref,
                    'entry_type'     => 'Salary Expense',
                    'department_id'  => $deptId > 0 ? $deptId : null,
                    'amount'         => $amt,
                    'posted_by'      => $actorUserId,
                    'created_at'     => $now,
                ]);
            }
        }

        $db->transComplete();

        $this->audit->log($tenantId, 'payroll_run', $runId, $actorUserId, 'finalized', "Finalized payroll {$run['run_code']} & generated payslips");
        return ['ok' => true, 'run' => $this->runs->find($runId)];
    }

    public function recordPayment(int $tenantId, int $runId, int $actorUserId, string $mode = 'Bank Transfer', ?string $ref = null): array
    {
        $db = Database::connect();
        $run = $this->runs->where('tenant_id', $tenantId)->find($runId);
        if (! $run || ! in_array($run['status'], ['Finalized', 'Partially Paid'], true)) {
            return ['ok' => false, 'message' => 'Only finalized payroll runs can be marked paid.'];
        }
        $today = date('Y-m-d');
        $now = date('Y-m-d H:i:s');
        $items = $db->table('hr_payroll_items')->where('payroll_run_id', $runId)->where('payment_status !=', 'Paid')->get()->getResultArray();
        foreach ($items as $it) {
            $db->table('hr_salary_payments')->insert([
                'tenant_id'       => $tenantId,
                'payroll_run_id'  => $runId,
                'payroll_item_id' => (int) $it['id'],
                'employee_id'     => (int) $it['employee_id'],
                'amount'          => $it['net_salary'],
                'payment_date'    => $today,
                'payment_mode'    => $mode,
                'reference_no'    => $ref ?: ($run['run_code'] . '-' . $it['id']),
                'paid_by'         => $actorUserId,
                'created_at'      => $now,
            ]);
            $db->table('hr_payroll_items')->where('id', (int) $it['id'])->update(['payment_status' => 'Paid']);
        }
        $this->runs->update($runId, ['status' => 'Paid']);
        return ['ok' => true];
    }

    /**
     * Whitelisted restricted salary formula parser (no eval()). Supports BASIC, GROSS, CTC, etc. and + - * / ( ).
     */
    public function evaluateSafeFormula(string $expr, array $vars): string
    {
        $clean = strtoupper(trim($expr));
        foreach ($vars as $k => $v) {
            $clean = preg_replace('/\b' . preg_quote(strtoupper((string) $k), '/') . '\b/', $this->fmt($v), $clean);
        }
        if (! preg_match('/^[0-9+\-*\/().\s]+$/', $clean)) {
            throw new \InvalidArgumentException('Disallowed tokens in salary formula: ' . $expr);
        }
        // Safe RPN shunting-yard evaluation using bcmath
        return $this->evalRpn($clean);
    }

    private function evalRpn(string $expr): string
    {
        $tokens = [];
        preg_match_all('/\d+(?:\.\d+)?|[+\-*\/()]/', str_replace(' ', '', $expr), $m);
        $tokens = $m[0] ?? [];
        $out = [];
        $ops = [];
        $prec = ['+' => 1, '-' => 1, '*' => 2, '/' => 2];

        foreach ($tokens as $tok) {
            if (is_numeric($tok)) {
                $out[] = $tok;
            } elseif ($tok === '(') {
                $ops[] = $tok;
            } elseif ($tok === ')') {
                while ($ops !== [] && end($ops) !== '(') {
                    $out[] = array_pop($ops);
                }
                array_pop($ops);
            } else {
                while ($ops !== [] && end($ops) !== '(' && ($prec[end($ops)] ?? 0) >= ($prec[$tok] ?? 0)) {
                    $out[] = array_pop($ops);
                }
                $ops[] = $tok;
            }
        }
        while ($ops !== []) {
            $out[] = array_pop($ops);
        }

        $stack = [];
        foreach ($out as $tok) {
            if (is_numeric($tok)) {
                $stack[] = (string) $tok;
                continue;
            }
            $b = array_pop($stack) ?? '0';
            $a = array_pop($stack) ?? '0';
            $stack[] = match ($tok) {
                '+' => bcadd($a, $b, 6),
                '-' => bcsub($a, $b, 6),
                '*' => bcmul($a, $b, 6),
                '/' => bccomp($b, '0', 6) === 0 ? '0' : bcdiv($a, $b, 6),
                default => '0',
            };
        }
        return $this->roundRupee($stack[0] ?? '0.00');
    }

    private function recalculateRunTotals(int $runId): void
    {
        $items = Database::connect()->table('hr_payroll_items')->where('payroll_run_id', $runId)->get()->getResultArray();
        $g = '0.00';
        $d = '0.00';
        $e = '0.00';
        $n = '0.00';
        foreach ($items as $it) {
            $g = bcadd($g, $this->fmt($it['gross_earnings']), 2);
            $d = bcadd($d, $this->fmt($it['total_deductions']), 2);
            $e = bcadd($e, $this->fmt($it['employer_contrib']), 2);
            $n = bcadd($n, $this->fmt($it['net_salary']), 2);
        }
        $this->runs->update($runId, ['total_gross' => $g, 'total_deductions' => $d, 'total_employer' => $e, 'total_net' => $n]);
    }

    private function roundRupee(string $dec): string
    {
        return number_format((float) bcdiv(bcadd($dec, '0.5', 6), '1', 0), 2, '.', '');
    }

    private function fmt(mixed $val): string
    {
        return number_format((float) $val, 2, '.', '');
    }
}
