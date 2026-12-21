<?php

declare(strict_types=1);

namespace App\Controllers\Hrm;

use App\Models\Hrm\ShiftModel;
use App\Services\Hrm\AttendanceService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class AttendanceController extends BaseHrController
{
    public function __construct(
        private readonly AttendanceService $attendance = new AttendanceService()
    ) {
    }

    public function daily(): string|ResponseInterface
    {
        $date   = (string) ($this->request->getGet('date') ?: date('Y-m-d'));
        $deptId = $this->request->getGet('department_id') ? (int) $this->request->getGet('department_id') : null;
        $rows   = $this->attendance->getDailyList($this->tenantId(), $date, $deptId);

        if ($this->wantsJson()) {
            return crm_json_success('Daily attendance loaded', ['date' => $date, 'rows' => $rows]);
        }

        $currentEmp = $this->currentEmployee();
        $selfPunchState = $this->attendance->getSelfPunchState($this->tenantId(), $currentEmp ? (int) $currentEmp['id'] : null);

        return view('hrm/attendance/daily', array_merge($this->sharedLookups(), [
            'title'          => 'Daily Attendance',
            'breadcrumbs'    => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Daily Attendance']],
            'date'           => $date,
            'deptId'         => $deptId,
            'rows'           => $rows,
            'currentEmp'     => $currentEmp,
            'selfPunchState' => $selfPunchState,
        ]));
    }

    public function monthly(): string|ResponseInterface
    {
        $month  = (int) ($this->request->getGet('month') ?: date('n'));
        $year   = (int) ($this->request->getGet('year') ?: date('Y'));
        $deptId = $this->request->getGet('department_id') ? (int) $this->request->getGet('department_id') : null;
        $matrix = $this->attendance->getMonthlyMatrix($this->tenantId(), $month, $year, $deptId);

        if ($this->wantsJson()) {
            return crm_json_success('Monthly attendance loaded', $matrix);
        }

        return view('hrm/attendance/monthly', array_merge($this->sharedLookups(), [
            'title'       => 'Monthly Attendance Register',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Monthly Attendance']],
            'month'       => $month,
            'year'        => $year,
            'deptId'      => $deptId,
            'matrix'      => $matrix,
        ]));
    }

    public function checkIn(): ResponseInterface
    {
        $payload = $this->getPayload();
        $emp = ! empty($payload['employee_id']) && $this->canViewAll()
            ? Database::connect()->table('hr_employees')->where('id', (int) $payload['employee_id'])->where('tenant_id', $this->tenantId())->get()->getRowArray()
            : $this->currentEmployee();

        if (! $emp) {
            return crm_json_error('No linked employee record found for your user.', [], 404);
        }
        $res = $this->attendance->checkIn($this->tenantId(), (int) $emp['id'], $payload['work_mode'] ?? 'Office', $payload['timestamp'] ?? null, 'Web', $this->userId());
        if ($res['ok']) {
            return crm_json_success('Checked in.', [
                'attendance'  => $res['attendance'],
                'punch_state' => $this->attendance->getSelfPunchState($this->tenantId(), (int) $emp['id']),
            ], 201);
        }
        return crm_json_error($res['message'], [
            'already_checked_in' => ! empty($res['already_checked_in']),
            'punch_state'        => $this->attendance->getSelfPunchState($this->tenantId(), (int) $emp['id']),
        ], 422);
    }

    public function checkOut(): ResponseInterface
    {
        $payload = $this->getPayload();
        $emp = ! empty($payload['employee_id']) && $this->canViewAll()
            ? Database::connect()->table('hr_employees')->where('id', (int) $payload['employee_id'])->where('tenant_id', $this->tenantId())->get()->getRowArray()
            : $this->currentEmployee();

        if (! $emp) {
            return crm_json_error('No linked employee record found for your user.', [], 404);
        }
        $res = $this->attendance->checkOut(
            $this->tenantId(),
            (int) $emp['id'],
            $payload['timestamp'] ?? null,
            'Web',
            $this->userId(),
            [
                'require_early_permission' => true,
                'permission_reason'        => $payload['permission_reason'] ?? '',
            ]
        );
        if ($res['ok']) {
            $msg = ! empty($res['permission_request_id'])
                ? 'Checked out. Early check-out permission request submitted for Manager/HR approval.'
                : 'Checked out.';
            return crm_json_success($msg, [
                'attendance'        => $res['attendance'],
                'permission_status' => $res['permission_status'] ?? null,
                'punch_state'       => $this->attendance->getSelfPunchState($this->tenantId(), (int) $emp['id']),
            ]);
        }

        if (! empty($res['requires_permission'])) {
            return crm_json_error($res['message'], [
                'early_permission_required' => true,
                'working_hours'             => $res['working_hours'] ?? [],
            ], 422);
        }

        return crm_json_error($res['message'], [], 422);
    }

    public function manualSave(): ResponseInterface
    {
        $payload = $this->getPayload();
        $eid  = (int) ($payload['employee_id'] ?? 0);
        $date = trim((string) ($payload['attendance_date'] ?? ''));
        if ($eid <= 0 || $date === '') {
            return crm_json_error('Employee and attendance date required.', [], 422);
        }
        $res = $this->attendance->upsertManualAttendance($this->tenantId(), $eid, $date, $payload, $this->userId());
        return $res['ok'] ? crm_json_success('Attendance saved.', $res['attendance']) : crm_json_error($res['message'], [], 422);
    }

    public function regularization(): string
    {
        $db = Database::connect();
        $reqs = $db->table('hr_attendance_requests r')
            ->select('r.*, e.employee_code, e.full_name')
            ->join('hr_employees e', 'e.id = r.employee_id', 'inner')
            ->where('r.tenant_id', $this->tenantId())
            ->orderBy('r.id', 'DESC')
            ->get()
            ->getResultArray();

        return view('hrm/attendance/regularization', array_merge($this->sharedLookups(), [
            'title'       => 'Attendance Regularization',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Regularization']],
            'requests'    => $reqs,
        ]));
    }

    public function submitRegularization(): ResponseInterface
    {
        $payload = $this->getPayload();
        $emp = ! empty($payload['employee_id']) && $this->canViewAll()
            ? ['id' => (int) $payload['employee_id']]
            : $this->currentEmployee();

        if (! $emp) return crm_json_error('Linked employee required.', [], 404);
        $res = $this->attendance->requestRegularization($this->tenantId(), (int) $emp['id'], $payload);
        return $res['ok'] ? crm_json_success('Regularization request submitted.', $res, 201) : crm_json_error($res['message'], [], 422);
    }

    public function decideRegularization(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->attendance->decideRegularization($this->tenantId(), $id, $this->userId(), (string) ($payload['decision'] ?? 'approve'), $payload['notes'] ?? null);
        return $res['ok'] ? crm_json_success('Request updated.', $res) : crm_json_error($res['message'], [], 404);
    }

    public function shifts(): string
    {
        $db = Database::connect();
        $assigns = $db->table('hr_shift_assignments sa')
            ->select('sa.*, e.employee_code, e.full_name, s.name as shift_name')
            ->join('hr_employees e', 'e.id = sa.employee_id', 'left')
            ->join('hr_shifts s', 's.id = sa.shift_id', 'inner')
            ->where('sa.tenant_id', $this->tenantId())
            ->orderBy('sa.effective_from', 'DESC')
            ->get()
            ->getResultArray();

        return view('hrm/attendance/shifts', array_merge($this->sharedLookups(), [
            'title'       => 'Shift Management & Allocation',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Shifts']],
            'assignments' => $assigns,
        ]));
    }

    public function saveShift(): ResponseInterface
    {
        $payload = $this->getPayload();
        (new ShiftModel())->insert([
            'tenant_id'          => $this->tenantId(),
            'code'               => strtoupper(trim((string) ($payload['code'] ?? 'SHF-' . random_int(10, 99)))),
            'name'               => trim((string) $payload['name']),
            'shift_type'         => $payload['shift_type'] ?? 'Custom',
            'start_time'         => $payload['start_time'] ?? '09:30',
            'end_time'           => $payload['end_time'] ?? '18:30',
            'break_minutes'      => (int) ($payload['break_minutes'] ?? 60),
            'min_full_day_hours' => (float) ($payload['min_full_day_hours'] ?? 8.0),
            'min_half_day_hours' => (float) ($payload['min_half_day_hours'] ?? 4.0),
            'grace_minutes'      => (int) ($payload['grace_minutes'] ?? 15),
            'is_overnight'       => ! empty($payload['is_overnight']) ? 1 : 0,
            'is_flexible'        => ! empty($payload['is_flexible']) ? 1 : 0,
            'status'             => 'Active',
        ]);
        return crm_json_success('Shift created.', [], 201);
    }

    public function assignShift(): ResponseInterface
    {
        $payload = $this->getPayload();
        $eid = (int) ($payload['employee_id'] ?? 0);
        $sid = (int) ($payload['shift_id'] ?? 0);
        if ($eid <= 0 || $sid <= 0) return crm_json_error('Select employee and shift.', [], 422);

        $db = Database::connect();
        $db->table('hr_shift_assignments')->insert([
            'tenant_id'      => $this->tenantId(),
            'employee_id'    => $eid,
            'shift_id'       => $sid,
            'effective_from' => $payload['effective_from'] ?? date('Y-m-d'),
            'effective_to'   => ! empty($payload['effective_to']) ? $payload['effective_to'] : null,
            'created_by'     => $this->userId(),
            'created_at'     => date('Y-m-d H:i:s'),
        ]);
        $db->table('hr_employees')->where('id', $eid)->update(['shift_id' => $sid]);
        return crm_json_success('Shift assigned.', [], 201);
    }
}
