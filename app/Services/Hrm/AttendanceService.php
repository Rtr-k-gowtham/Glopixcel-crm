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
            return ['ok' => false, 'message' => 'Check-in already recorded for ' . $date];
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

    public function checkOut(int $tenantId, int $employeeId, ?string $timestamp = null, string $source = 'Web', ?int $actorUserId = null): array
    {
        $now = $timestamp ?: date('Y-m-d H:i:s');
        $date = substr($now, 0, 10);

        // Support overnight shift checkouts where check-in occurred yesterday and today hasn't been checked in
        $rec = $this->attendance->where('employee_id', $employeeId)->where('attendance_date', $date)->first();
        if (! $rec || empty($rec['check_in_at'])) {
            $yesterday = date('Y-m-d', strtotime($date . ' -1 day'));
            $yRec = $this->attendance->where('employee_id', $employeeId)->where('attendance_date', $yesterday)->first();
            if ($yRec && ! empty($yRec['check_in_at']) && empty($yRec['check_out_at'])) {
                $rec = $yRec;
                $date = $yesterday;
            }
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

        $this->attendance->update((int) $rec['id'], [
            'check_out_at'     => $now,
            'break_minutes'    => $breakMins,
            'gross_minutes'    => $grossMins,
            'net_minutes'      => $netMins,
            'early_exit_mins'  => $earlyMins,
            'overtime_minutes' => $overtimeMins,
            'status_code'      => $statusCode,
            'updated_by'       => $actorUserId,
        ]);

        Database::connect()->table('hr_attendance_logs')->insert([
            'tenant_id'     => $tenantId,
            'attendance_id' => (int) $rec['id'],
            'employee_id'   => $employeeId,
            'punch_type'    => 'OUT',
            'punch_at'      => $now,
            'source'        => $source,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return ['ok' => true, 'attendance' => $this->attendance->find((int) $rec['id'])];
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

        if ($status === 'Approved') {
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
