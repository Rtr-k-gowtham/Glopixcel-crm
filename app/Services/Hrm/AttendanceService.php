<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use App\Models\Hrm\AttendanceModel;
use Config\Database;

class AttendanceService
{
    public function __construct(
        private readonly AttendanceModel $attendance = new AttendanceModel(),
        private readonly AuditService $audit = new AuditService(),
        private readonly NotificationService $notifications = new NotificationService()
    ) {
    }

    public function getShiftForEmployee(int $tenantId, int $employeeId, string $date): ?array
    {
        $db = Database::connect();
        $assign = $db->table('hr_shift_assignments')
            ->where('tenant_id', $tenantId)
            ->where('employee_id', $employeeId)
            ->where('effective_from <=', $date)
            ->groupStart()->where('effective_to >=', $date)->orWhere('effective_to', null)->groupEnd()
            ->orderBy('effective_from', 'DESC')
            ->get()
            ->getRowArray();

        $shiftId = $assign ? (int) $assign['shift_id'] : null;
        if ($shiftId === null) {
            $emp = $db->table('hr_employees')->select('shift_id')->where('id', $employeeId)->get()->getRowArray();
            $shiftId = $emp && ! empty($emp['shift_id']) ? (int) $emp['shift_id'] : null;
        }
        if ($shiftId === null) {
            $first = $db->table('hr_shifts')->where('tenant_id', $tenantId)->where('status', 'Active')->get()->getRowArray();
            return $first ?: null;
        }
        return $db->table('hr_shifts')->where('id', $shiftId)->get()->getRowArray() ?: null;
    }

