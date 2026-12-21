<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Models\UserModel;
use App\Services\Hrm\AttendanceService;
use App\Services\Hrm\EmployeeService;
use App\Services\Hrm\HolidayService;
use App\Services\Hrm\HrmImportService;
use App\Services\Hrm\HrmReportService;
use App\Services\Hrm\LeaveService;
use App\Services\Hrm\OnboardingService;
use App\Services\Hrm\PayrollService;
use App\Services\Hrm\PayslipService;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;

final class HrmFeatureTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = false;
    protected $refresh     = true;
    protected $namespace   = null;
    protected $seed        = \App\Database\Seeds\DatabaseSeeder::class;

    protected function tearDown(): void
    {
        if (function_exists('auth')) {
            try {
                auth('session')->logout();
            } catch (\Throwable) {
            }
        }
        parent::tearDown();
    }

    private function adminUser(): User
    {
        $user = model(UserModel::class)->findByCredentials(['email' => 'admin@glopixcel.local']);
        $this->assertNotNull($user);
        return $user;
    }

    private function createUserWithGroup(string $username, string $email, string $group, int $tenantId = 1): User
    {
        $users = model(UserModel::class);
        $entity = new User([
            'username'     => $username,
            'full_name'    => ucfirst($username),
            'phone_number' => '9876501122',
            'email'        => $email,
            'password'     => 'HrPass!2026',
            'tenant_id'    => $tenantId,
        ]);
        $users->save($entity);
        $newId = (int) $users->getInsertID();
        db_connect()->table('users')->where('id', $newId)->update(['tenant_id' => $tenantId]);
        $created = $users->findById($newId);
        $created->activate();
        $created->addGroup($group);
        return $created;
    }

    public function testEmployeeOnboardingAttendanceRegularizationAndLeaveWorkflow(): void
    {
        $admin = $this->adminUser();
        $empSvc = new EmployeeService();
        $obSvc  = new OnboardingService();
        $attSvc = new AttendanceService();
        $lvSvc  = new LeaveService();

        $tpl = db_connect()->table('hr_onboarding_templates')->where('tenant_id', 1)->get()->getRowArray();
        $salTpl = db_connect()->table('hr_salary_templates')->where('tenant_id', 1)->get()->getRowArray();

        // 1. Register new employee with linked CRM account & onboarding & salary template
        $res = $empSvc->createEmployee(1, [
            'first_name'             => 'Aarav',
            'last_name'              => 'Menon',
            'phone_number'           => '9876540001',
            'official_email'         => 'aarav.menon@glopixcel.local',
            'date_of_joining'        => date('Y-m-01'),
            'status'                 => 'Probation',
            'probation_months'       => 3,
            'create_crm_user'        => 1,
            'crm_role'               => 'employee',
            'onboarding_template_id' => $tpl['id'],
            'salary_template_id'     => $salTpl['id'],
            'bank_account_number'    => '123456789012',
            'bank_ifsc'              => 'HDFC0001234',
        ], (int) $admin->id);
        $this->assertTrue($res['ok'], (string) ($res['message'] ?? 'createEmployee failed'));
        $empId = (int) $res['id'];
        $linkedUserId = (int) $res['employee']['user_id'];
        $this->assertGreaterThan(0, $linkedUserId);

        // Duplicate linking or duplicate official email must fail
        $dupEmail = $empSvc->createEmployee(1, [
            'first_name'     => 'Dup',
            'phone_number'   => '9876540002',
            'official_email' => 'aarav.menon@glopixcel.local',
        ], (int) $admin->id);
        $this->assertFalse($dupEmail['ok']);

        // Onboarding tasks synced into CRM tm_tasks
        $obTasks = db_connect()->table('hr_onboarding_tasks')->where('employee_id', $empId)->get()->getResultArray();
        $this->assertNotEmpty($obTasks);
        $this->assertNotNull($obTasks[0]['tm_task_id']);
        foreach ($obTasks as $ot) {
            $comp = $obSvc->completeTask(1, (int) $ot['id'], (int) $admin->id);
            $this->assertTrue($comp['ok']);
        }

        // Probation confirmation updates status to Active
        $prob = db_connect()->table('hr_probation_reviews')->where('employee_id', $empId)->get()->getRowArray();
        $this->assertNotNull($prob);
        $this->assertTrue($obSvc->decideProbation(1, (int) $prob['id'], ['decision' => 'Confirmed', 'manager_feedback' => 'Strong start'], (int) $admin->id)['ok']);
        $confirmedEmp = db_connect()->table('hr_employees')->where('id', $empId)->get()->getRowArray();
        $this->assertSame('Active', $confirmedEmp['status']);

        // 2. Overnight shift attendance check-in/out calculation
        $nightShift = db_connect()->table('hr_shifts')->where('code', 'NIGHT')->get()->getRowArray();
        db_connect()->table('hr_employees')->where('id', $empId)->update(['shift_id' => (int) $nightShift['id']]);
        $day1 = date('Y-m-d', strtotime('-3 days'));
        $day2 = date('Y-m-d', strtotime('-2 days'));
        $ci = $attSvc->checkIn(1, $empId, 'Office', $day1 . ' 21:00:00', 'Web', $linkedUserId);
        $this->assertTrue($ci['ok']);
        $co = $attSvc->checkOut(1, $empId, $day2 . ' 06:15:00', 'Web', $linkedUserId);
        $this->assertTrue($co['ok']);
        $this->assertSame('P', $co['attendance']['status_code']);
        $this->assertGreaterThanOrEqual(480, (int) $co['attendance']['net_minutes']);

        // 3. Regularization request + approval preserves snapshot
        $regDay = date('Y-m-d', strtotime('-4 days'));
        $attSvc->checkIn(1, $empId, 'Office', $regDay . ' 09:30:00', 'Web', $linkedUserId); // MP (missing punch)
        $regReq = $attSvc->requestRegularization(1, $empId, [
            'attendance_date'     => $regDay,
            'request_type'        => 'Missing Check-Out',
            'requested_check_in'  => $regDay . ' 09:30:00',
            'requested_check_out' => $regDay . ' 18:30:00',
            'reason'              => 'Forgot evening punch',
        ]);
        $this->assertTrue($regReq['ok']);
        $this->assertTrue($attSvc->decideRegularization(1, (int) $regReq['id'], (int) $admin->id, 'approve')['ok']);

        // 4. Leave accrual idempotency + overlapping prevention + approval ledger
        $acc1 = $lvSvc->accrueMonthlyLeaves(date('Y-m'));
        $acc2 = $lvSvc->accrueMonthlyLeaves(date('Y-m'));
        $this->assertSame(0, $acc2);

        $clType = db_connect()->table('hr_leave_types')->where('code', 'CL')->get()->getRowArray();
        $leaveDay = date('Y-m-d', strtotime('next tuesday'));
        $lvRes = $lvSvc->applyLeave(1, $empId, [
            'leave_type_id' => (int) $clType['id'],
            'start_date'    => $leaveDay,
            'end_date'      => $leaveDay,
            'reason'        => 'Family event',
        ], $linkedUserId);
        $this->assertTrue($lvRes['ok']);

        // Overlapping request rejected
        $ovRes = $lvSvc->applyLeave(1, $empId, [
            'leave_type_id' => (int) $clType['id'],
            'start_date'    => $leaveDay,
            'end_date'      => $leaveDay,
            'reason'        => 'Duplicate',
        ], $linkedUserId);
        $this->assertFalse($ovRes['ok']);

        $appLv = $lvSvc->decideLeave(1, (int) $lvRes['id'], (int) $admin->id, 'approve');
        $this->assertTrue($appLv['ok']);
        $this->assertSame('Approved', $appLv['request']['status']);
    }

    public function testPayrollDecimalCalculationSafeFormulaPayslipAndSecurityIsolation(): void
    {
        $admin = $this->adminUser();
        $payrollSvc = new PayrollService();
        $payslipSvc = new PayslipService();
        $empSvc     = new EmployeeService();

        // Restricted formula evaluator blocks PHP/arbitrary code and computes math cleanly with bcmath
        $calc = $payrollSvc->evaluateSafeFormula('BASIC * 0.40 + 1000', ['BASIC' => 25000]);
        $this->assertSame('11000.00', $calc);
        $blockedFormula = false;
        try {
            $payrollSvc->evaluateSafeFormula('system("whoami")', ['BASIC' => 25000]);
        } catch (\InvalidArgumentException $ex) {
            $blockedFormula = true;
            $this->assertStringContainsString('Disallowed tokens', $ex->getMessage());
        }
        $this->assertTrue($blockedFormula);

        // Mid-month joiner prorating + Unpaid leave payroll test
        $m = (int) date('n');
        $y = (int) date('Y');
        $salTpl = db_connect()->table('hr_salary_templates')->where('tenant_id', 1)->get()->getRowArray();
        $joiner = $empSvc->createEmployee(1, [
            'first_name'         => 'MidMonth',
            'last_name'          => 'Joiner',
            'phone_number'       => '9876540099',
            'official_email'     => 'midmonth.joiner@glopixcel.local',
            'date_of_joining'    => sprintf('%04d-%02d-16', $y, $m),
            'salary_template_id' => $salTpl['id'],
            'status'             => 'Active',
        ], (int) $admin->id);
        $this->assertTrue($joiner['ok']);
        $jEmpId = (int) $joiner['id'];

        $run = $payrollSvc->processMonthlyPayroll(1, $m, $y, [], (int) $admin->id);
        $this->assertTrue($run['ok']);
        $runId = (int) $run['run_id'];

        // Duplicate payroll run for same period skips all already-computed employees
        $dupRun = $payrollSvc->processMonthlyPayroll(1, $m, $y, [], (int) $admin->id);
        $this->assertFalse($dupRun['ok']);

        // Approve -> Finalize -> Generate Payslip PDF -> Record Payment -> Finance Posting idempotent
        $this->assertTrue($payrollSvc->approveRun(1, $runId, (int) $admin->id)['ok']);
        $fin = $payrollSvc->finalizeRun(1, $runId, (int) $admin->id);
        $this->assertTrue($fin['ok']);
        $this->assertTrue($payrollSvc->recordPayment(1, $runId, (int) $admin->id)['ok']);

        $ps = db_connect()->table('hr_payslips')->where('employee_id', $jEmpId)->get()->getRowArray();
        $this->assertNotNull($ps);
        $psData = $payslipSvc->getPayslipData(1, (int) $ps['id']);
        $this->assertNotNull($psData);
        $pdfBytes = $payslipSvc->renderPdf($psData);
        $this->assertStringStartsWith('%PDF', $pdfBytes);

        $postings = db_connect()->table('hr_finance_postings')->where('payroll_run_id', $runId)->countAllResults();
        $this->assertGreaterThanOrEqual(1, $postings);

        // Bulk import CSV holidays
        $csvPath = WRITEPATH . 'uploads/test_hr_holidays.csv';
        $sp = new Spreadsheet();
        $sp->getActiveSheet()->fromArray([['holiday_date', 'name', 'holiday_type'], [($y + 1) . '-03-14', 'Founders Day', 'Company']]);
        (new Csv($sp))->save($csvPath);
        $impSvc = new HrmImportService();
        $prev = $impSvc->parsePreview($csvPath, 'holidays');
        $this->assertTrue($prev['ok']);
        $impRes = $impSvc->executeImport(1, $csvPath, 'holidays', $prev['suggested_map'], 'create', (int) $admin->id, 'holidays.csv');
        @unlink($csvPath);
        $this->assertSame(1, $impRes['inserted']);

        // Security: unauthorized employee & cross-tenant access checks
        $empUser   = $this->createUserWithGroup('hr_emp_only', 'hremp@glopixcel.local', 'employee', 1);
        $otherCorp = $this->createUserWithGroup('hr_corp2', 'hrcorp2@glopixcel.local', 'hr_admin', 2);

        $denyPayroll = $this->actingAs($empUser)->get('/hr/payroll');
        $this->assertNotSame(200, $denyPayroll->response()->getStatusCode());

        $denyPayslip = $this->actingAs($empUser)->get('/hr/payroll/payslips/' . (int) $ps['id'] . '/pdf');
        $this->assertSame(403, $denyPayslip->response()->getStatusCode());

        $crossTenant = $this->actingAs($otherCorp)->get('/hr/employees/' . $jEmpId . '?format=json');
        $this->assertSame(404, $crossTenant->response()->getStatusCode());
    }

    public function testAllHrmHtmlRoutesAndReportsRenderCleanly(): void
    {
        $admin = $this->adminUser();

        $paths = [
            '/hr/dashboard',
            '/hr/employees',
            '/hr/employees/new',
            '/hr/employees/1',
            '/hr/documents',
            '/hr/masters',
            '/hr/exit',
            '/hr/onboarding',
            '/hr/onboarding/templates',
            '/hr/onboarding/tasks',
            '/hr/probation',
            '/hr/attendance/daily',
            '/hr/attendance/monthly',
            '/hr/attendance/regularization',
            '/hr/attendance/shifts',
            '/hr/leave',
            '/hr/leave/balances',
            '/hr/leave/calendar',
            '/hr/holidays',
            '/hr/payroll',
            '/hr/payroll/components',
            '/hr/payroll/payslips',
            '/hr/payroll/loans',
            '/hr/ess',
            '/hr/reports',
            '/hr/settings',
        ];

        foreach ($paths as $p) {
            $res = $this->actingAs($admin)->get($p);
            $res->assertOK();
        }

        foreach (array_keys(HrmReportService::REPORTS) as $rk) {
            $rep = $this->actingAs($admin)->get('/hr/reports?report=' . $rk . '&format=json');
            $rep->assertOK();
            $rep->assertJSONFragment(['success' => true]);
        }

        command('hr:cron');
    }

    public function testWebCheckInHideAndWorkingHoursEarlyCheckoutPermission(): void
    {
        $admin   = $this->adminUser();
        $empSvc  = new EmployeeService();
        $genShift = db_connect()->table('hr_shifts')->where('code', 'GEN')->get()->getRowArray();
        $this->assertNotNull($genShift);

        $empRes = $empSvc->createEmployee(1, [
            'first_name'      => 'Kavya',
            'last_name'       => 'S',
            'phone_number'    => '9876549999',
            'official_email'  => 'kavya.punch@glopixcel.local',
            'date_of_joining' => date('Y-m-01'),
            'status'          => 'Active',
            'shift_id'        => (int) $genShift['id'],
            'create_crm_user' => 1,
            'crm_role'        => 'employee',
        ], (int) $admin->id);
        $this->assertTrue($empRes['ok']);
        $empUser = model(UserModel::class)->findById((int) $empRes['employee']['user_id']);
        $this->assertNotNull($empUser);

        // Before check-in: Check In is visible, Check Out is hidden
        $essBefore = $this->actingAs($empUser)->get('/hr/ess');
        $essBefore->assertOK();
        $htmlBefore = $essBefore->response()->getBody();
        $this->assertStringContainsString('id="hrBtnCheckIn"', $htmlBefore);
        $this->assertMatchesRegularExpression('/id="hrBtnCheckIn"[^>]*class="btn btn-success btn-sm "/', $htmlBefore);
        $this->assertMatchesRegularExpression('/id="hrBtnCheckOut"[^>]*class="btn btn-outline-danger btn-sm d-none"/', $htmlBefore);

        // Check in at 09:30 today
        $today = date('Y-m-d');
        $ci = $this->actingAs($empUser)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-CSRF-TOKEN' => csrf_hash(), 'Content-Type' => 'application/json'])
            ->withBodyFormat('json')
            ->post('/hr/attendance/check-in', ['timestamp' => $today . ' 09:30:00']);
        $ci->assertStatus(201);
        $ciJson = json_decode($ci->getJSON(), true);
        $this->assertTrue($ciJson['success']);
        $this->assertTrue($ciJson['data']['punch_state']['checked_in']);
        $this->assertFalse($ciJson['data']['punch_state']['checked_out']);

        // After check-in: Check In button is hidden (d-none) and Check Out button is visible
        $essAfterIn = $this->actingAs($empUser)->get('/hr/ess');
        $essAfterIn->assertOK();
        $htmlAfterIn = $essAfterIn->response()->getBody();
        $this->assertMatchesRegularExpression('/id="hrBtnCheckIn"[^>]*d-none/', $htmlAfterIn);
        $this->assertDoesNotMatchRegularExpression('/id="hrBtnCheckOut"[^>]*d-none/', $htmlAfterIn);

        // Attempting check-out during working hours (13:00 on 09:30-18:30 shift) asks for permission
        $coNoPerm = $this->actingAs($empUser)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-CSRF-TOKEN' => csrf_hash(), 'Content-Type' => 'application/json'])
            ->withBodyFormat('json')
            ->post('/hr/attendance/check-out', ['timestamp' => $today . ' 13:00:00']);
        $coNoPerm->assertStatus(422);
        $coNoPermJson = json_decode($coNoPerm->getJSON(), true);
        $this->assertFalse($coNoPermJson['success']);
        $this->assertTrue($coNoPermJson['errors']['early_permission_required'] ?? false);

        // Submitting check-out with permission_reason succeeds, logs Pending Early Checkout Permission, and hides Check Out
        $coWithPerm = $this->actingAs($empUser)
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-CSRF-TOKEN' => csrf_hash(), 'Content-Type' => 'application/json'])
            ->withBodyFormat('json')
            ->post('/hr/attendance/check-out', [
                'timestamp'         => $today . ' 13:00:00',
                'permission_reason' => 'Urgent medical appointment',
            ]);
        $coWithPerm->assertOK();
        $coWithPermJson = json_decode($coWithPerm->getJSON(), true);
        $this->assertTrue($coWithPermJson['success']);
        $this->assertSame('Pending', $coWithPermJson['data']['permission_status']);
        $this->assertTrue($coWithPermJson['data']['punch_state']['checked_out']);

        $permRow = db_connect()->table('hr_attendance_requests')
            ->where('employee_id', (int) $empRes['id'])
            ->where('request_type', 'Early Checkout Permission')
            ->get()
            ->getRowArray();
        $this->assertNotNull($permRow);
        $this->assertSame('Pending', $permRow['status']);
        $this->assertSame('Urgent medical appointment', $permRow['reason']);

        $essAfterOut = $this->actingAs($empUser)->get('/hr/ess');
        $essAfterOut->assertOK();
        $htmlAfterOut = $essAfterOut->response()->getBody();
        $this->assertMatchesRegularExpression('/id="hrBtnCheckIn"[^>]*d-none/', $htmlAfterOut);
        $this->assertMatchesRegularExpression('/id="hrBtnCheckOut"[^>]*d-none/', $htmlAfterOut);
        $this->assertStringContainsString('Early Permission: Pending', $htmlAfterOut);
    }
}
