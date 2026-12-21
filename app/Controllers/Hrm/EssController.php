<?php

declare(strict_types=1);

namespace App\Controllers\Hrm;

use App\Services\Hrm\AttendanceService;
use App\Services\Hrm\EmployeeService;
use App\Services\Hrm\HolidayService;
use App\Services\Hrm\LeaveService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class EssController extends BaseHrController
{
    public function index(): string
    {
        $tid  = $this->tenantId();
        $emp  = $this->currentEmployee();
        $db   = Database::connect();
        $today = date('Y-m-d');

        $detail = $emp ? (new EmployeeService())->getEmployeeDetail($tid, (int) $emp['id'], true, true) : null;
        $selfPunchState = (new AttendanceService())->getSelfPunchState($tid, $emp ? (int) $emp['id'] : null);
        $todayAtt = $selfPunchState['attendance'] ?? null;
        $holidays = (new HolidayService())->listHolidays($tid, (int) date('Y'));
        $announcements = $db->table('hr_announcements')->where('tenant_id', $tid)->orderBy('id', 'DESC')->limit(5)->get()->getResultArray();
        $essReqs = $emp ? $db->table('hr_ess_change_requests')->where('employee_id', (int) $emp['id'])->orderBy('id', 'DESC')->get()->getResultArray() : [];
        $obTasks = $emp ? $db->table('hr_onboarding_tasks')->where('employee_id', (int) $emp['id'])->get()->getResultArray() : [];

        return view('hrm/ess/index', array_merge($this->sharedLookups(), [
            'title'          => 'Employee Self-Service Portal',
            'breadcrumbs'    => [['label' => 'HR Management'], ['label' => 'Self-Service']],
            'emp'            => $emp,
            'detail'         => $detail,
            'todayAtt'       => $todayAtt,
            'selfPunchState' => $selfPunchState,
            'holidays'       => $holidays,
            'announcements'  => $announcements,
            'essReqs'        => $essReqs,
            'obTasks'        => $obTasks,
        ]));
    }

    public function requestProfileCorrection(): ResponseInterface
    {
        $emp = $this->currentEmployee();
        if (! $emp) return crm_json_error('No linked employee record.', [], 404);
        $payload = $this->getPayload();
        $reason  = trim((string) ($payload['reason'] ?? ''));
        if ($reason === '') return crm_json_error('Correction reason is required.', [], 422);

        $db = Database::connect();
        $db->table('hr_ess_change_requests')->insert([
            'tenant_id'    => $this->tenantId(),
            'employee_id'  => (int) $emp['id'],
            'field_group'  => $payload['field_group'] ?? 'Contact Information',
            'payload_json' => json_encode(['new_value' => $payload['new_value'] ?? '']),
            'reason'       => $reason,
            'status'       => 'Pending',
            'created_at'   => date('Y-m-d H:i:s'),
            'updated_at'   => date('Y-m-d H:i:s'),
        ]);
        return crm_json_success('Profile correction request submitted for HR review.', [], 201);
    }
}
