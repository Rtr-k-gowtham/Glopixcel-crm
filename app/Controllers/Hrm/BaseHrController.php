<?php

declare(strict_types=1);

namespace App\Controllers\Hrm;

use App\Controllers\BaseController;
use App\Services\Hrm\EmployeeService;
use Config\Database;

abstract class BaseHrController extends BaseController
{
    protected function tenantId(): int
    {
        return crm_current_tenant_id();
    }

    protected function userId(): int
    {
        return (int) (auth()->id() ?? 0);
    }

    protected function currentEmployee(): ?array
    {
        return (new EmployeeService())->findByUserId($this->tenantId(), $this->userId());
    }

    protected function canViewAll(): bool
    {
        $u = crm_current_user();
        return $u !== null && ($u->can('hr.view_all') || $u->inGroup('superadmin') || $u->inGroup('admin') || $u->inGroup('hr_admin'));
    }

    protected function canSalaryView(): bool
    {
        $u = crm_current_user();
        return $u !== null && ($u->can('hr.salary_view') || $u->inGroup('superadmin') || $u->inGroup('admin') || $u->inGroup('hr_admin') || $u->inGroup('finance_manager'));
    }

    protected function canConfidentialDocs(): bool
    {
        $u = crm_current_user();
        return $u !== null && ($u->can('hr.documents_confidential') || $u->inGroup('superadmin') || $u->inGroup('admin') || $u->inGroup('hr_admin') || $u->inGroup('hr_executive'));
    }

    protected function wantsJson(): bool
    {
        $accept = strtolower($this->request->getHeaderLine('Accept'));
        return $this->request->isAJAX() || str_contains($accept, 'application/json') || $this->request->getGet('format') === 'json';
    }

    protected function getPayload(): array
    {
        if (str_contains(strtolower($this->request->getHeaderLine('Content-Type')), 'application/json')) {
            try {
                $json = $this->request->getJSON(true);
                if (is_array($json)) {
                    return $json;
                }
            } catch (\Throwable) {
            }
        }
        $post = $this->request->getPost();
        if (is_array($post) && $post !== []) {
            return $post;
        }
        $raw = $this->request->getRawInput();
        return is_array($raw) ? $raw : [];
    }

    protected function sharedLookups(): array
    {
        $db = Database::connect();
        $tid = $this->tenantId();
        return [
            'companies'        => $db->table('tm_companies')->where('tenant_id', $tid)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray(),
            'branches'         => $db->table('tm_branches')->where('tenant_id', $tid)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray(),
            'departments'      => $db->table('tm_departments')->where('tenant_id', $tid)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray(),
            'designations'     => $db->table('hr_designations')->where('tenant_id', $tid)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray(),
            'employmentTypes'  => $db->table('hr_employment_types')->where('tenant_id', $tid)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray(),
            'shifts'           => $db->table('hr_shifts')->where('tenant_id', $tid)->where('status', 'Active')->orderBy('name', 'ASC')->get()->getResultArray(),
            'weeklyOffs'       => $db->table('hr_weekly_off_policies')->where('tenant_id', $tid)->where('status', 'Active')->get()->getResultArray(),
            'attendancePolicies'=> $db->table('hr_attendance_policies')->where('tenant_id', $tid)->where('status', 'Active')->get()->getResultArray(),
            'holidayGroups'    => $db->table('hr_holiday_groups')->where('tenant_id', $tid)->where('status', 'Active')->get()->getResultArray(),
            'leaveTypes'       => $db->table('hr_leave_types')->where('tenant_id', $tid)->where('status', 'Active')->get()->getResultArray(),
            'leavePolicies'    => $db->table('hr_leave_policies')->where('tenant_id', $tid)->where('status', 'Active')->get()->getResultArray(),
            'salaryTemplates'  => $db->table('hr_salary_templates')->where('tenant_id', $tid)->where('status', 'Active')->get()->getResultArray(),
            'onboardingTemplates'=> $db->table('hr_onboarding_templates')->where('tenant_id', $tid)->where('status', 'Active')->get()->getResultArray(),
            'employees'        => $db->table('hr_employees')->select('id, employee_code, full_name, department_id, reporting_manager_id, user_id, status')->where('tenant_id', $tid)->where('deleted_at', null)->orderBy('full_name', 'ASC')->get()->getResultArray(),
            'crmUsers'         => $db->table('users')->select('id, username, full_name')->where('tenant_id', $tid)->where('active', 1)->orderBy('full_name', 'ASC')->get()->getResultArray(),
        ];
    }
}
