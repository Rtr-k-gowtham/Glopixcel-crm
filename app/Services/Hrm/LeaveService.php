<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use App\Models\Hrm\LeaveRequestModel;
use Config\Database;

class LeaveService
{
    public function __construct(
        private readonly LeaveRequestModel $requests = new LeaveRequestModel(),
        private readonly HolidayService $holidays = new HolidayService(),
        private readonly AuditService $audit = new AuditService(),
        private readonly NotificationService $notifications = new NotificationService()
    ) {
    }

    public function getBalances(int $tenantId, int $employeeId, ?int $year = null): array
    {
        $y = $year ?: (int) date('Y');
        return Database::connect()->table('hr_leave_balances lb')
            ->select('lb.*, lt.code, lt.name, lt.is_paid')
            ->join('hr_leave_types lt', 'lt.id = lb.leave_type_id', 'inner')
            ->where('lb.tenant_id', $tenantId)
            ->where('lb.employee_id', $employeeId)
            ->where('lb.leave_year', $y)
            ->get()
            ->getResultArray();
    }

    public function applyLeave(int $tenantId, int $employeeId, array $data, int $actorUserId): array
    {
        $db = Database::connect();
        $leaveTypeId = (int) ($data['leave_type_id'] ?? 0);
        $start = trim((string) ($data['start_date'] ?? ''));
        $end   = trim((string) ($data['end_date'] ?? $start));
        $portion = ($data['day_portion'] ?? 'Full Day') === 'Half Day' ? 'Half Day' : 'Full Day';

        if ($leaveTypeId <= 0 || $start === '' || $end === '' || $end < $start) {
            return ['ok' => false, 'message' => 'Valid leave type and date range are required.'];
        }

        $emp = $db->table('hr_employees')->where('id', $employeeId)->where('tenant_id', $tenantId)->get()->getRowArray();
        $lt  = $db->table('hr_leave_types')->where('id', $leaveTypeId)->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $emp || ! $lt) {
            return ['ok' => false, 'message' => 'Employee or leave type not found.'];
        }

        if ($emp['status'] === 'Probation' && (int) $lt['probation_eligible'] === 0) {
            return ['ok' => false, 'message' => "{$lt['name']} is not eligible during probation."];
        }

        $policy = $db->table('hr_leave_policies')->where('tenant_id', $tenantId)->where('status', 'Active')->get()->getRowArray();
        $days = $this->calculateLeaveDays($tenantId, $emp, $start, $end, $portion, $policy ?: []);
        if ($days <= 0) {
            return ['ok' => false, 'message' => 'Selected date range contains only holidays or weekly offs.'];
        }

        $db->transStart();

        // Prevent duplicate or overlapping Pending/Approved leave requests
        $overlap = $db->table('hr_leave_requests')
            ->where('employee_id', $employeeId)
            ->whereIn('status', ['Pending', 'Manager Approved', 'Approved'])
            ->where('start_date <=', $end)
            ->where('end_date >=', $start)
            ->countAllResults();

        if ($overlap > 0) {
            $db->transRollback();
            return ['ok' => false, 'message' => 'An overlapping leave request already exists for these dates.'];
        }

        // Balance check for paid leaves
        if ((int) $lt['is_paid'] === 1) {
            $year = (int) date('Y', strtotime($start));
            $bal = $db->table('hr_leave_balances')
                ->where('employee_id', $employeeId)
                ->where('leave_type_id', $leaveTypeId)
                ->where('leave_year', $year)
                ->get()
                ->getRowArray();
            $avail = $bal ? (float) $bal['balance'] : 0.0;
            $allowNegative = $policy && (int) $policy['allow_negative'] === 1;
            if (! $allowNegative && $days > $avail) {
                $db->transRollback();
                return ['ok' => false, 'message' => "Insufficient {$lt['code']} balance (Available: {$avail}d, Requested: {$days}d)."];
            }
        }

