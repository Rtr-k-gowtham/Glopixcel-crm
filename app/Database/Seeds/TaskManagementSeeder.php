<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class TaskManagementSeeder extends Seeder
{
    public function run(): void
    {
        $now      = date('Y-m-d H:i:s');
        $today    = date('Y-m-d');
        $tenantId = 1;

        // 1. Default Company
        $company = $this->db->table('tm_companies')
            ->where('tenant_id', $tenantId)
            ->where('code', 'GLX-HQ')
            ->get()
            ->getRowArray();

        if (! $company) {
            $this->db->table('tm_companies')->insert([
                'tenant_id'            => $tenantId,
                'code'                 => 'GLX-HQ',
                'name'                 => 'Glopixcel Technologies Pvt Ltd',
                'timezone'             => 'Asia/Kolkata',
                'work_start'           => '09:30',
                'work_end'             => '18:30',
                'daily_capacity_hours' => 8.00,
                'weekend_days_json'    => json_encode([0]),
                'status'               => 'Active',
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
            $companyId = (int) $this->db->insertID();
        } else {
            $companyId = (int) $company['id'];
        }

        // 2. Branches
        $branches = [
            ['code' => 'CHE-MAIN', 'name' => 'Chennai Head Office', 'city' => 'Chennai'],
            ['code' => 'CBE-OPS',  'name' => 'Coimbatore Delivery Center', 'city' => 'Coimbatore'],
        ];
        $firstBranchId = null;
        foreach ($branches as $b) {
            $row = $this->db->table('tm_branches')
                ->where('company_id', $companyId)
                ->where('code', $b['code'])
                ->get()
                ->getRowArray();
            if (! $row) {
                $this->db->table('tm_branches')->insert([
                    'tenant_id'  => $tenantId,
                    'company_id' => $companyId,
                    'code'       => $b['code'],
                    'name'       => $b['name'],
                    'city'       => $b['city'],
                    'timezone'   => 'Asia/Kolkata',
                    'status'     => 'Active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $id = (int) $this->db->insertID();
            } else {
                $id = (int) $row['id'];
            }
            $firstBranchId ??= $id;
        }

        // Users lookup for manager / assignees
        $users = $this->db->table('users')->orderBy('id', 'ASC')->get()->getResultArray();
        $firstUserId  = ! empty($users) ? (int) $users[0]['id'] : null;
        $secondUserId = isset($users[1]) ? (int) $users[1]['id'] : $firstUserId;

        // 3. Departments
        $departments = [
            ['code' => 'ENG',  'name' => 'Engineering & Delivery'],
            ['code' => 'SLS',  'name' => 'Enterprise Sales'],
            ['code' => 'OPS',  'name' => 'Operations & Support'],
            ['code' => 'DES',  'name' => 'Product & UI/UX'],
        ];
        $deptIds = [];
        foreach ($departments as $d) {
            $row = $this->db->table('tm_departments')
                ->where('tenant_id', $tenantId)
                ->where('code', $d['code'])
                ->get()
                ->getRowArray();
            if (! $row) {
                $this->db->table('tm_departments')->insert([
                    'tenant_id'  => $tenantId,
                    'company_id' => $companyId,
                    'branch_id'  => $firstBranchId,
                    'code'       => $d['code'],
                    'name'       => $d['name'],
                    'manager_id' => $firstUserId,
                    'status'     => 'Active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $deptIds[$d['code']] = (int) $this->db->insertID();
            } else {
                $deptIds[$d['code']] = (int) $row['id'];
            }
        }

        // 4. Employee Profiles for all existing users
        foreach ($users as $idx => $u) {
            $exists = $this->db->table('tm_employee_profiles')->where('user_id', (int) $u['id'])->get()->getRowArray();
            if (! $exists) {
                $this->db->table('tm_employee_profiles')->insert([
                    'tenant_id'            => (int) ($u['tenant_id'] ?? $tenantId),
                    'user_id'              => (int) $u['id'],
                    'company_id'           => $companyId,
                    'branch_id'            => $firstBranchId,
                    'department_id'        => $idx === 0 ? $deptIds['ENG'] : $deptIds['SLS'],
                    'reporting_manager_id' => $idx === 0 ? null : $firstUserId,
                    'designation'          => $idx === 0 ? 'Platform Admin / PM' : 'Operations Specialist',
                    'work_start'           => '09:30',
                    'work_end'             => '18:30',
                    'daily_capacity_hours' => 8.00,
                    'skills_json'          => json_encode(['CRM', 'Implementation', 'Client Follow-up']),
                    'hourly_rate'          => 1200.00,
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);
            }
        }

        // 5. Holidays (fixed upcoming company holidays)
        $holidays = [
            ['date' => date('Y') . '-01-26', 'name' => 'Republic Day'],
            ['date' => date('Y') . '-08-15', 'name' => 'Independence Day'],
            ['date' => date('Y') . '-10-02', 'name' => 'Gandhi Jayanti'],
            ['date' => date('Y') . '-12-25', 'name' => 'Christmas Day'],
        ];
        foreach ($holidays as $h) {
            $exists = $this->db->table('tm_holidays')
                ->where('tenant_id', $tenantId)
                ->where('holiday_date', $h['date'])
                ->get()
                ->getRowArray();
            if (! $exists) {
                $this->db->table('tm_holidays')->insert([
                    'tenant_id'    => $tenantId,
                    'company_id'   => $companyId,
                    'branch_id'    => $firstBranchId,
                    'holiday_date' => $h['date'],
                    'name'         => $h['name'],
                    'is_optional'  => 0,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
            }
        }

        // 6. Tags
        $tags = [
            ['name' => 'Urgent',   'color' => '#DC2626'],
            ['name' => 'Client',   'color' => '#9224CC'],
            ['name' => 'Internal', 'color' => '#2563EB'],
            ['name' => 'QA',       'color' => '#D97706'],
            ['name' => 'Design',   'color' => '#16A34A'],
        ];
        foreach ($tags as $tg) {
            $exists = $this->db->table('tm_tags')->where('tenant_id', $tenantId)->where('name', $tg['name'])->get()->getRowArray();
            if (! $exists) {
                $this->db->table('tm_tags')->insert([
                    'tenant_id' => $tenantId,
                    'name'      => $tg['name'],
                    'color'     => $tg['color'],
                ]);
            }
        }

        // 7. Default TM Settings
        $defaults = [
            'overdue_escalation_hours'    => '24',
            'reminder_before_hours'       => '4',
            'allow_weekend_scheduling'    => '0',
            'parent_progress_mode'        => 'tasks_weighted',
            'require_approval_for_client' => '1',
        ];
        foreach ($defaults as $k => $v) {
            $exists = $this->db->table('tm_settings')->where('tenant_id', $tenantId)->where('setting_key', $k)->get()->getRowArray();
            if (! $exists) {
                $this->db->table('tm_settings')->insert([
                    'tenant_id'     => $tenantId,
                    'setting_key'   => $k,
                    'setting_value' => $v,
                    'updated_at'    => $now,
                ]);
            }
        }

        // 8. Sample Templates
        $tplExists = $this->db->table('tm_task_templates')->where('tenant_id', $tenantId)->countAllResults();
        if ($tplExists === 0) {
            $templates = [
                [
                    'name'        => 'Client Onboarding & CRM Rollout',
                    'category'    => 'Client Delivery',
                    'scope'       => 'project',
                    'description' => 'Standard 5-stage client onboarding workflow from discovery to go-live.',
                    'items'       => [
                        ['title' => 'Requirement Analysis & Kickoff', 'priority' => 'High', 'hours' => 6, 'start' => 0, 'due' => 2],
                        ['title' => 'UI/UX & Workspace Configuration', 'priority' => 'Medium', 'hours' => 10, 'start' => 2, 'due' => 5],
                        ['title' => 'Data Migration & Validation', 'priority' => 'High', 'hours' => 8, 'start' => 5, 'due' => 8],
                        ['title' => 'UAT Testing & Sign-off', 'priority' => 'Critical', 'hours' => 6, 'start' => 8, 'due' => 10],
                    ],
                ],
                [
                    'name'        => 'Client Follow-up Cadence',
                    'category'    => 'Sales Operations',
                    'scope'       => 'task_bundle',
                    'description' => 'Structured post-demo follow-up checklist.',
                    'items'       => [
                        ['title' => 'Send Commercial Proposal & Deck', 'priority' => 'High', 'hours' => 2, 'start' => 0, 'due' => 1],
                        ['title' => 'Schedule Technical Q&A Review', 'priority' => 'Medium', 'hours' => 1.5, 'start' => 2, 'due' => 3],
                    ],
                ],
            ];
            foreach ($templates as $tpl) {
                $this->db->table('tm_task_templates')->insert([
                    'tenant_id'   => $tenantId,
                    'name'        => $tpl['name'],
                    'category'    => $tpl['category'],
                    'scope'       => $tpl['scope'],
                    'description' => $tpl['description'],
                    'is_active'   => 1,
                    'created_by'  => $firstUserId,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
                $tplId = (int) $this->db->insertID();
                foreach ($tpl['items'] as $idx => $item) {
                    $this->db->table('tm_template_items')->insert([
                        'tenant_id'         => $tenantId,
                        'template_id'       => $tplId,
                        'title'             => $item['title'],
                        'task_type'         => 'Project Task',
                        'priority'          => $item['priority'],
                        'estimated_hours'   => $item['hours'],
                        'start_offset_days' => $item['start'],
                        'due_offset_days'   => $item['due'],
                        'checklist_json'    => json_encode(['Verify requirements', 'Log completion notes']),
                        'sort_order'        => $idx + 1,
                    ]);
                }
            }
        }

        // 9. Sample Automation Rule
        $autoExists = $this->db->table('tm_automation_rules')->where('tenant_id', $tenantId)->countAllResults();
        if ($autoExists === 0) {
            $this->db->table('tm_automation_rules')->insert([
                'tenant_id'       => $tenantId,
                'name'            => 'Notify manager on Critical overdue tasks',
                'trigger_event'   => 'task_overdue',
                'conditions_json' => json_encode(['priority' => 'Critical']),
                'actions_json'    => json_encode(['notify_manager' => true]),
                'is_active'       => 1,
                'created_by'      => $firstUserId,
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
        }

        // 10. Sample Projects, Milestones, and Tasks (if none exist)
        $projExists = $this->db->table('tm_projects')->where('tenant_id', $tenantId)->countAllResults();
        if ($projExists === 0 && $firstUserId !== null) {
            // Seed sequence counters cleanly
            foreach (['PRJ' => 2, 'MLS' => 3, 'TSK' => 4] as $key => $val) {
                $this->db->table('tm_sequences')->insert([
                    'tenant_id'   => $tenantId,
                    'seq_key'     => $key,
                    'last_number' => $val,
                    'updated_at'  => $now,
                ]);
            }

            $this->db->table('tm_projects')->insert([
                'tenant_id'         => $tenantId,
                'project_code'      => 'PRJ-00001',
                'name'              => 'Apex Infrastructure ERP Implementation',
                'description'       => 'Full enterprise ERP & CRM integration rollout for Apex Infrastructure.',
                'project_type'      => 'Client',
                'customer_name'     => 'Apex Infrastructure Pvt Ltd',
                'company_id'        => $companyId,
                'branch_id'         => $firstBranchId,
                'department_id'     => $deptIds['ENG'],
                'manager_id'        => $firstUserId,
                'start_date'        => date('Y-m-d', strtotime('-7 days')),
                'expected_end_date' => date('Y-m-d', strtotime('+21 days')),
                'estimated_hours'   => 120.00,
                'budget'            => 450000.00,
                'priority'          => 'High',
                'status'            => 'Active',
                'progress_percent'  => 33,
                'billing_type'      => 'Milestone Based',
                'created_by'        => $firstUserId,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            $prj1 = (int) $this->db->insertID();

            $this->db->table('tm_projects')->insert([
                'tenant_id'         => $tenantId,
                'project_code'      => 'PRJ-00002',
                'name'              => 'Q4 Internal Security & Audit Readiness',
                'description'       => 'Internal compliance checks, backup drills, and RBAC hardening.',
                'project_type'      => 'Internal',
                'company_id'        => $companyId,
                'branch_id'         => $firstBranchId,
                'department_id'     => $deptIds['OPS'],
                'manager_id'        => $firstUserId,
                'start_date'        => $today,
                'expected_end_date' => date('Y-m-d', strtotime('+14 days')),
                'estimated_hours'   => 40.00,
                'budget'            => 0.00,
                'priority'          => 'Medium',
                'status'            => 'Active',
                'progress_percent'  => 0,
                'billing_type'      => 'Non-Billable',
                'created_by'        => $firstUserId,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);

            foreach (array_unique([$firstUserId, $secondUserId]) as $uid) {
                $this->db->table('tm_project_members')->insert([
                    'tenant_id'  => $tenantId,
                    'project_id' => $prj1,
                    'user_id'    => $uid,
                    'role'       => $uid === $firstUserId ? 'Project Manager' : 'Lead Implementer',
                    'created_at' => $now,
                ]);
            }

            $this->db->table('tm_milestones')->insert([
                'tenant_id'        => $tenantId,
                'milestone_code'   => 'MLS-00001',
                'project_id'       => $prj1,
                'name'             => 'Requirement Analysis & Architecture',
                'owner_id'         => $firstUserId,
                'start_date'       => date('Y-m-d', strtotime('-7 days')),
                'due_date'         => $today,
                'estimated_hours'  => 24.00,
                'weight'           => 1.00,
                'progress_percent' => 100,
                'status'           => 'Completed',
                'completion_date'  => $today,
                'sort_order'       => 1,
                'created_by'       => $firstUserId,
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
            $mls1 = (int) $this->db->insertID();

            $this->db->table('tm_milestones')->insert([
                'tenant_id'        => $tenantId,
                'milestone_code'   => 'MLS-00002',
                'project_id'       => $prj1,
                'name'             => 'Backend & CRM Integration',
                'owner_id'         => $secondUserId,
                'start_date'       => $today,
                'due_date'         => date('Y-m-d', strtotime('+10 days')),
                'estimated_hours'  => 48.00,
                'weight'           => 2.00,
                'progress_percent' => 0,
                'status'           => 'In Progress',
                'depends_on_id'    => $mls1,
                'sort_order'       => 2,
                'created_by'       => $firstUserId,
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);
            $mls2 = (int) $this->db->insertID();

            $sampleTasks = [
                [
                    'code'        => 'TSK-00001',
                    'title'       => 'Sign-off System Architecture Specification',
                    'type'        => 'Milestone Task',
                    'project_id'  => $prj1,
                    'milestone_id'=> $mls1,
                    'assignee'    => $firstUserId,
                    'priority'    => 'High',
                    'status'      => 'Completed',
                    'progress'    => 100,
                    'start'       => date('Y-m-d', strtotime('-6 days')),
                    'due'         => date('Y-m-d', strtotime('-1 day')),
                    'hours'       => 8.0,
                    'actual'      => 7.5,
                    'completed_at'=> $now,
                ],
                [
                    'code'        => 'TSK-00002',
                    'title'       => 'Configure Lead & Deal Pipeline Webhook Sync',
                    'type'        => 'Milestone Task',
                    'project_id'  => $prj1,
                    'milestone_id'=> $mls2,
                    'assignee'    => $secondUserId,
                    'priority'    => 'Critical',
                    'status'      => 'In Progress',
                    'progress'    => 45,
                    'start'       => $today,
                    'due'         => date('Y-m-d', strtotime('+3 days')),
                    'hours'       => 12.0,
                    'actual'      => 5.0,
                    'completed_at'=> null,
                ],
                [
                    'code'        => 'TSK-00003',
                    'title'       => 'Prepare Client Training Deck',
                    'type'        => 'Project Task',
                    'project_id'  => $prj1,
                    'milestone_id'=> null,
                    'assignee'    => $firstUserId,
                    'priority'    => 'Medium',
                    'status'      => 'Assigned',
                    'progress'    => 0,
                    'start'       => $today,
                    'due'         => date('Y-m-d', strtotime('+5 days')),
                    'hours'       => 4.0,
                    'actual'      => 0.0,
                    'completed_at'=> null,
                ],
                [
                    'code'        => 'TSK-00004',
                    'title'       => 'Monthly CRM Hygiene & Inactive User Review',
                    'type'        => 'Independent Task',
                    'project_id'  => null,
                    'milestone_id'=> null,
                    'assignee'    => $firstUserId,
                    'priority'    => 'Low',
                    'status'      => 'Acknowledged',
                    'progress'    => 15,
                    'start'       => $today,
                    'due'         => $today,
                    'hours'       => 2.0,
                    'actual'      => 0.0,
                    'completed_at'=> null,
                ],
            ];

            foreach ($sampleTasks as $st) {
                $this->db->table('tm_tasks')->insert([
                    'tenant_id'           => $tenantId,
                    'task_code'           => $st['code'],
                    'title'               => $st['title'],
                    'task_type'           => $st['type'],
                    'company_id'          => $companyId,
                    'branch_id'           => $firstBranchId,
                    'department_id'       => $deptIds['ENG'],
                    'project_id'          => $st['project_id'],
                    'milestone_id'        => $st['milestone_id'],
                    'primary_assignee_id' => $st['assignee'],
                    'owner_id'            => $firstUserId,
                    'assigned_by'         => $firstUserId,
                    'reviewer_id'         => $firstUserId,
                    'priority'            => $st['priority'],
                    'status'              => $st['status'],
                    'schedule_state'      => 'Immediate',
                    'planned_start_date'  => $st['start'],
                    'planned_start_time'  => '09:30',
                    'due_date'            => $st['due'],
                    'due_time'            => '18:00',
                    'estimated_hours'     => $st['hours'],
                    'actual_hours'        => $st['actual'],
                    'progress_percent'    => $st['progress'],
                    'completed_at'        => $st['completed_at'],
                    'created_by'          => $firstUserId,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ]);
                $tid = (int) $this->db->insertID();
                $this->db->table('tm_task_assignees')->insert([
                    'tenant_id'   => $tenantId,
                    'task_id'     => $tid,
                    'user_id'     => $st['assignee'],
                    'role'        => 'Primary',
                    'assigned_by' => $firstUserId,
                    'created_at'  => $now,
                ]);
                $this->db->table('tm_task_checklists')->insert([
                    'tenant_id'    => $tenantId,
                    'task_id'      => $tid,
                    'title'        => 'Initial kickoff verification',
                    'is_completed' => $st['status'] === 'Completed' ? 1 : 0,
                    'sort_order'   => 1,
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
            }
        }
    }
}
