<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Models\LeadModel;
use App\Models\UserModel;
use App\Services\TaskManagement\ApprovalService;
use App\Services\TaskManagement\AssignmentService;
use App\Services\TaskManagement\DependencyService;
use App\Services\TaskManagement\MilestoneService;
use App\Services\TaskManagement\ProjectService;
use App\Services\TaskManagement\RecurrenceService;
use App\Services\TaskManagement\ReportingService;
use App\Services\TaskManagement\SchedulingService;
use App\Services\TaskManagement\TaskService;
use App\Services\TaskManagement\TimeTrackingService;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class TaskManagementTest extends CIUnitTestCase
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

    private function createEmployee(string $username, string $email, int $tenantId = 1, string $group = 'employee'): User
    {
        $users = model(UserModel::class);
        $entity = new User([
            'username'     => $username,
            'full_name'    => ucfirst($username),
            'phone_number' => '9876543210',
            'email'        => $email,
            'password'     => 'EmpPass!123',
            'active'       => 1,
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

    public function testIndependentProjectAndMilestoneTasksAndProgressRollup(): void
    {
        $admin = $this->adminUser();
        $emp   = $this->createEmployee('tm_dev1', 'tm_dev1@glopixcel.local');

        $projectSvc   = new ProjectService();
        $milestoneSvc = new MilestoneService();
        $taskSvc      = new TaskService();

        // 1. Admin creates an independent task without a project
        $indep = $taskSvc->createTask(1, [
            'title'               => 'Independent Compliance Audit',
            'primary_assignee_id' => (int) $emp->id,
            'due_date'            => date('Y-m-d', strtotime('+3 days')),
        ], (int) $admin->id);
        $this->assertTrue($indep['ok']);
        $this->assertNull($indep['task']['project_id']);

        // 2. Admin creates a project + project task without milestone
        $proj = $projectSvc->create(1, ['name' => 'Portal Revamp', 'manager_id' => (int) $admin->id], (int) $admin->id);
        $this->assertTrue($proj['ok']);
        $projectId = (int) $proj['id'];

        $prjTask = $taskSvc->createTask(1, [
            'title'               => 'Kickoff Workshop',
            'project_id'          => $projectId,
            'primary_assignee_id' => (int) $emp->id,
            'estimated_hours'     => 4,
        ], (int) $admin->id);
        $this->assertTrue($prjTask['ok']);
        $this->assertNull($prjTask['task']['milestone_id']);

        // 3. Milestone linkage + mismatch guard
        $mls = $milestoneSvc->create(1, $projectId, ['name' => 'Backend Sprint', 'due_date' => date('Y-m-d', strtotime('+10 days'))], (int) $admin->id);
        $this->assertTrue($mls['ok']);
        $milestoneId = (int) $mls['id'];

        $projOther = $projectSvc->create(1, ['name' => 'Other Project'], (int) $admin->id);
        $badLink = $taskSvc->createTask(1, [
            'title'        => 'Invalid Mismatch Task',
            'project_id'   => (int) $projOther['id'],
            'milestone_id' => $milestoneId,
        ], (int) $admin->id);
        $this->assertFalse($badLink['ok']);

        $mlsTask = $taskSvc->createTask(1, [
            'title'               => 'Build REST Endpoints',
            'project_id'          => $projectId,
            'milestone_id'        => $milestoneId,
            'primary_assignee_id' => (int) $emp->id,
            'reviewer_id'         => (int) $admin->id,
            'approval_required'   => 1,
            'estimated_hours'     => 8,
        ], (int) $admin->id);
        $this->assertTrue($mlsTask['ok']);
        $mlsTaskId = (int) $mlsTask['id'];

        // 6 & 7 & 8 & 9 & 10: Acknowledge -> Start -> Log Time -> Submit -> Approve -> Progress Rollup
        $assignSvc = new AssignmentService();
        $ack = $assignSvc->acknowledge(1, $mlsTaskId, (int) $emp->id);
        $this->assertSame('Acknowledged', $ack['task']['status']);

        $start = $taskSvc->changeStatus(1, $mlsTaskId, 'In Progress', (int) $emp->id);
        $this->assertSame('In Progress', $start['task']['status']);

        $timeSvc = new TimeTrackingService();
        $tStart = $timeSvc->startTimer(1, $mlsTaskId, (int) $emp->id);
        $this->assertTrue($tStart['ok']);
        // Overlapping timer on another task must fail
        $overlap = $timeSvc->startTimer(1, (int) $prjTask['id'], (int) $emp->id);
        $this->assertFalse($overlap['ok']);

        $tStop = $timeSvc->stopTimer(1, $mlsTaskId, (int) $emp->id, 'Completed API build');
        $this->assertTrue($tStop['ok']);

        $manual = $timeSvc->addManualEntry(1, $mlsTaskId, (int) $emp->id, [
            'duration_minutes' => 120,
            'work_date'        => date('Y-m-d'),
            'edit_reason'      => 'Code review and fixes',
        ]);
        $this->assertTrue($manual['ok']);

        // Approval required blocks direct employee completion
        $blockedComplete = $taskSvc->changeStatus(1, $mlsTaskId, 'Completed', (int) $emp->id, null, null, false);
        $this->assertFalse($blockedComplete['ok']);

        $approvalSvc = new ApprovalService();
        $sub = $approvalSvc->submitForApproval(1, $mlsTaskId, (int) $emp->id, ['completion_notes' => 'Ready for QA', 'reviewer_ids' => [(int) $admin->id]]);
        $this->assertTrue($sub['ok']);

        // Rejection returns to actionable state + requires reason
        $badReject = $approvalSvc->decide(1, $mlsTaskId, (int) $admin->id, 'reject', '');
        $this->assertFalse($badReject['ok']);

        $rej = $approvalSvc->decide(1, $mlsTaskId, (int) $admin->id, 'reject', 'Missing integration test');
        $this->assertTrue($rej['ok']);
        $this->assertSame('Rejected', $rej['task']['status']);

        // Resubmit and approve
        $taskSvc->changeStatus(1, $mlsTaskId, 'In Progress', (int) $emp->id);
        $approvalSvc->submitForApproval(1, $mlsTaskId, (int) $emp->id, ['completion_notes' => 'Tests added', 'reviewer_ids' => [(int) $admin->id]]);
        $app = $approvalSvc->decide(1, $mlsTaskId, (int) $admin->id, 'approve', 'Looks solid');
        $this->assertTrue($app['ok']);
        $this->assertSame('Completed', $app['task']['status']);

        // Verify Milestone hit 100% Completed and Project rolled up (50% since prjTask is Assigned, mlsTask is Completed)
        $updatedMls = db_connect()->table('tm_milestones')->where('id', $milestoneId)->get()->getRowArray();
        $this->assertSame('Completed', $updatedMls['status']);
        $this->assertSame(100, (int) $updatedMls['progress_percent']);

        $updatedPrj = db_connect()->table('tm_projects')->where('id', $projectId)->get()->getRowArray();
        $this->assertGreaterThanOrEqual(50, (int) $updatedPrj['progress_percent']);
    }

    public function testFutureSchedulingConflictsRecurrenceDependenciesAndReminders(): void
    {
        $admin = $this->adminUser();
        $emp   = $this->createEmployee('tm_dev2', 'tm_dev2@glopixcel.local');

        $taskSvc  = new TaskService();
        $schedSvc = new SchedulingService();
        $depSvc   = new DependencyService();
        $recSvc   = new RecurrenceService();

        // 4 & 5. Future Scheduled task activation
        $future = $taskSvc->createTask(1, [
            'title'                => 'Future Activation Task',
            'primary_assignee_id'  => (int) $emp->id,
            'scheduled_publish_at' => date('Y-m-d H:i:s', strtotime('+2 hours')),
            'due_date'             => date('Y-m-d', strtotime('+2 days')),
        ], (int) $admin->id);
        $this->assertTrue($future['ok']);
        $this->assertSame('Scheduled', $future['task']['status']);

        // Simulate time reaching publish timestamp and run activator
        db_connect()->table('tm_tasks')->where('id', (int) $future['id'])->update(['scheduled_publish_at' => date('Y-m-d H:i:s', strtotime('-5 minutes'))]);
        $activated = $schedSvc->activateDueScheduledTasks();
        $this->assertGreaterThanOrEqual(1, $activated);
        $activatedRow = db_connect()->table('tm_tasks')->where('id', (int) $future['id'])->get()->getRowArray();
        $this->assertSame('Assigned', $activatedRow['status']);

        // 12. Schedule conflicts (leave + overlapping schedule)
        $conflictDay = date('Y-m-d', strtotime('+5 days'));
        db_connect()->table('tm_employee_leaves')->insert([
            'tenant_id'  => 1,
            'user_id'    => (int) $emp->id,
            'start_date' => $conflictDay,
            'end_date'   => $conflictDay,
            'status'     => 'Approved',
            'reason'     => 'Personal leave',
        ]);

        // Without override reason, conflict blocks scheduling
        $blockedSched = $schedSvc->scheduleTask(1, (int) $future['id'], [
            'user_id'            => (int) $emp->id,
            'planned_start_date' => $conflictDay,
            'due_date'           => $conflictDay,
        ], (int) $admin->id, true);
        $this->assertFalse($blockedSched['ok']);
        $this->assertNotEmpty($blockedSched['conflicts']);

        // With override reason, succeeds with audit
        $okSched = $schedSvc->scheduleTask(1, (int) $future['id'], [
            'user_id'            => (int) $emp->id,
            'planned_start_date' => $conflictDay,
            'due_date'           => $conflictDay,
            'override_reason'    => 'Urgent production go-live approved by director',
        ], (int) $admin->id, true);
        $this->assertTrue($okSched['ok']);

        // 11. Recurring task idempotency
        $rule = $recSvc->createRule(1, [
            'title'               => 'Daily Backup Verification',
            'frequency'           => 'daily',
            'interval_value'      => 1,
            'start_date'          => date('Y-m-d'),
            'holiday_policy'      => 'run_anyway',
            'primary_assignee_id' => (int) $emp->id,
        ], (int) $admin->id);
        $this->assertTrue($rule['ok']);

        $gen1 = $recSvc->generateDueInstances(date('Y-m-d'), $taskSvc);
        $this->assertGreaterThanOrEqual(1, $gen1);
        $countBefore = db_connect()->table('tm_task_recurrence_instances')->where('rule_id', (int) $rule['id'])->countAllResults();
        // Resetting next_run_date back to today must NOT create duplicate occurrence
        db_connect()->table('tm_task_recurrence_rules')->where('id', (int) $rule['id'])->update(['next_run_date' => date('Y-m-d')]);
        $recSvc->generateDueInstances(date('Y-m-d'), $taskSvc);
        $countAfter = db_connect()->table('tm_task_recurrence_instances')->where('rule_id', (int) $rule['id'])->countAllResults();
        $this->assertSame($countBefore, $countAfter);

        // 14. Circular dependencies + blocking transitions
        $tA = $taskSvc->createTask(1, ['title' => 'Task Alpha', 'primary_assignee_id' => (int) $emp->id], (int) $admin->id);
        $tB = $taskSvc->createTask(1, ['title' => 'Task Beta', 'primary_assignee_id' => (int) $emp->id], (int) $admin->id);
        $depRes = $depSvc->addDependency(1, (int) $tB['id'], (int) $tA['id'], 'FS', 0, (int) $admin->id);
        $this->assertTrue($depRes['ok']);

        // Circular B -> A must fail
        $cycle = $depSvc->addDependency(1, (int) $tA['id'], (int) $tB['id'], 'FS', 0, (int) $admin->id);
        $this->assertFalse($cycle['ok']);

        // Task Beta cannot move to In Progress until Alpha finishes
        $blockedMove = $taskSvc->changeStatus(1, (int) $tB['id'], 'In Progress', (int) $emp->id);
        $this->assertFalse($blockedMove['ok']);

        $taskSvc->changeStatus(1, (int) $tA['id'], 'Completed', (int) $admin->id, null, null, true);
        $unblockedMove = $taskSvc->changeStatus(1, (int) $tB['id'], 'In Progress', (int) $emp->id);
        $this->assertTrue($unblockedMove['ok']);

        // 13. Overdue reminder generation via CLI cron
        $odTask = $taskSvc->createTask(1, [
            'title'               => 'Overdue Critical Task',
            'primary_assignee_id' => (int) $emp->id,
            'priority'            => 'Critical',
            'due_date'            => date('Y-m-d', strtotime('-2 days')),
        ], (int) $admin->id);
        $this->assertTrue($odTask['ok']);
        command('tm:cron');
        $rem = db_connect()->table('tm_reminders')->where('task_id', (int) $odTask['id'])->where('reminder_type', 'overdue')->countAllResults();
        $this->assertSame(1, $rem);
    }

    public function testSecurityTenantIsolationBulkValidationCrmLinkAndSynchronizedViews(): void
    {
        $admin = $this->adminUser();
        $empA  = $this->createEmployee('tm_emp_a', 'tm_emp_a@glopixcel.local', 1, 'employee');
        $empB  = $this->createEmployee('tm_emp_b', 'tm_emp_b@glopixcel.local', 1, 'employee');
        $otherTenantUser = $this->createEmployee('tm_tenant2', 'tm_t2@glopixcel.local', 2, 'company_admin');

        $taskSvc = new TaskService();
        $secretTask = $taskSvc->createTask(1, [
            'title'               => 'Confidential Exec Task',
            'primary_assignee_id' => (int) $empA->id,
            'owner_id'            => (int) $admin->id,
            'visibility'          => 'Private',
        ], (int) $admin->id);

        // 15. Unauthorized employee B cannot view private task assigned to employee A via HTTP endpoint
        $denied = $this->actingAs($empB)->get('/tasks/' . (int) $secretTask['id'] . '?format=json');
        $this->assertSame(404, $denied->response()->getStatusCode());

        // 16. Cross-company user (tenant_id = 2) cannot access tenant 1 task
        $crossTenant = $this->actingAs($otherTenantUser)->get('/tasks/' . (int) $secretTask['id'] . '?format=json');
        $this->assertSame(404, $crossTenant->response()->getStatusCode());

        // 17. Bulk operation enforces per-record access
        $empBTask = $taskSvc->createTask(1, [
            'title'               => 'Emp B Own Task',
            'primary_assignee_id' => (int) $empB->id,
            'visibility'          => 'Private',
        ], (int) $empB->id);

        $bulkRes = $taskSvc->bulkAction(1, [(int) $secretTask['id'], (int) $empBTask['id']], 'priority', ['priority' => 'High'], (int) $empB->id, false, false);
        $this->assertSame(1, $bulkRes['processed']);
        $this->assertCount(1, $bulkRes['errors']);

        // 19. CRM-linked task appears in CRM Lead activity_logs
        $lead = model(LeadModel::class)->where('tenant_id', 1)->first();
        $this->assertNotNull($lead);
        $crmTask = $taskSvc->createTask(1, [
            'title'               => 'Follow up Lead Quote',
            'task_type'           => 'CRM Lead Task',
            'crm_entity_type'     => 'lead',
            'crm_entity_id'       => (int) $lead['id'],
            'primary_assignee_id' => (int) $empA->id,
        ], (int) $admin->id);
        $this->assertTrue($crmTask['ok']);

        $crmLog = db_connect()->table('activity_logs')->where('lead_id', (int) $lead['id'])->where('module', 'task_management')->countAllResults();
        $this->assertGreaterThanOrEqual(1, $crmLog);

        // 18 & 20. Views + Reports + Existing CRM Routes remain intact
        $dashRes = $this->actingAs($admin)->get('/tm/dashboard?format=json');
        $dashRes->assertOK();
        $dashRes->assertJSONFragment(['success' => true]);

        $calRes = $this->actingAs($admin)->get('/calendar?format=json');
        $calRes->assertOK();
        $calRes->assertJSONFragment(['success' => true]);

        $wlRes = $this->actingAs($admin)->get('/workload?format=json');
        $wlRes->assertOK();
        $wlRes->assertJSONFragment(['success' => true]);

        foreach (array_keys(ReportingService::REPORTS) as $rk) {
            $repRes = $this->actingAs($admin)->get('/tm/reports?report=' . $rk . '&format=json');
            $repRes->assertOK();
            $repRes->assertJSONFragment(['success' => true]);
        }

        // Existing CRM dashboard & leads still work cleanly
        $this->actingAs($admin)->get('/dashboard')->assertOK();
        $this->actingAs($admin)->get('/leads')->assertOK();
    }

    public function testAllTaskManagementHtmlViewsRenderCleanly(): void
    {
        $admin = $this->adminUser();
        $paths = [
            '/tm/dashboard',
            '/tm/workspace',
            '/projects',
            '/projects/1',
            '/milestones',
            '/tasks',
            '/tasks/1',
            '/tasks?view=kanban',
            '/tm/recurrence',
            '/calendar',
            '/tm/gantt',
            '/tm/scheduler',
            '/workload',
            '/tm/timesheets',
            '/tm/approvals',
            '/tm/templates',
            '/tm/automation',
            '/tm/reports',
            '/tm/settings',
            '/tm/archive',
            '/leads/view/1',
        ];

        foreach ($paths as $path) {
            $res = $this->actingAs($admin)->get($path);
            $res->assertOK();
        }
    }

    public function testJsonTaskCreationEndpoint(): void
    {
        $admin = $this->adminUser();

        // Empty JSON payload returns 422 validation error with CSRF token
        $emptyRes = $this->actingAs($admin)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
                'Content-Type'     => 'application/json',
            ])
            ->withBodyFormat('json')
            ->post('/tasks', ['title' => '']);
        $emptyRes->assertStatus(422);
        $emptyRes->assertJSONFragment(['success' => false]);

        // Valid JSON payload creates task cleanly and returns task_code
        $okRes = $this->actingAs($admin)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
                'Content-Type'     => 'application/json',
            ])
            ->withBodyFormat('json')
            ->post('/tasks', [
                'title'               => 'JSON Quick Task Verification',
                'task_type'           => 'Independent Task',
                'priority'            => 'High',
                'primary_assignee_id' => (int) $admin->id,
                'estimated_hours'     => 2.5,
            ]);
        $okRes->assertStatus(201);
        $okRes->assertJSONFragment(['success' => true]);

        // Project creation via JSON endpoint
        $prjRes = $this->actingAs($admin)
            ->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'X-CSRF-TOKEN'     => csrf_hash(),
                'Content-Type'     => 'application/json',
            ])
            ->withBodyFormat('json')
            ->post('/projects', [
                'name'              => 'JSON Project Creation Check',
                'project_type'      => 'Client',
                'client_id'         => '',
                'customer_name'     => 'Apex Infra',
                'department_id'     => '',
                'manager_id'        => (int) $admin->id,
                'start_date'        => date('Y-m-d'),
                'expected_end_date' => '',
                'estimated_hours'   => 40,
                'priority'          => 'Medium',
                'description'       => '',
            ]);
        $prjRes->assertStatus(201);
        $prjJson = json_decode($prjRes->getJSON(), true);
        $this->assertTrue($prjJson['success']);
        $projectId = (int) ($prjJson['data']['id'] ?? 0);
        $this->assertGreaterThan(0, $projectId);
        $this->actingAs($admin)->get('/projects/' . $projectId)->assertOK();
    }
}
