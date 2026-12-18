<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use App\Entities\User;
use App\Models\Hrm\EmployeeModel;
use App\Models\UserModel;
use App\Services\TaskManagement\SequenceService;
use Config\Database;

class EmployeeService
{
    public function __construct(
        private readonly EmployeeModel $employees = new EmployeeModel(),
        private readonly SequenceService $sequences = new SequenceService(),
        private readonly AuditService $audit = new AuditService(),
        private readonly NotificationService $notifications = new NotificationService()
    ) {
    }

    public function listEmployees(int $tenantId, array $filters = [], ?int $viewerUserId = null, bool $canViewAll = true, int $limit = 50, int $offset = 0): array
    {
        $db = Database::connect();
        $builder = $db->table('hr_employees e')
            ->select('e.*, d.name as department_name, g.name as designation_name, et.name as employment_type_name, b.name as branch_name, m.full_name as manager_name, sh.name as shift_name')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->join('hr_designations g', 'g.id = e.designation_id', 'left')
            ->join('hr_employment_types et', 'et.id = e.employment_type_id', 'left')
            ->join('tm_branches b', 'b.id = e.branch_id', 'left')
            ->join('hr_employees m', 'm.id = e.reporting_manager_id', 'left')
            ->join('hr_shifts sh', 'sh.id = e.shift_id', 'left')
            ->where('e.tenant_id', $tenantId)
            ->where('e.deleted_at', null);

        if (! $canViewAll && $viewerUserId !== null) {
            $viewerEmp = $this->findByUserId($tenantId, $viewerUserId);
            $viewerEmpId = $viewerEmp ? (int) $viewerEmp['id'] : 0;
            $builder->groupStart()
                ->where('e.user_id', $viewerUserId)
                ->orWhere('e.reporting_manager_id', $viewerEmpId)
                ->groupEnd();
        }

        if (! empty($filters['department_id'])) {
            $builder->where('e.department_id', (int) $filters['department_id']);
        }
        if (! empty($filters['branch_id'])) {
            $builder->where('e.branch_id', (int) $filters['branch_id']);
        }
        if (! empty($filters['status'])) {
            $builder->where('e.status', $filters['status']);
        }
        if (! empty($filters['employment_type_id'])) {
            $builder->where('e.employment_type_id', (int) $filters['employment_type_id']);
        }
        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $builder->groupStart()
                ->like('e.employee_code', $s)
                ->orLike('e.full_name', $s)
                ->orLike('e.official_email', $s)
                ->orLike('e.phone_number', $s)
                ->groupEnd();
        }

        $total = $builder->countAllResults(false);
        $rows = $builder->orderBy('e.id', 'DESC')->limit($limit, $offset)->get()->getResultArray();