    public function checkIn(int $tenantId, int $employeeId, ?string $workMode = null, ?string $timestamp = null, string $source = 'Web', ?int $actorUserId = null): array
    {
        $db = Database::connect();
        $now = $timestamp ?: date('Y-m-d H:i:s');
        $date = substr($now, 0, 10);

        $existing = $this->attendance->where('employee_id', $employeeId)->where('attendance_date', $date)->first();
        if ($existing && ! empty($existing['check_in_at'])) {
            return ['ok' => false, 'already_checked_in' => true, 'message' => 'Check-in already recorded for ' . $date];
        }

        $shift = $this->getShiftForEmployee($tenantId, $employeeId, $date);
        $lateMins = 0;
        if ($shift && (int) $shift['is_flexible'] === 0) {
            $shiftStartTs = strtotime($date . ' ' . $shift['start_time'] . ':00');
            $graceTs = $shiftStartTs + (((int) $shift['grace_minutes']) * 60);
            $inTs = strtotime($now);
            if ($inTs > $graceTs) {
                $lateMins = (int) floor(($inTs - $shiftStartTs) / 60);
            }
        }

        $mode = $workMode ?: 'Office';
        $data = [
            'tenant_id'       => $tenantId,
            'employee_id'     => $employeeId,
            'attendance_date' => $date,
            'shift_id'        => $shift ? (int) $shift['id'] : null,
            'check_in_at'     => $now,
            'late_minutes'    => $lateMins,
            'status_code'     => $mode === 'Remote' ? 'WFH' : 'MP',
            'source'          => $source,
            'work_mode'       => $mode,
            'created_by'      => $actorUserId,
        ];

        if ($existing) {
            $this->attendance->update((int) $existing['id'], $data);
            $attId = (int) $existing['id'];
        } else {
            $this->attendance->insert($data);
            $attId = (int) $this->attendance->getInsertID();
        }

        $db->table('hr_attendance_logs')->insert([
            'tenant_id'     => $tenantId,
            'attendance_id' => $attId,
            'employee_id'   => $employeeId,
            'punch_type'    => 'IN',
            'punch_at'      => $now,
            'source'        => $source,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'id' => $attId, 'attendance' => $this->attendance->find($attId)];
    }

    public function checkOut(int $tenantId, int $employeeId, ?string $timestamp = null, string $source = 'Web', ?int $actorUserId = null, array $options = []): array
    {
        $now = $timestamp ?: date('Y-m-d H:i:s');
        $date = substr($now, 0, 10);

        // Support overnight shift checkouts where check-in occurred yesterday and today hasn't been checked in
        $rec = $this->findActivePunchRecord($tenantId, $employeeId, $date);
        if ($rec) {
            $date = (string) $rec['attendance_date'];
        }

        if (! $rec || empty($rec['check_in_at'])) {
            return ['ok' => false, 'message' => 'No active check-in found.'];
        }

        $inTs  = strtotime((string) $rec['check_in_at']);
        $outTs = strtotime($now);
        if ($outTs <= $inTs) {
            return ['ok' => false, 'message' => 'Check-out time must be after check-in time.'];
        }

        $shift = $rec['shift_id']
            ? Database::connect()->table('hr_shifts')->where('id', (int) $rec['shift_id'])->get()->getRowArray()
            : $this->getShiftForEmployee($tenantId, $employeeId, $date);

        $grossMins = (int) floor(($outTs - $inTs) / 60);
        $breakMins = $shift ? (int) $shift['break_minutes'] : 60;
        if ($grossMins <= $breakMins + 60) {
            $breakMins = 0;
        }
        $netMins = max(0, $grossMins - $breakMins);

        $fullMins = $shift ? (int) round(((float) $shift['min_full_day_hours']) * 60) : 480;
        $halfMins = $shift ? (int) round(((float) $shift['min_half_day_hours']) * 60) : 240;

        $db = Database::connect();
        $workingEval = $this->evaluateWorkingHoursCheckout($rec, $shift, $outTs, $netMins, $fullMins);
        $permReq = $this->findEarlyPermissionRequest($tenantId, $employeeId, $date);
        $permReason = trim((string) ($options['permission_reason'] ?? ''));
        $createdPermissionId = null;

        if (! empty($options['require_early_permission']) && $workingEval['is_working_hours'] && (! $permReq || $permReq['status'] !== 'Approved')) {
            if ($permReason === '') {
                return [
                    'ok'                  => false,
                    'requires_permission' => true,
                    'working_hours'       => $workingEval,
                    'message'             => 'You are checking out during working hours. Please enter a reason to ask for early check-out permission.',
                ];
            }

            if (! $permReq) {
                $nowStr = date('Y-m-d H:i:s');
                $db->table('hr_attendance_requests')->insert([
                    'tenant_id'              => $tenantId,
                    'employee_id'            => $employeeId,
                    'attendance_date'        => $date,
                    'request_type'           => 'Early Checkout Permission',
                    'requested_check_in'     => $rec['check_in_at'],
                    'requested_check_out'    => $now,
                    'requested_shift_id'     => $rec['shift_id'] ? (int) $rec['shift_id'] : null,
                    'original_snapshot_json' => json_encode($rec),
                    'reason'                 => $permReason,
                    'status'                 => 'Pending',
                    'created_at'             => $nowStr,
                    'updated_at'             => $nowStr,
                ]);
                $createdPermissionId = (int) $db->insertID();
                $this->notifyEarlyCheckoutApprovers($tenantId, $employeeId, $date, $now, $permReason);
                $this->audit->log($tenantId, 'attendance_regularization', $createdPermissionId, $actorUserId, 'requested', "Requested early check-out permission on {$date}: {$permReason}", $rec);
            } else {
                $createdPermissionId = (int) $permReq['id'];
            }
        }

        $earlyMins = 0;
        $overtimeMins = 0;
        if ($shift && (int) $shift['is_flexible'] === 0) {
            $endBaseDate = ((int) $shift['is_overnight'] === 1) ? date('Y-m-d', strtotime($date . ' +1 day')) : $date;
            $shiftEndTs  = strtotime($endBaseDate . ' ' . $shift['end_time'] . ':00');
            if ($outTs < ($shiftEndTs - ((int) $shift['early_exit_grace_mins']) * 60)) {
                $earlyMins = (int) floor(($shiftEndTs - $outTs) / 60);
            }
        }
        if ($shift && (int) $shift['overtime_eligible'] === 1 && $netMins > $fullMins) {
            $diff = $netMins - $fullMins;
            if ($diff >= 30) {
                $overtimeMins = $diff;
            }
        }

        $statusCode = $rec['work_mode'] === 'Remote' ? 'WFH' : 'P';
        if ($netMins < $halfMins) {
            $statusCode = 'A';
        } elseif ($netMins < $fullMins) {
            $statusCode = 'HD';
        }
        if ($permReq && $permReq['status'] === 'Approved' && $statusCode === 'A') {
            $statusCode = 'HD';
        }

        $updateRow = [
            'check_out_at'     => $now,
            'break_minutes'    => $breakMins,
            'gross_minutes'    => $grossMins,
            'net_minutes'      => $netMins,
            'early_exit_mins'  => $earlyMins,
            'overtime_minutes' => $overtimeMins,
            'status_code'      => $statusCode,
            'updated_by'       => $actorUserId,
        ];
        if ($permReason !== '') {
            $updateRow['notes'] = mb_substr('Early check-out permission requested: ' . $permReason, 0, 255);
        } elseif ($permReq && $permReq['status'] === 'Approved') {
            $updateRow['notes'] = 'Early check-out permission approved';
        }

        $this->attendance->update((int) $rec['id'], $updateRow);

        $db->table('hr_attendance_logs')->insert([
            'tenant_id'     => $tenantId,
            'attendance_id' => (int) $rec['id'],
            'employee_id'   => $employeeId,
            'punch_type'    => 'OUT',
            'punch_at'      => $now,
            'source'        => $source,
            'notes'         => $permReason !== '' ? mb_substr($permReason, 0, 255) : null,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return [
            'ok'                    => true,
            'attendance'            => $this->attendance->find((int) $rec['id']),
            'permission_request_id' => $createdPermissionId,
            'permission_status'     => $createdPermissionId ? 'Pending' : ($permReq['status'] ?? null),
        ];
    }

    public function getSelfPunchState(int $tenantId, ?int $employeeId): array
    {
        if ($employeeId === null || $employeeId <= 0) {
            return [
                'has_employee'     => false,
                'checked_in'       => false,
                'checked_out'      => false,
                'attendance'       => null,
                'shift'            => null,
                'working_hours'    => ['is_working_hours' => false, 'remaining_minutes' => 0, 'shift_end_label' => ''],
                'early_permission' => null,
            ];
        }

        $today = date('Y-m-d');
        $rec   = $this->findActivePunchRecord($tenantId, $employeeId, $today);
        $date  = $rec ? (string) $rec['attendance_date'] : $today;

        $shift = ($rec && ! empty($rec['shift_id']))
            ? Database::connect()->table('hr_shifts')->where('id', (int) $rec['shift_id'])->get()->getRowArray()
            : $this->getShiftForEmployee($tenantId, $employeeId, $date);

        $checkedIn  = $rec !== null && ! empty($rec['check_in_at']);
        $checkedOut = $rec !== null && ! empty($rec['check_out_at']);
        $permReq    = $this->findEarlyPermissionRequest($tenantId, $employeeId, $date);

        $workingEval = ['is_working_hours' => false, 'remaining_minutes' => 0, 'shift_end_label' => ''];
        if ($checkedIn && ! $checkedOut) {
            $nowTs     = time();
            $inTs      = strtotime((string) $rec['check_in_at']);
            $grossMins = max(0, (int) floor(($nowTs - $inTs) / 60));
            $breakMins = $shift ? (int) $shift['break_minutes'] : 60;
            if ($grossMins <= $breakMins + 60) {
                $breakMins = 0;
            }
            $netMins  = max(0, $grossMins - $breakMins);
            $fullMins = $shift ? (int) round(((float) $shift['min_full_day_hours']) * 60) : 480;
            $workingEval = $this->evaluateWorkingHoursCheckout($rec, $shift, $nowTs, $netMins, $fullMins);
        }

        return [
            'has_employee'     => true,
            'checked_in'       => $checkedIn,
            'checked_out'      => $checkedOut,
            'attendance'       => $rec,
            'shift'            => $shift,
            'working_hours'    => $workingEval,
            'early_permission' => $permReq,
        ];
    }

    private function findActivePunchRecord(int $tenantId, int $employeeId, string $date): ?array
    {
        $rec = $this->attendance->where('employee_id', $employeeId)->where('attendance_date', $date)->first();
        if ($rec && ! empty($rec['check_in_at'])) {
            return $rec;
        }

        $yesterday = date('Y-m-d', strtotime($date . ' -1 day'));
        $yRec = $this->attendance->where('employee_id', $employeeId)->where('attendance_date', $yesterday)->first();
        if ($yRec && ! empty($yRec['check_in_at']) && empty($yRec['check_out_at'])) {
            $yShift = ! empty($yRec['shift_id'])
                ? Database::connect()->table('hr_shifts')->where('id', (int) $yRec['shift_id'])->get()->getRowArray()
                : $this->getShiftForEmployee($tenantId, $employeeId, $yesterday);
            if ($yShift && (int) ($yShift['is_overnight'] ?? 0) === 1) {
                return $yRec;
            }
        }

        return $rec ?: null;
    }

    private function evaluateWorkingHoursCheckout(array $rec, ?array $shift, int $outTs, int $netMins, int $fullMins): array
    {
        $date = (string) $rec['attendance_date'];
        if ($shift && (int) $shift['is_flexible'] === 0) {
            $endBaseDate = ((int) $shift['is_overnight'] === 1) ? date('Y-m-d', strtotime($date . ' +1 day')) : $date;
            $shiftStartTs = strtotime($date . ' ' . $shift['start_time'] . ':00');
            $shiftEndTs   = strtotime($endBaseDate . ' ' . $shift['end_time'] . ':00');
            $earlyGrace   = (int) ($shift['early_exit_grace_mins'] ?? 15);
            $cutoffTs     = $shiftEndTs - ($earlyGrace * 60);
            $isWorking    = $outTs < $cutoffTs;
            $remMins      = $isWorking ? max(1, (int) ceil(($shiftEndTs - $outTs) / 60)) : 0;

            return [
                'is_working_hours'  => $isWorking,
                'remaining_minutes' => $remMins,
                'worked_minutes'    => $netMins,
                'shift_start_label' => date('h:i A', $shiftStartTs),
                'shift_end_label'   => date('h:i A', $shiftEndTs),
                'shift_name'        => (string) ($shift['name'] ?? 'Shift'),
            ];
        }

        $isWorking = $netMins < $fullMins;
        $remMins   = $isWorking ? max(1, $fullMins - $netMins) : 0;
        return [
            'is_working_hours'  => $isWorking,
            'remaining_minutes' => $remMins,
            'worked_minutes'    => $netMins,
            'shift_start_label' => ! empty($rec['check_in_at']) ? date('h:i A', strtotime((string) $rec['check_in_at'])) : '',
            'shift_end_label'   => round($fullMins / 60, 1) . 'h working shift',
            'shift_name'        => (string) ($shift['name'] ?? 'Standard Shift'),
        ];
    }

    private function findEarlyPermissionRequest(int $tenantId, int $employeeId, string $date): ?array
    {
        return Database::connect()->table('hr_attendance_requests')
            ->where('tenant_id', $tenantId)
            ->where('employee_id', $employeeId)
            ->where('attendance_date', $date)
            ->where('request_type', 'Early Checkout Permission')
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray() ?: null;
    }

    private function notifyEarlyCheckoutApprovers(int $tenantId, int $employeeId, string $date, string $checkOutAt, string $reason): void
    {
        $db  = Database::connect();
        $emp = $db->table('hr_employees')->where('id', $employeeId)->get()->getRowArray();
        if (! $emp) {
            return;
        }

        $title = 'Early Check-Out Permission Requested';
        $msg   = sprintf(
            '%s requested early check-out permission on %s at %s. Reason: %s',
            (string) ($emp['full_name'] ?? 'Employee'),
            $date,
            date('h:i A', strtotime($checkOutAt)),
            $reason
        );

        $notifiedUserIds = [];
        if (! empty($emp['reporting_manager_id'])) {
            $mgr = $db->table('hr_employees')->select('user_id')->where('id', (int) $emp['reporting_manager_id'])->get()->getRowArray();
            if ($mgr && ! empty($mgr['user_id']) && (int) $mgr['user_id'] !== (int) ($emp['user_id'] ?? 0)) {
                $notifiedUserIds[] = (int) $mgr['user_id'];
                $this->notifications->notifyUser((int) $mgr['user_id'], $title, $msg, '/hr/attendance/regularization', 'warning');
            }
        }

        $hrAdmins = $db->table('auth_groups_users agu')
            ->select('agu.user_id')
            ->join('users u', 'u.id = agu.user_id', 'inner')
            ->where('u.tenant_id', $tenantId)
            ->where('u.active', 1)
            ->whereIn('agu.group', ['hr_admin', 'admin', 'superadmin'])
            ->get()
            ->getResultArray();
        foreach ($hrAdmins as $ha) {
            $uid = (int) $ha['user_id'];
            if ($uid > 0 && $uid !== (int) ($emp['user_id'] ?? 0) && ! in_array($uid, $notifiedUserIds, true)) {
                $notifiedUserIds[] = $uid;
                $this->notifications->notifyUser($uid, $title, $msg, '/hr/attendance/regularization', 'warning');
            }
        }
    }

    public function upsertManualAttendance(int $tenantId, int $employeeId, string $date, array $data, int $actorUserId): array
    {
        $existing = $this->attendance->where('employee_id', $employeeId)->where('attendance_date', $date)->first();
        if ($existing && (int) $existing['is_finalized'] === 1) {
            return ['ok' => false, 'message' => 'Cannot edit finalized attendance locked for payroll.'];
        }

        if (! empty($data['check_in_at']) && ! empty($data['check_out_at'])) {
            if ($existing) {
                $this->attendance->update((int) $existing['id'], ['check_in_at' => $data['check_in_at'], 'source' => 'HR Manual']);
            } else {
                $this->checkIn($tenantId, $employeeId, $data['work_mode'] ?? 'Office', $data['check_in_at'], 'HR Manual', $actorUserId);
            }
            return $this->checkOut($tenantId, $employeeId, $data['check_out_at'], 'HR Manual', $actorUserId);
        }

        $row = [
            'tenant_id'        => $tenantId,
            'employee_id'      => $employeeId,
            'attendance_date'  => $date,
            'status_code'      => $data['status_code'] ?? 'P',
            'source'           => 'HR Manual',
            'work_mode'        => $data['work_mode'] ?? 'Office',
            'overtime_minutes' => (int) ($data['overtime_minutes'] ?? 0),
            'notes'            => $data['notes'] ?? null,
            'updated_by'       => $actorUserId,
        ];
        if ($existing) {
            $this->attendance->update((int) $existing['id'], $row);
            $id = (int) $existing['id'];
        } else {
            $row['created_by'] = $actorUserId;
            $this->attendance->insert($row);
            $id = (int) $this->attendance->getInsertID();
        }
        return ['ok' => true, 'attendance' => $this->attendance->find($id)];
    }

    public function getDailyList(int $tenantId, string $date, ?int $departmentId = null): array
    {
        $db = Database::connect();
        $b = $db->table('hr_employees e')
            ->select('e.id as employee_id, e.employee_code, e.full_name, d.name as department_name, sh.name as shift_name, a.id as att_id, a.check_in_at, a.check_out_at, a.break_minutes, a.net_minutes, a.late_minutes, a.early_exit_mins, a.overtime_minutes, a.status_code, a.source, a.work_mode')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->join('hr_shifts sh', 'sh.id = e.shift_id', 'left')
            ->join('hr_attendance a', "a.employee_id = e.id AND a.attendance_date = '{$date}'", 'left')
            ->where('e.tenant_id', $tenantId)
            ->where('e.deleted_at', null)
            ->whereIn('e.status', ['Active', 'Probation', 'Onboarding']);

        if ($departmentId !== null && $departmentId > 0) {
            $b->where('e.department_id', $departmentId);
        }

        return $b->orderBy('e.full_name', 'ASC')->get()->getResultArray();
    }

    public function getMonthlyMatrix(int $tenantId, int $month, int $year, ?int $departmentId = null, ?int $employeeId = null): array
    {
        $db = Database::connect();
        $daysInMonth = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate   = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);
        $today     = date('Y-m-d');

        $holidaySvc = new HolidayService();
        $holidayMap = $holidaySvc->getHolidayDatesMap($tenantId, $startDate, $endDate);
        $defaultWo  = $holidaySvc->getWeeklyOffDays($tenantId);

        $empQ = $db->table('hr_employees e')
            ->select('e.*, d.name as department_name')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->where('e.tenant_id', $tenantId)
            ->where('e.deleted_at', null);

        if ($departmentId !== null && $departmentId > 0) {
            $empQ->where('e.department_id', $departmentId);
        }
        if ($employeeId !== null && $employeeId > 0) {
            $empQ->where('e.id', $employeeId);
        }
        $employees = $empQ->orderBy('e.full_name', 'ASC')->get()->getResultArray();

        $attRows = $db->table('hr_attendance')
            ->where('tenant_id', $tenantId)
            ->where('attendance_date >=', $startDate)
            ->where('attendance_date <=', $endDate)
            ->get()
            ->getResultArray();

        $attMap = [];
        foreach ($attRows as $r) {
            $attMap[(int) $r['employee_id']][$r['attendance_date']] = $r;
        }

        $approvedLeaves = $db->table('hr_leave_requests lr')
            ->select('lr.employee_id, lr.start_date, lr.end_date, lr.day_portion, lt.is_paid')
            ->join('hr_leave_types lt', 'lt.id = lr.leave_type_id', 'inner')
            ->where('lr.tenant_id', $tenantId)
            ->where('lr.status', 'Approved')
            ->where('lr.start_date <=', $endDate)
            ->where('lr.end_date >=', $startDate)
            ->get()
            ->getResultArray();

        $matrix = [];
        foreach ($employees as $emp) {
            $eid = (int) $emp['id'];
            $woDays = ! empty($emp['weekly_off_policy_id']) ? $holidaySvc->getWeeklyOffDays($tenantId, (int) $emp['weekly_off_policy_id']) : $defaultWo;
            $cells = [];
            $summary = [
                'working_days' => 0, 'present' => 0.0, 'absent' => 0.0, 'paid_leave' => 0.0,
                'unpaid_leave' => 0.0, 'holidays' => 0, 'weekly_offs' => 0, 'ot_hours' => 0.0,
                'payable_days' => 0.0, 'lop_days' => 0.0,
            ];

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $d = sprintf('%04d-%02d-%02d', $year, $month, $day);
                $beforeJoining = ! empty($emp['date_of_joining']) && $d < $emp['date_of_joining'];
                $afterExit     = ! empty($emp['last_working_date']) && $d > $emp['last_working_date'];

                if ($beforeJoining || $afterExit) {
                    $cells[$day] = '-';
                    continue;
                }

                $rec = $attMap[$eid][$d] ?? null;
                $isHol = isset($holidayMap[$d]);
                $isWo  = in_array((int) date('w', strtotime($d)), $woDays, true);

                // Check leave
                $leaveInfo = null;
                foreach ($approvedLeaves as $lv) {
                    if ((int) $lv['employee_id'] === $eid && $d >= $lv['start_date'] && $d <= $lv['end_date']) {
                        $leaveInfo = $lv;
                        break;
                    }
                }

                $code = '';
                if ($rec) {
                    $code = $rec['status_code'];
                    $summary['ot_hours'] += round(((int) $rec['overtime_minutes']) / 60, 2);
                } elseif ($leaveInfo) {
                    $code = 'L';
                } elseif ($isHol) {
                    $code = 'H';
                } elseif ($isWo) {
                    $code = 'WO';
                } elseif ($d <= $today) {
                    $code = 'A';
                }

                $cells[$day] = $code;

                if (! $isHol && ! $isWo) {
                    $summary['working_days']++;
                }
                if ($code === 'H') {
                    $summary['holidays']++;
                    $summary['payable_days'] += 1;
                } elseif ($code === 'WO') {
                    $summary['weekly_offs']++;
                    $summary['payable_days'] += 1;
                } elseif (in_array($code, ['P', 'WFH', 'OD'], true)) {
                    $summary['present'] += 1;
                    $summary['payable_days'] += 1;
                } elseif ($code === 'HD') {
                    $summary['present'] += 0.5;
                    $summary['absent'] += 0.5;
                    $summary['payable_days'] += 0.5;
                    $summary['lop_days'] += 0.5;
                } elseif ($code === 'L') {
                    $amt = ($leaveInfo && $leaveInfo['day_portion'] === 'Half Day') ? 0.5 : 1.0;
                    if ($leaveInfo && (int) $leaveInfo['is_paid'] === 1) {
                        $summary['paid_leave'] += $amt;
                        $summary['payable_days'] += $amt;
                    } else {
                        $summary['unpaid_leave'] += $amt;
                        $summary['lop_days'] += $amt;
                    }
                } elseif (in_array($code, ['A', 'MP'], true)) {
                    $summary['absent'] += 1;
                    $summary['lop_days'] += 1;
                }
            }

            $matrix[] = [
                'employee' => $emp,
                'cells'    => $cells,
                'summary'  => $summary,
            ];
        }

        return ['days_in_month' => $daysInMonth, 'rows' => $matrix];
    }

    public function requestRegularization(int $tenantId, int $employeeId, array $data): array
    {
        $date = $data['attendance_date'] ?? '';
        $reason = trim((string) ($data['reason'] ?? ''));
        if ($date === '' || $reason === '') {
            return ['ok' => false, 'message' => 'Date and correction reason are required.'];
        }
        $existing = $this->attendance->where('employee_id', $employeeId)->where('attendance_date', $date)->first();

        $db = Database::connect();
        $now = date('Y-m-d H:i:s');
        $db->table('hr_attendance_requests')->insert([
            'tenant_id'              => $tenantId,
            'employee_id'            => $employeeId,
            'attendance_date'        => $date,
            'request_type'           => $data['request_type'] ?? 'Missing Check-Out',
            'requested_check_in'     => ! empty($data['requested_check_in']) ? $data['requested_check_in'] : null,
            'requested_check_out'    => ! empty($data['requested_check_out']) ? $data['requested_check_out'] : null,
            'requested_shift_id'     => ! empty($data['requested_shift_id']) ? (int) $data['requested_shift_id'] : null,
            'original_snapshot_json' => json_encode($existing ?: ['status' => 'No record']),
            'reason'                 => $reason,
            'status'                 => 'Pending',
            'created_at'             => $now,
            'updated_at'             => $now,
        ]);

        return ['ok' => true, 'id' => (int) $db->insertID()];
    }

    public function decideRegularization(int $tenantId, int $reqId, int $reviewerUserId, string $decision, ?string $notes = null): array
    {
        $db = Database::connect();
        $req = $db->table('hr_attendance_requests')->where('id', $reqId)->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $req) {
            return ['ok' => false, 'message' => 'Regularization request not found.'];
        }

        $status = $decision === 'approve' ? 'Approved' : 'Rejected';
        $now = date('Y-m-d H:i:s');

        $db->table('hr_attendance_requests')->where('id', $reqId)->update([
            'status'       => $status,
            'reviewed_by'  => $reviewerUserId,
            'review_notes' => $notes,
            'reviewed_at'  => $now,
            'updated_at'   => $now,
        ]);

        if ($req['request_type'] === 'Early Checkout Permission') {
            $existingAtt = $this->attendance->where('employee_id', (int) $req['employee_id'])->where('attendance_date', $req['attendance_date'])->first();
            if ($existingAtt) {
                $upd = [
                    'notes'      => ($status === 'Approved' ? 'Early check-out permission approved: ' : 'Early check-out permission rejected: ') . ($notes ?: $req['reason']),
                    'updated_by' => $reviewerUserId,
                ];
                if ($status === 'Approved' && ! empty($existingAtt['check_out_at']) && in_array($existingAtt['status_code'], ['HD', 'A', 'MP'], true)) {
                    $upd['status_code'] = ($existingAtt['work_mode'] ?? 'Office') === 'Remote' ? 'WFH' : 'P';
                }
                $this->attendance->update((int) $existingAtt['id'], $upd);
                $this->audit->log($tenantId, 'attendance_regularization', $reqId, $reviewerUserId, strtolower($status), "{$status} early check-out permission for {$req['attendance_date']}", json_decode((string) $req['original_snapshot_json'], true) ?: []);
            }
        } elseif ($status === 'Approved') {
            $payload = [
                'status_code' => $req['request_type'] === 'On Duty' ? 'OD' : 'P',
                'notes'       => 'Regularized: ' . $req['reason'],
            ];
            if (! empty($req['requested_check_in'])) {
                $payload['check_in_at'] = $req['requested_check_in'];
            }
            if (! empty($req['requested_check_out'])) {
                $payload['check_out_at'] = $req['requested_check_out'];
            }
            $this->upsertManualAttendance($tenantId, (int) $req['employee_id'], $req['attendance_date'], $payload, $reviewerUserId);
            $this->audit->log($tenantId, 'attendance_regularization', $reqId, $reviewerUserId, 'approved', "Approved attendance correction for {$req['attendance_date']}", json_decode((string) $req['original_snapshot_json'], true) ?: []);
        }

        $this->notifications->notifyEmployee((int) $req['employee_id'], "Attendance Regularization {$status}", "Request for {$req['attendance_date']} has been {$status}.");
        return ['ok' => true, 'status' => $status];
    }
}
