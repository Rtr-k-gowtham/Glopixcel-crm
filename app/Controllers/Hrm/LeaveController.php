<?php

declare(strict_types=1);

namespace App\Controllers\Hrm;

use App\Models\Hrm\LeaveTypeModel;
use App\Services\Hrm\HolidayService;
use App\Services\Hrm\LeaveService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class LeaveController extends BaseHrController
{
    public function __construct(
        private readonly LeaveService $leaves = new LeaveService(),
        private readonly HolidayService $holidays = new HolidayService()
    ) {
    }

    public function index(): string
    {
        $db = Database::connect();
        $tid = $this->tenantId();
        $requests = $db->table('hr_leave_requests lr')
            ->select('lr.*, e.employee_code, e.full_name, lt.code as leave_code, lt.name as leave_name')
            ->join('hr_employees e', 'e.id = lr.employee_id', 'inner')
            ->join('hr_leave_types lt', 'lt.id = lr.leave_type_id', 'inner')
            ->where('lr.tenant_id', $tid)
            ->orderBy('lr.id', 'DESC')
            ->get()
            ->getResultArray();

        $emp = $this->currentEmployee();
        $myBalances = $emp ? $this->leaves->getBalances($tid, (int) $emp['id']) : [];

        return view('hrm/leave/index', array_merge($this->sharedLookups(), [
            'title'       => 'Leave Management',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Leave Management']],
            'requests'    => $requests,
            'myBalances'  => $myBalances,
            'currentEmp'  => $emp,
        ]));
    }

    public function apply(): ResponseInterface
    {
        $payload = $this->getPayload();
        $empId = ! empty($payload['employee_id']) && $this->canViewAll()
            ? (int) $payload['employee_id']
            : (int) (($this->currentEmployee()['id'] ?? 0));

        if ($empId <= 0) return crm_json_error('No linked employee profile found.', [], 422);
        $res = $this->leaves->applyLeave($this->tenantId(), $empId, $payload, $this->userId());
        return $res['ok'] ? crm_json_success('Leave request submitted.', $res['request'], 201) : crm_json_error($res['message'], [], 422);
    }

    public function decide(int $id): ResponseInterface
    {
        $payload = $this->getPayload();
        $res = $this->leaves->decideLeave($this->tenantId(), $id, $this->userId(), (string) ($payload['decision'] ?? 'approve'), $payload['notes'] ?? null);
        return $res['ok'] ? crm_json_success('Leave request updated.', $res['request'] ?? []) : crm_json_error($res['message'], [], 422);
    }

    public function balances(): string
    {
        $year = (int) ($this->request->getGet('year') ?: date('Y'));
        $rows = Database::connect()->table('hr_leave_balances lb')
            ->select('lb.*, e.employee_code, e.full_name, lt.code, lt.name as leave_name')
            ->join('hr_employees e', 'e.id = lb.employee_id', 'inner')
            ->join('hr_leave_types lt', 'lt.id = lb.leave_type_id', 'inner')
            ->where('lb.tenant_id', $this->tenantId())
            ->where('lb.leave_year', $year)
            ->orderBy('e.full_name', 'ASC')
            ->get()
            ->getResultArray();

        return view('hrm/leave/balances', array_merge($this->sharedLookups(), [
            'title'       => 'Leave Balances & Types',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Leave Balances']],
            'balances'    => $rows,
            'year'        => $year,
        ]));
    }

    public function saveLeaveType(): ResponseInterface
    {
        $payload = $this->getPayload();
        (new LeaveTypeModel())->insert([
            'tenant_id'          => $this->tenantId(),
            'code'               => strtoupper(trim((string) $payload['code'])),
            'name'               => trim((string) $payload['name']),
            'is_paid'            => isset($payload['is_paid']) ? (int) $payload['is_paid'] : 1,
            'annual_allocation'  => (float) ($payload['annual_allocation'] ?? 12),
            'monthly_accrual'    => (float) ($payload['monthly_accrual'] ?? 1),
            'probation_eligible' => ! empty($payload['probation_eligible']) ? 1 : 0,
            'status'             => 'Active',
        ]);
        return crm_json_success('Leave type created.', [], 201);
    }

    public function calendar(): string
    {
        $events = $this->leaves->getTeamCalendar($this->tenantId(), $this->canViewAll());
        $compOffs = Database::connect()->table('hr_comp_off_requests c')
            ->select('c.*, e.employee_code, e.full_name')
            ->join('hr_employees e', 'e.id = c.employee_id', 'inner')
            ->where('c.tenant_id', $this->tenantId())
            ->orderBy('c.id', 'DESC')
            ->get()
            ->getResultArray();

        return view('hrm/leave/calendar', array_merge($this->sharedLookups(), [
            'title'       => 'Leave Calendar & Comp-Off',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Leave Calendar']],
            'events'      => $events,
            'compOffs'    => $compOffs,
        ]));
    }

    public function requestCompOff(): ResponseInterface
    {
        $payload = $this->getPayload();
        $empId = ! empty($payload['employee_id']) && $this->canViewAll()
            ? (int) $payload['employee_id']
            : (int) (($this->currentEmployee()['id'] ?? 0));

        if ($empId <= 0 || empty($payload['worked_date'])) {
            return crm_json_error('Employee and worked date required.', [], 422);
        }
        $db = Database::connect();
        $db->table('hr_comp_off_requests')->insert([
            'tenant_id'   => $this->tenantId(),
            'employee_id' => $empId,
            'worked_date' => $payload['worked_date'],
            'days_earned' => (float) ($payload['days_earned'] ?? 1.0),
            'reason'      => trim((string) ($payload['reason'] ?? 'Worked on holiday/weekend')),
            'status'      => 'Pending',
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
        return crm_json_success('Comp-off requested.', [], 201);
    }

    public function holidays(): string
    {
        $year = (int) ($this->request->getGet('year') ?: date('Y'));
        $list = $this->holidays->listHolidays($this->tenantId(), $year);
        return view('hrm/holidays/index', array_merge($this->sharedLookups(), [
            'title'       => 'Holiday Management',
            'breadcrumbs' => [['label' => 'HR Management', 'url' => '/hr/dashboard'], ['label' => 'Holidays']],
            'holidays'    => $list,
            'year'        => $year,
        ]));
    }

    public function createHoliday(): ResponseInterface
    {
        $res = $this->holidays->createHoliday($this->tenantId(), $this->getPayload(), $this->userId());
        return $res['ok'] ? crm_json_success('Holiday added.', $res, 201) : crm_json_error($res['message'], [], 422);
    }

    public function copyHolidays(): ResponseInterface
    {
        $payload = $this->getPayload();
        $copied = $this->holidays->copyYearHolidays($this->tenantId(), (int) ($payload['from_year'] ?? date('Y')), (int) ($payload['to_year'] ?? ((int) date('Y') + 1)), $this->userId());
        return crm_json_success("Copied {$copied} holiday(s).");
    }
}