        return ['total' => $total, 'rows' => $rows];
    }

    public function findByUserId(int $tenantId, int $userId): ?array
    {
        return $this->employees
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->first() ?: null;
    }

    public function createEmployee(int $tenantId, array $data, int $actorUserId): array
    {
        $db = Database::connect();

        $firstName = trim((string) ($data['first_name'] ?? ''));
        $lastName  = trim((string) ($data['last_name'] ?? ''));
        $fullName  = trim($firstName . ' ' . $lastName);
        if ($fullName === '' && ! empty($data['full_name'])) {
            $fullName = trim((string) $data['full_name']);
            $parts = preg_split('/\s+/', $fullName, 2) ?: [$fullName, ''];
            $firstName = $parts[0];
            $lastName  = $parts[1] ?? '';
        }
        if ($firstName === '') {
            return ['ok' => false, 'message' => 'First name is required.'];
        }

        // Prevent duplicate link or duplicate official email
        $userId = ! empty($data['user_id']) ? (int) $data['user_id'] : null;
        if ($userId !== null) {
            $existingLink = $db->table('hr_employees')->where('user_id', $userId)->where('deleted_at', null)->get()->getRowArray();
            if ($existingLink) {
                return ['ok' => false, 'message' => 'Selected CRM user is already linked to employee ' . $existingLink['employee_code']];
            }
        }

        $officialEmail = trim((string) ($data['official_email'] ?? ''));
        if ($officialEmail !== '') {
            $dupEmail = $db->table('hr_employees')->where('tenant_id', $tenantId)->where('official_email', $officialEmail)->where('deleted_at', null)->get()->getRowArray();
            if ($dupEmail) {
                return ['ok' => false, 'message' => 'An employee with official email ' . $officialEmail . ' already exists.'];
            }
        }

        $db->transStart();

        // Optionally create linked CRM user if requested
        if ($userId === null && ! empty($data['create_crm_user']) && $officialEmail !== '') {
            $userModel = model(UserModel::class);
            if ($userModel->findByCredentials(['email' => $officialEmail])) {
                $db->transRollback();
                return ['ok' => false, 'message' => 'A CRM user with email ' . $officialEmail . ' already exists. Choose Link Existing User instead.'];
            }
            $username = trim((string) ($data['crm_username'] ?? preg_replace('/[^a-zA-Z0-9._-]/', '', explode('@', $officialEmail)[0])));
            if ($userModel->where('username', $username)->first()) {
                $username .= '_' . random_int(10, 99);
            }
            $tempPassword = bin2hex(random_bytes(8)) . 'A1!';
            $newUser = new User([
                'username'     => $username,
                'full_name'    => $fullName,
                'phone_number' => (string) ($data['phone_number'] ?? ''),
                'email'        => $officialEmail,
                'password'     => $tempPassword,
                'tenant_id'    => $tenantId,
            ]);
            $userModel->save($newUser);
            $userId = (int) $userModel->getInsertID();
            $db->table('users')->where('id', $userId)->update(['tenant_id' => $tenantId]);
            $savedUser = $userModel->findById($userId);
            if ($savedUser) {
                $savedUser->activate();
                $savedUser->addGroup((string) ($data['crm_role'] ?? 'employee'));
            }
        }

        $code = ! empty($data['employee_code']) ? trim((string) $data['employee_code']) : $this->sequences->nextCode('GLX-EMP', $tenantId, 4);
        while (empty($data['employee_code']) && $db->table('hr_employees')->where('employee_code', $code)->countAllResults() > 0) {
            $code = $this->sequences->nextCode('GLX-EMP', $tenantId, 4);
        }
        $doj  = ! empty($data['date_of_joining']) ? $data['date_of_joining'] : date('Y-m-d');
        $probMonths = max(0, (int) ($data['probation_months'] ?? 6));
        $probEnd = $probMonths > 0 ? date('Y-m-d', strtotime($doj . " +{$probMonths} months")) : null;

        $insert = [
            'tenant_id'               => $tenantId,
            'user_id'                 => $userId,
            'employee_code'           => $code,
            'first_name'              => $firstName,
            'last_name'               => $lastName,
            'full_name'               => $fullName,
            'dob'                     => ! empty($data['dob']) ? $data['dob'] : null,
            'gender'                  => $data['gender'] ?? null,
            'phone_number'            => trim((string) ($data['phone_number'] ?? '')),
            'personal_email'          => $data['personal_email'] ?? null,
            'official_email'          => $officialEmail ?: null,
            'address'                 => $data['address'] ?? null,
            'emergency_contact_name'  => $data['emergency_contact_name'] ?? null,
            'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
            'company_id'              => ! empty($data['company_id']) ? (int) $data['company_id'] : null,
            'branch_id'               => ! empty($data['branch_id']) ? (int) $data['branch_id'] : null,
            'department_id'           => ! empty($data['department_id']) ? (int) $data['department_id'] : null,
            'designation_id'          => ! empty($data['designation_id']) ? (int) $data['designation_id'] : null,
            'employment_type_id'      => ! empty($data['employment_type_id']) ? (int) $data['employment_type_id'] : null,
            'reporting_manager_id'    => ! empty($data['reporting_manager_id']) ? (int) $data['reporting_manager_id'] : null,
            'shift_id'                => ! empty($data['shift_id']) ? (int) $data['shift_id'] : null,
            'weekly_off_policy_id'    => ! empty($data['weekly_off_policy_id']) ? (int) $data['weekly_off_policy_id'] : null,
            'attendance_policy_id'    => ! empty($data['attendance_policy_id']) ? (int) $data['attendance_policy_id'] : null,
            'holiday_group_id'        => ! empty($data['holiday_group_id']) ? (int) $data['holiday_group_id'] : null,
            'date_of_joining'         => $doj,
            'probation_months'        => $probMonths,
            'probation_end_date'      => $probEnd,
            'work_location'           => $data['work_location'] ?? null,
            'work_mode'               => $data['work_mode'] ?? 'Office',
            'status'                  => $data['status'] ?? 'Active',
            'pan_masked'              => $this->maskIdentifier((string) ($data['pan_number'] ?? '')),
            'uan_masked'              => $this->maskIdentifier((string) ($data['uan_number'] ?? '')),
            'esi_number_masked'       => $this->maskIdentifier((string) ($data['esi_number'] ?? '')),
            'created_by'              => $actorUserId,
        ];

        $this->employees->insert($insert);
        $empId = (int) $this->employees->getInsertID();

        // Sync Task Management employee profile if linked to a CRM user
        if ($userId !== null) {
            $this->syncTmProfile($tenantId, $userId, $insert);
        }

        // Save bank account details if provided (encrypted + masked last 4)
        if (! empty($data['bank_account_number']) && ! empty($data['bank_ifsc'])) {
            $this->saveBankDetails($tenantId, $empId, [
                'account_holder_name' => ! empty($data['bank_holder_name']) ? $data['bank_holder_name'] : $fullName,
                'bank_name'           => $data['bank_name'] ?? '',
                'account_number'      => (string) $data['bank_account_number'],
                'ifsc_code'           => (string) $data['bank_ifsc'],
                'payment_frequency'   => $data['payment_frequency'] ?? 'Monthly',
            ]);
        }

        // Allocate prorated leave balances for current year
        $this->initializeLeaveBalances($tenantId, $empId, $doj, $actorUserId);

        // Assign salary template if chosen
        if (! empty($data['salary_template_id'])) {
            $this->assignSalaryTemplate($tenantId, $empId, (int) $data['salary_template_id'], $doj, $actorUserId);
        }

        // Start onboarding workflow if template provided or status Onboarding
        if (! empty($data['onboarding_template_id'])) {
            (new OnboardingService())->startOnboarding($tenantId, $empId, (int) $data['onboarding_template_id'], $actorUserId);
        }

        $this->audit->recordEmployeeHistory($tenantId, $empId, 'hired', "Employee {$code} joined ({$insert['status']})", [], ['date_of_joining' => $doj], $actorUserId, $doj);
        $this->audit->log($tenantId, 'employee', $empId, $actorUserId, 'created', "Created employee {$code}: {$fullName}");

        if ($db->transStatus() === false) {
            $err = $db->error();
            $db->transComplete();
            return ['ok' => false, 'message' => 'Employee save transaction failed: ' . ($err['message'] ?? 'Unknown DB error')];
        }
        $db->transComplete();

        return ['ok' => true, 'id' => $empId, 'employee' => $this->employees->find($empId)];
    }

    public function updateSection(int $tenantId, int $employeeId, array $data, int $actorUserId): array
    {
        $emp = $this->employees->where('tenant_id', $tenantId)->find($employeeId);
        if (! $emp) {
            return ['ok' => false, 'message' => 'Employee not found.'];
        }

        $allowed = [
            'first_name', 'last_name', 'dob', 'gender', 'phone_number', 'personal_email',
            'official_email', 'address', 'emergency_contact_name', 'emergency_contact_phone',
            'company_id', 'branch_id', 'department_id', 'designation_id', 'employment_type_id',
            'reporting_manager_id', 'shift_id', 'weekly_off_policy_id', 'attendance_policy_id',
            'holiday_group_id', 'work_location', 'work_mode', 'status',
        ];
        $update = ['updated_by' => $actorUserId];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $data)) {
                $update[$f] = $data[$f] === '' ? null : $data[$f];
            }
        }
        if (isset($update['first_name']) || isset($update['last_name'])) {
            $update['full_name'] = trim(($update['first_name'] ?? $emp['first_name']) . ' ' . ($update['last_name'] ?? $emp['last_name']));
        }

        $this->employees->update($employeeId, $update);
        if (! empty($emp['user_id'])) {
            $fresh = $this->employees->find($employeeId);
            if ($fresh) {
                $this->syncTmProfile($tenantId, (int) $emp['user_id'], $fresh);
            }
        }

        $this->audit->recordEmployeeHistory($tenantId, $employeeId, 'profile_updated', 'Employee profile updated', [], $update, $actorUserId);
        $this->audit->log($tenantId, 'employee', $employeeId, $actorUserId, 'updated', "Updated {$emp['employee_code']}");

        return ['ok' => true, 'employee' => $this->employees->find($employeeId)];
    }

    public function archiveEmployee(int $tenantId, int $employeeId, int $actorUserId): array
    {
        $emp = $this->employees->where('tenant_id', $tenantId)->find($employeeId);
        if (! $emp) {
            return ['ok' => false, 'message' => 'Employee not found.'];
        }
        $db = Database::connect();
        $hasPayroll = $db->table('hr_payroll_items')->where('employee_id', $employeeId)->countAllResults() > 0;
        $hasAtt     = $db->table('hr_attendance')->where('employee_id', $employeeId)->countAllResults() > 0;
        if ($hasPayroll || $hasAtt) {
            // Preserve dependent records - mark Inactive instead of permanent delete
            $this->employees->update($employeeId, ['status' => 'Inactive', 'updated_by' => $actorUserId]);
            $this->audit->recordEmployeeHistory($tenantId, $employeeId, 'status_change', 'Marked Inactive (historical attendance/payroll preserved)', ['status' => $emp['status']], ['status' => 'Inactive'], $actorUserId);
            return ['ok' => true, 'message' => 'Employee marked Inactive (attendance & payroll history preserved).'];
        }

        $this->employees->delete($employeeId);
        $this->audit->log($tenantId, 'employee', $employeeId, $actorUserId, 'archived', "Archived {$emp['employee_code']}");
        return ['ok' => true, 'message' => 'Employee archived.'];
    }

    public function getEmployeeDetail(int $tenantId, int $employeeId, bool $includeCompensation = false, bool $includeConfidentialDocs = false): ?array
    {
        $db = Database::connect();
        $emp = $db->table('hr_employees e')
            ->select('e.*, d.name as department_name, g.name as designation_name, et.name as employment_type_name, b.name as branch_name, c.name as company_name, m.full_name as manager_name, m.employee_code as manager_code, sh.name as shift_name, hg.name as holiday_group_name')
            ->join('tm_departments d', 'd.id = e.department_id', 'left')
            ->join('hr_designations g', 'g.id = e.designation_id', 'left')
            ->join('hr_employment_types et', 'et.id = e.employment_type_id', 'left')
            ->join('tm_branches b', 'b.id = e.branch_id', 'left')
            ->join('tm_companies c', 'c.id = e.company_id', 'left')
            ->join('hr_employees m', 'm.id = e.reporting_manager_id', 'left')
            ->join('hr_shifts sh', 'sh.id = e.shift_id', 'left')
            ->join('hr_holiday_groups hg', 'hg.id = e.holiday_group_id', 'left')
            ->where('e.tenant_id', $tenantId)
            ->where('e.id', $employeeId)
            ->where('e.deleted_at', null)
            ->get()
            ->getRowArray();

        if (! $emp) {
            return null;
        }

        $subordinates = $db->table('hr_employees')->select('id, employee_code, full_name, status')->where('reporting_manager_id', $employeeId)->where('deleted_at', null)->get()->getResultArray();
        $docsQ = $db->table('hr_employee_documents')->where('employee_id', $employeeId);
        if (! $includeConfidentialDocs) {
            $docsQ->where('is_confidential', 0);
        }
        $documents = $docsQ->orderBy('created_at', 'DESC')->get()->getResultArray();

        $attendance = $db->table('hr_attendance')->where('employee_id', $employeeId)->orderBy('attendance_date', 'DESC')->limit(30)->get()->getResultArray();
        $leaves = $db->table('hr_leave_balances lb')->select('lb.*, lt.code, lt.name as leave_name')->join('hr_leave_types lt', 'lt.id = lb.leave_type_id')->where('lb.employee_id', $employeeId)->where('lb.leave_year', (int) date('Y'))->get()->getResultArray();
        $leaveRequests = $db->table('hr_leave_requests lr')->select('lr.*, lt.name as leave_name')->join('hr_leave_types lt', 'lt.id = lr.leave_type_id')->where('lr.employee_id', $employeeId)->orderBy('lr.id', 'DESC')->limit(20)->get()->getResultArray();

        $salary = null;
        $salaryItems = [];
        $bank = null;
        $payslips = [];
        if ($includeCompensation) {
            $salary = $db->table('hr_employee_salaries')->where('employee_id', $employeeId)->where('is_current', 1)->get()->getRowArray();
            if ($salary) {
                $salaryItems = $db->table('hr_employee_salary_items')->where('employee_salary_id', (int) $salary['id'])->get()->getResultArray();
            }
            $bank = $db->table('hr_employee_bank_details')->where('employee_id', $employeeId)->get()->getRowArray();
            if ($bank) {
                $bank['masked_account'] = 'XXXX-XXXX-' . $bank['account_last4'];
                unset($bank['account_number_enc']);
            }
            $payslips = $db->table('hr_payslips p')->select('p.*, pi.net_salary')->join('hr_payroll_items pi', 'pi.id = p.payroll_item_id')->where('p.employee_id', $employeeId)->orderBy('p.payroll_year', 'DESC')->orderBy('p.payroll_month', 'DESC')->get()->getResultArray();
        }

        $projects = [];
        $tasks = [];
        if (! empty($emp['user_id'])) {
            $uid = (int) $emp['user_id'];
            $pmTable = $db->prefixTable('tm_project_members');
            $projects = $db->table('tm_projects p')
                ->where('p.tenant_id', $tenantId)
                ->where('p.deleted_at', null)
                ->groupStart()->where('p.manager_id', $uid)->orWhere("p.id IN (SELECT project_id FROM {$pmTable} WHERE user_id = {$uid})")->groupEnd()
                ->get()
                ->getResultArray();
            $tasks = $db->table('tm_tasks')->where('tenant_id', $tenantId)->where('primary_assignee_id', $uid)->where('deleted_at', null)->orderBy('due_date', 'ASC')->limit(25)->get()->getResultArray();
        }

        return [
            'employee'       => $emp,
            'subordinates'   => $subordinates,
            'documents'      => $documents,
            'attendance'     => $attendance,
            'leave_balances' => $leaves,
            'leave_requests' => $leaveRequests,
            'salary'         => $salary,
            'salary_items'   => $salaryItems,
            'bank'           => $bank,
            'payslips'       => $payslips,
            'projects'       => $projects,
            'tasks'          => $tasks,
            'onboarding'     => $db->table('hr_onboarding_records')->where('employee_id', $employeeId)->get()->getRowArray(),
            'history'        => $db->table('hr_employee_history')->where('employee_id', $employeeId)->orderBy('id', 'DESC')->limit(30)->get()->getResultArray(),
        ];
    }

    public function initiateExit(int $tenantId, int $employeeId, array $data, int $actorUserId): array
    {
        $emp = $this->employees->where('tenant_id', $tenantId)->find($employeeId);
        if (! $emp) {
            return ['ok' => false, 'message' => 'Employee not found.'];
        }
        $db = Database::connect();
        $resDate = $data['resignation_date'] ?? date('Y-m-d');
        $noticeDays = max(0, (int) ($data['notice_period_days'] ?? 30));
        $lwd = ! empty($data['last_working_date']) ? $data['last_working_date'] : date('Y-m-d', strtotime($resDate . " +{$noticeDays} days"));

        $db->table('hr_offboarding_records')->insert([
            'tenant_id'          => $tenantId,
            'employee_id'        => $employeeId,
            'exit_type'          => $data['exit_type'] ?? 'Resignation',
            'resignation_date'   => $resDate,
            'notice_period_days' => $noticeDays,
            'last_working_date'  => $lwd,
            'reason'             => $data['reason'] ?? null,
            'status'             => 'Pending Manager',
            'created_by'         => $actorUserId,
            'created_at'         => date('Y-m-d H:i:s'),
            'updated_at'         => date('Y-m-d H:i:s'),
        ]);
        $exitId = (int) $db->insertID();

        $this->employees->update($employeeId, ['last_working_date' => $lwd, 'updated_by' => $actorUserId]);

        foreach (['Knowledge & Task Handover', 'IT Assets & Access Card Return', 'Finance Full & Final Clearance'] as $cat) {
            $db->table('hr_offboarding_tasks')->insert([
                'tenant_id'      => $tenantId,
                'offboarding_id' => $exitId,
                'employee_id'    => $employeeId,
                'category'       => $cat,
                'title'          => $cat . ' for ' . $emp['full_name'],
                'status'         => 'Pending',
                'created_at'     => date('Y-m-d H:i:s'),
            ]);
        }

        // Do NOT deactivate CRM access prematurely before approved effective date!
        $this->audit->recordEmployeeHistory($tenantId, $employeeId, 'exit_initiated', "Exit initiated (LWD: {$lwd})", [], ['last_working_date' => $lwd], $actorUserId, $resDate);
        return ['ok' => true, 'id' => $exitId];
    }

    public function approveExit(int $tenantId, int $exitId, string $stage, int $actorUserId): array
    {
        $db = Database::connect();
        $rec = $db->table('hr_offboarding_records')->where('id', $exitId)->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $rec) {
            return ['ok' => false, 'message' => 'Offboarding record not found.'];
        }
        $now = date('Y-m-d H:i:s');
        if ($stage === 'manager') {
            $db->table('hr_offboarding_records')->where('id', $exitId)->update([
                'manager_approved_by' => $actorUserId,
                'status'              => 'Pending HR',
                'updated_at'          => $now,
            ]);
        } else {
            $db->table('hr_offboarding_records')->where('id', $exitId)->update([
                'hr_approved_by' => $actorUserId,
                'status'         => 'Approved',
                'updated_at'     => $now,
            ]);
            // Only deactivate user immediately if last_working_date <= today; otherwise hr:cron handles on effective date
            if ($rec['last_working_date'] <= date('Y-m-d')) {
                $this->finalizeEmployeeExit($tenantId, (int) $rec['id']);
            }
        }
        return ['ok' => true];
    }

    public function finalizeEmployeeExit(int $tenantId, int $exitId): bool
    {
        $db = Database::connect();
        $rec = $db->table('hr_offboarding_records')->where('id', $exitId)->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $rec || (int) $rec['access_deactivated'] === 1) {
            return false;
        }
        $emp = $this->employees->find((int) $rec['employee_id']);
        if (! $emp) {
            return false;
        }
        $status = $rec['exit_type'] === 'Termination' ? 'Terminated' : 'Resigned';
        $this->employees->update((int) $emp['id'], ['status' => $status, 'last_working_date' => $rec['last_working_date']]);
        if (! empty($emp['user_id'])) {
            $db->table('users')->where('id', (int) $emp['user_id'])->update(['active' => 0]);
        }
        $db->table('hr_offboarding_records')->where('id', $exitId)->update(['access_deactivated' => 1, 'status' => 'Completed']);
        return true;
    }

    public function saveBankDetails(int $tenantId, int $employeeId, array $data): void
    {
        $db = Database::connect();
        $acct = preg_replace('/\s+/', '', (string) $data['account_number']);
        $last4 = substr($acct, -4);
        $encrypted = base64_encode($acct);
        try {
            if (config('Encryption')->key !== '') {
                $encrypted = base64_encode(service('encrypter')->encrypt($acct));
            }
        } catch (\Throwable) {
            // Fallback base64 encoding when app.encryption.key is unset in dev
        }

        $row = [
            'tenant_id'           => $tenantId,
            'employee_id'         => $employeeId,
            'account_holder_name' => $data['account_holder_name'],
            'bank_name'           => $data['bank_name'] ?? null,
            'account_number_enc'  => $encrypted,
            'account_last4'       => $last4,
            'ifsc_code'           => strtoupper(trim((string) $data['ifsc_code'])),
            'payment_frequency'   => $data['payment_frequency'] ?? 'Monthly',
            'updated_at'          => date('Y-m-d H:i:s'),
        ];

        $existing = $db->table('hr_employee_bank_details')->where('employee_id', $employeeId)->get()->getRowArray();
        if ($existing) {
            $db->table('hr_employee_bank_details')->where('id', (int) $existing['id'])->update($row);
        } else {
            $row['created_at'] = date('Y-m-d H:i:s');
            $db->table('hr_employee_bank_details')->insert($row);
        }
    }

    private function initializeLeaveBalances(int $tenantId, int $employeeId, string $doj, int $actorUserId): void
    {
        $db = Database::connect();
        $year = (int) date('Y', strtotime($doj));
        $monthsRemaining = max(1, 13 - (int) date('n', strtotime($doj)));
        $types = $db->table('hr_leave_types')->where('tenant_id', $tenantId)->where('status', 'Active')->where('is_paid', 1)->get()->getResultArray();
        foreach ($types as $lt) {
            if ((float) $lt['annual_allocation'] <= 0) {
                continue;
            }
            $prorated = round(((float) $lt['annual_allocation'] / 12) * $monthsRemaining, 1);
            $exists = $db->table('hr_leave_balances')->where('employee_id', $employeeId)->where('leave_type_id', (int) $lt['id'])->where('leave_year', $year)->get()->getRowArray();
            if (! $exists) {
                $db->table('hr_leave_balances')->insert([
                    'tenant_id'     => $tenantId,
                    'employee_id'   => $employeeId,
                    'leave_type_id' => (int) $lt['id'],
                    'leave_year'    => $year,
                    'allocated'     => $prorated,
                    'balance'       => $prorated,
                    'updated_at'    => date('Y-m-d H:i:s'),
                ]);
                $db->table('hr_leave_transactions')->insert([
                    'tenant_id'     => $tenantId,
                    'employee_id'   => $employeeId,
                    'leave_type_id' => (int) $lt['id'],
                    'leave_year'    => $year,
                    'txn_type'      => 'Initial Allocation',
                    'days'          => $prorated,
                    'balance_after' => $prorated,
                    'dedupe_key'    => "init-{$employeeId}-{$lt['id']}-{$year}",
                    'remarks'       => 'Prorated on joining',
                    'created_by'    => $actorUserId,
                    'created_at'    => date('Y-m-d H:i:s'),
                ]);
            }
        }
    }

    private function assignSalaryTemplate(int $tenantId, int $employeeId, int $templateId, string $effectiveFrom, int $actorUserId): void
    {
        $payroll = new PayrollService();
        $payroll->assignTemplateToEmployee($tenantId, $employeeId, $templateId, $effectiveFrom, 'Initial salary assignment', $actorUserId);
    }

    private function syncTmProfile(int $tenantId, int $userId, array $emp): void
    {
        $db = Database::connect();
        $mgrUserId = null;
        if (! empty($emp['reporting_manager_id'])) {
            $mgr = $this->employees->find((int) $emp['reporting_manager_id']);
            $mgrUserId = $mgr && ! empty($mgr['user_id']) ? (int) $mgr['user_id'] : null;
        }
        $row = [
            'tenant_id'            => $tenantId,
            'user_id'              => $userId,
            'company_id'           => $emp['company_id'] ?? null,
            'branch_id'            => $emp['branch_id'] ?? null,
            'department_id'        => $emp['department_id'] ?? null,
            'reporting_manager_id' => $mgrUserId,
            'updated_at'           => date('Y-m-d H:i:s'),
        ];
        $exists = $db->table('tm_employee_profiles')->where('user_id', $userId)->get()->getRowArray();
        if ($exists) {
            $db->table('tm_employee_profiles')->where('id', (int) $exists['id'])->update($row);
        } else {
            $row['created_at'] = date('Y-m-d H:i:s');
            $db->table('tm_employee_profiles')->insert($row);
        }
    }

    private function maskIdentifier(string $val): ?string
    {
        $v = trim($val);
        if ($v === '') {
            return null;
        }
        $len = strlen($v);
        return $len <= 4 ? str_repeat('*', $len) : str_repeat('*', $len - 4) . substr($v, -4);
    }
}