        $this->requests->insert([
            'tenant_id'       => $tenantId,
            'employee_id'     => $employeeId,
            'leave_type_id'   => $leaveTypeId,
            'start_date'      => $start,
            'end_date'        => $end,
            'day_portion'     => $portion,
            'total_days'      => $days,
            'reason'          => trim((string) ($data['reason'] ?? '')),
            'contact_info'    => $data['contact_info'] ?? null,
            'attachment_path' => $data['attachment_path'] ?? null,
            'status'          => 'Pending',
            'manager_id'      => $emp['reporting_manager_id'] ?? null,
        ]);
        $reqId = (int) $this->requests->getInsertID();

        $db->transComplete();

        if (! empty($emp['reporting_manager_id'])) {
            $this->notifications->notifyEmployee((int) $emp['reporting_manager_id'], 'Leave Approval Needed', "{$emp['full_name']} applied {$days}d {$lt['code']} ({$start} - {$end}).", '/hr/leave/requests');
        }

        return ['ok' => true, 'id' => $reqId, 'total_days' => $days, 'request' => $this->requests->find($reqId)];
    }

    public function decideLeave(int $tenantId, int $requestId, int $reviewerUserId, string $decision, ?string $notes = null): array
    {
        $db = Database::connect();
        $req = $this->requests->where('tenant_id', $tenantId)->find($requestId);
        if (! $req) {
            return ['ok' => false, 'message' => 'Leave request not found.'];
        }

        $decision = strtolower(trim($decision));
        if (! in_array($decision, ['approve', 'reject', 'cancel'], true)) {
            return ['ok' => false, 'message' => 'Invalid leave action.'];
        }

        $emp = $db->table('hr_employees')->where('id', (int) $req['employee_id'])->get()->getRowArray();
        $lt  = $db->table('hr_leave_types')->where('id', (int) $req['leave_type_id'])->get()->getRowArray();
        $year = (int) date('Y', strtotime((string) $req['start_date']));
        $now = date('Y-m-d H:i:s');

        $db->transStart();

        if ($decision === 'approve') {
            if ($req['status'] === 'Approved') {
                $db->transRollback();
                return ['ok' => true, 'message' => 'Already approved.'];
            }

            if ($lt && (int) $lt['is_paid'] === 1) {
                $dedupeKey = "leave-consume-{$requestId}";
                $alreadyTxn = $db->table('hr_leave_transactions')->where('dedupe_key', $dedupeKey)->get()->getRowArray();
                if (! $alreadyTxn) {
                    $bal = $db->table('hr_leave_balances')
                        ->where('employee_id', (int) $req['employee_id'])
                        ->where('leave_type_id', (int) $req['leave_type_id'])
                        ->where('leave_year', $year)
                        ->get()
                        ->getRowArray();
                    if (! $bal) {
                        $db->transRollback();
                        return ['ok' => false, 'message' => 'Leave balance record missing.'];
                    }
                    $newUsed = round((float) $bal['used'] + (float) $req['total_days'], 2);
                    $newBal  = round((float) $bal['balance'] - (float) $req['total_days'], 2);
                    $db->table('hr_leave_balances')->where('id', (int) $bal['id'])->update([
                        'used'       => $newUsed,
                        'balance'    => $newBal,
                        'updated_at' => $now,
                    ]);
                    $db->table('hr_leave_transactions')->insert([
                        'tenant_id'     => $tenantId,
                        'employee_id'   => (int) $req['employee_id'],
                        'leave_type_id' => (int) $req['leave_type_id'],
                        'leave_year'    => $year,
                        'txn_type'      => 'Consumption',
                        'days'          => -(float) $req['total_days'],
                        'balance_after' => $newBal,
                        'reference_id'  => $requestId,
                        'dedupe_key'    => $dedupeKey,
                        'remarks'       => "Leave {$req['start_date']} to {$req['end_date']}",
                        'created_by'    => $reviewerUserId,
                        'created_at'    => $now,
                    ]);
                }
            }

            $this->requests->update($requestId, [
                'status'         => 'Approved',
                'approved_by'    => $reviewerUserId,
                'approval_notes' => $notes,
                'decided_at'     => $now,
            ]);

            // Mark attendance as L + sync to Task Management leave table if user linked
            $cur = strtotime((string) $req['start_date']);
            $end = strtotime((string) $req['end_date']);
            while ($cur <= $end) {
                $d = date('Y-m-d', $cur);
                $att = $db->table('hr_attendance')->where('employee_id', (int) $req['employee_id'])->where('attendance_date', $d)->get()->getRowArray();
                if ($att) {
                    $db->table('hr_attendance')->where('id', (int) $att['id'])->update(['status_code' => 'L', 'updated_at' => $now]);
                } else {
                    $db->table('hr_attendance')->insert([
                        'tenant_id'       => $tenantId,
                        'employee_id'     => (int) $req['employee_id'],
                        'attendance_date' => $d,
                        'status_code'     => 'L',
                        'source'          => 'Leave Sync',
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ]);
                }
                $cur = strtotime('+1 day', $cur);
            }
            if ($emp && ! empty($emp['user_id']) && $db->tableExists('tm_employee_leaves')) {
                $db->table('tm_employee_leaves')->insert([
                    'tenant_id'  => $tenantId,
                    'user_id'    => (int) $emp['user_id'],
                    'start_date' => $req['start_date'],
                    'end_date'   => $req['end_date'],
                    'leave_type' => $lt['name'] ?? 'Leave',
                    'status'     => 'Approved',
                    'reason'     => 'Approved HR Leave #' . $requestId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        } else {
            $newStatus = $decision === 'cancel' ? 'Cancelled' : 'Rejected';
            // If reversing a previously approved paid leave, credit back balance atomically
            if ($req['status'] === 'Approved' && $lt && (int) $lt['is_paid'] === 1) {
                $revKey = "leave-rev-{$requestId}";
                if (! $db->table('hr_leave_transactions')->where('dedupe_key', $revKey)->get()->getRowArray()) {
                    $bal = $db->table('hr_leave_balances')->where('employee_id', (int) $req['employee_id'])->where('leave_type_id', (int) $req['leave_type_id'])->where('leave_year', $year)->get()->getRowArray();
                    if ($bal) {
                        $newUsed = max(0.0, round((float) $bal['used'] - (float) $req['total_days'], 2));
                        $newBal  = round((float) $bal['balance'] + (float) $req['total_days'], 2);
                        $db->table('hr_leave_balances')->where('id', (int) $bal['id'])->update(['used' => $newUsed, 'balance' => $newBal, 'updated_at' => $now]);
                        $db->table('hr_leave_transactions')->insert([
                            'tenant_id' => $tenantId, 'employee_id' => (int) $req['employee_id'], 'leave_type_id' => (int) $req['leave_type_id'],
                            'leave_year' => $year, 'txn_type' => 'Reversal', 'days' => (float) $req['total_days'], 'balance_after' => $newBal,
                            'reference_id' => $requestId, 'dedupe_key' => $revKey, 'remarks' => "Leave {$newStatus}", 'created_by' => $reviewerUserId, 'created_at' => $now,
                        ]);
                    }
                }
            }
            $this->requests->update($requestId, [
                'status'         => $newStatus,
                'approved_by'    => $reviewerUserId,
                'approval_notes' => $notes,
                'decided_at'     => $now,
            ]);
        }

        $db->transComplete();

        $this->notifications->notifyEmployee((int) $req['employee_id'], 'Leave Request ' . ucfirst($decision), "Your leave ({$req['start_date']} to {$req['end_date']}) is {$decision}.", '/hr/ess');
        return ['ok' => true, 'request' => $this->requests->find($requestId)];
    }

    public function accrueMonthlyLeaves(?string $monthKey = null): int
    {
        $db = Database::connect();
        $ym = $monthKey ?: date('Y-m');
        $year = (int) substr($ym, 0, 4);
        $now = date('Y-m-d H:i:s');

        $employees = $db->table('hr_employees')->where('deleted_at', null)->whereIn('status', ['Active', 'Probation'])->get()->getResultArray();
        $types     = $db->table('hr_leave_types')->where('status', 'Active')->where('monthly_accrual >', 0)->get()->getResultArray();
        $accrued   = 0;

        foreach ($employees as $emp) {
            $eid = (int) $emp['id'];
            $tid = (int) $emp['tenant_id'];
            foreach ($types as $lt) {
                $ltId = (int) $lt['id'];
                if ($emp['status'] === 'Probation' && (int) $lt['probation_eligible'] === 0) {
                    continue;
                }
                $dedupeKey = "accrual-{$ym}-e{$eid}-lt{$ltId}";
                if ($db->table('hr_leave_transactions')->where('dedupe_key', $dedupeKey)->get()->getRowArray()) {
                    continue;
                }
                $bal = $db->table('hr_leave_balances')->where('employee_id', $eid)->where('leave_type_id', $ltId)->where('leave_year', $year)->get()->getRowArray();
                $amt = (float) $lt['monthly_accrual'];
                if ($bal) {
                    $newAcc = round((float) $bal['accrued'] + $amt, 2);
                    $newBal = min((float) $lt['max_accumulation'], round((float) $bal['balance'] + $amt, 2));
                    $db->table('hr_leave_balances')->where('id', (int) $bal['id'])->update(['accrued' => $newAcc, 'balance' => $newBal, 'updated_at' => $now]);
                } else {
                    $newBal = $amt;
                    $db->table('hr_leave_balances')->insert(['tenant_id' => $tid, 'employee_id' => $eid, 'leave_type_id' => $ltId, 'leave_year' => $year, 'accrued' => $amt, 'balance' => $newBal, 'updated_at' => $now]);
                }
                $db->table('hr_leave_transactions')->insert([
                    'tenant_id' => $tid, 'employee_id' => $eid, 'leave_type_id' => $ltId, 'leave_year' => $year,
                    'txn_type' => 'Monthly Accrual', 'days' => $amt, 'balance_after' => $newBal,
                    'dedupe_key' => $dedupeKey, 'remarks' => "Monthly accrual {$ym}", 'created_at' => $now,
                ]);
                $accrued++;
            }
        }
        return $accrued;
    }

    public function getTeamCalendar(int $tenantId, bool $canSeePrivateReason = false): array
    {
        $rows = Database::connect()->table('hr_leave_requests lr')
            ->select('lr.id, lr.employee_id, lr.start_date, lr.end_date, lr.status, lr.day_portion, lr.reason, e.full_name, e.employee_code, lt.name as leave_name')
            ->join('hr_employees e', 'e.id = lr.employee_id', 'inner')
            ->join('hr_leave_types lt', 'lt.id = lr.leave_type_id', 'inner')
            ->where('lr.tenant_id', $tenantId)
            ->whereIn('lr.status', ['Approved', 'Pending'])
            ->orderBy('lr.start_date', 'ASC')
            ->get()
            ->getResultArray();

        if (! $canSeePrivateReason) {
            foreach ($rows as &$r) {
                $r['reason'] = 'Confidential';
            }
        }
        return $rows;
    }

    private function calculateLeaveDays(int $tenantId, array $emp, string $start, string $end, string $portion, array $policy): float
    {
        if ($start === $end && $portion === 'Half Day') {
            return 0.5;
        }
        $excludeHol = ! isset($policy['exclude_holidays']) || (int) $policy['exclude_holidays'] === 1;
        $excludeWo  = ! isset($policy['exclude_weekly_offs']) || (int) $policy['exclude_weekly_offs'] === 1;

        $holMap = $excludeHol ? $this->holidays->getHolidayDatesMap($tenantId, $start, $end, ! empty($emp['holiday_group_id']) ? (int) $emp['holiday_group_id'] : null, ! empty($emp['branch_id']) ? (int) $emp['branch_id'] : null) : [];
        $woDays = $excludeWo ? $this->holidays->getWeeklyOffDays($tenantId, ! empty($emp['weekly_off_policy_id']) ? (int) $emp['weekly_off_policy_id'] : null) : [];

        $count = 0.0;
        $cur = strtotime($start);
        $endTs = strtotime($end);
        while ($cur <= $endTs) {
            $d = date('Y-m-d', $cur);
            $isHol = isset($holMap[$d]);
            $isWo  = in_array((int) date('w', $cur), $woDays, true);
            if (! $isHol && ! $isWo) {
                $count += 1.0;
            }
            $cur = strtotime('+1 day', $cur);
        }
        return $count;
    }
}
