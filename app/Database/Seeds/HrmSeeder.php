<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class HrmSeeder extends Seeder
{
    public function run(): void
    {
        $now      = date('Y-m-d H:i:s');
        $today    = date('Y-m-d');
        $year     = (int) date('Y');
        $tenantId = 1;

        $company = $this->db->table('tm_companies')->where('tenant_id', $tenantId)->get()->getRowArray();
        $companyId = $company ? (int) $company['id'] : null;
        $branch = $this->db->table('tm_branches')->where('tenant_id', $tenantId)->get()->getRowArray();
        $branchId = $branch ? (int) $branch['id'] : null;
        $depts = $this->db->table('tm_departments')->where('tenant_id', $tenantId)->get()->getResultArray();
        $firstDeptId = ! empty($depts) ? (int) $depts[0]['id'] : null;

        // 1. Designations
        $designations = [
            ['code' => 'MGR-ENG', 'name' => 'Engineering Manager', 'level_grade' => 'L4'],
            ['code' => 'DEV-SR',  'name' => 'Senior Software Engineer', 'level_grade' => 'L3'],
            ['code' => 'MGR-SLS', 'name' => 'Sales Manager', 'level_grade' => 'L4'],
            ['code' => 'EXEC-SL', 'name' => 'Sales Executive', 'level_grade' => 'L2'],
            ['code' => 'HR-SPEC', 'name' => 'HR Executive', 'level_grade' => 'L3'],
            ['code' => 'FIN-CTL', 'name' => 'Finance Controller', 'level_grade' => 'L4'],
        ];
        $desigIds = [];
        foreach ($designations as $d) {
            $row = $this->db->table('hr_designations')->where('tenant_id', $tenantId)->where('code', $d['code'])->get()->getRowArray();
            if (! $row) {
                $this->db->table('hr_designations')->insert(array_merge($d, [
                    'tenant_id'     => $tenantId,
                    'department_id' => $firstDeptId,
                    'status'        => 'Active',
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]));
                $desigIds[$d['code']] = (int) $this->db->insertID();
            } else {
                $desigIds[$d['code']] = (int) $row['id'];
            }
        }

        // 2. Employment Types
        $empTypes = [
            ['code' => 'FT',   'name' => 'Full-Time', 'description' => 'Permanent full-time employment'],
            ['code' => 'CONT', 'name' => 'Contract',  'description' => 'Fixed-term contract engagement'],
            ['code' => 'INT',  'name' => 'Intern',    'description' => 'Training / Internship'],
            ['code' => 'PT',   'name' => 'Part-Time', 'description' => 'Part-time engagement'],
        ];
        $empTypeIds = [];
        foreach ($empTypes as $et) {
            $row = $this->db->table('hr_employment_types')->where('tenant_id', $tenantId)->where('code', $et['code'])->get()->getRowArray();
            if (! $row) {
                $this->db->table('hr_employment_types')->insert(array_merge($et, [
                    'tenant_id'  => $tenantId,
                    'status'     => 'Active',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
                $empTypeIds[$et['code']] = (int) $this->db->insertID();
            } else {
                $empTypeIds[$et['code']] = (int) $row['id'];
            }
        }

        // 3. Shifts
        $shifts = [
            ['code' => 'GEN',   'name' => 'General Shift (09:30 - 18:30)', 'shift_type' => 'General',  'start_time' => '09:30', 'end_time' => '18:30', 'break_minutes' => 60, 'min_full_day_hours' => 8.00, 'min_half_day_hours' => 4.00, 'grace_minutes' => 15, 'is_overnight' => 0, 'is_flexible' => 0],
            ['code' => 'MORN',  'name' => 'Morning Shift (07:00 - 16:00)', 'shift_type' => 'Morning',  'start_time' => '07:00', 'end_time' => '16:00', 'break_minutes' => 45, 'min_full_day_hours' => 8.00, 'min_half_day_hours' => 4.00, 'grace_minutes' => 15, 'is_overnight' => 0, 'is_flexible' => 0],
            ['code' => 'NIGHT', 'name' => 'Night Shift (21:00 - 06:00)',   'shift_type' => 'Night',    'start_time' => '21:00', 'end_time' => '06:00', 'break_minutes' => 60, 'min_full_day_hours' => 8.00, 'min_half_day_hours' => 4.00, 'grace_minutes' => 15, 'is_overnight' => 1, 'is_flexible' => 0],
            ['code' => 'FLEX',  'name' => 'Flexible Hybrid Shift',         'shift_type' => 'Flexible', 'start_time' => '10:00', 'end_time' => '19:00', 'break_minutes' => 60, 'min_full_day_hours' => 8.00, 'min_half_day_hours' => 4.00, 'grace_minutes' => 60, 'is_overnight' => 0, 'is_flexible' => 1],
        ];
        $shiftIds = [];
        foreach ($shifts as $s) {
            $row = $this->db->table('hr_shifts')->where('tenant_id', $tenantId)->where('code', $s['code'])->get()->getRowArray();
            if (! $row) {
                $this->db->table('hr_shifts')->insert(array_merge($s, [
                    'tenant_id' => $tenantId, 'status' => 'Active', 'created_at' => $now, 'updated_at' => $now,
                ]));
                $shiftIds[$s['code']] = (int) $this->db->insertID();
            } else {
                $shiftIds[$s['code']] = (int) $row['id'];
            }
        }

        // 4. Weekly Off & Attendance Policies
        $woRow = $this->db->table('hr_weekly_off_policies')->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $woRow) {
            $this->db->table('hr_weekly_off_policies')->insert([
                'tenant_id'     => $tenantId,
                'name'          => 'Sunday Weekly Off',
                'off_days_json' => json_encode([0]),
                'status'        => 'Active',
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $woId = (int) $this->db->insertID();
        } else {
            $woId = (int) $woRow['id'];
        }

        $apRow = $this->db->table('hr_attendance_policies')->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $apRow) {
            $this->db->table('hr_attendance_policies')->insert([
                'tenant_id'    => $tenantId,
                'name'         => 'Standard Office & Remote Policy',
                'status'       => 'Active',
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $apId = (int) $this->db->insertID();
        } else {
            $apId = (int) $apRow['id'];
        }

        // 5. Holiday Group & Holidays
        $hgRow = $this->db->table('hr_holiday_groups')->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $hgRow) {
            $this->db->table('hr_holiday_groups')->insert([
                'tenant_id'  => $tenantId,
                'company_id' => $companyId,
                'branch_id'  => $branchId,
                'name'       => 'India Corporate Holidays',
                'status'     => 'Active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $hgId = (int) $this->db->insertID();
        } else {
            $hgId = (int) $hgRow['id'];
        }

        $holidays = [
            ['name' => 'Republic Day',     'date' => "{$year}-01-26", 'type' => 'National', 'opt' => 0],
            ['name' => 'May Day',          'date' => "{$year}-05-01", 'type' => 'Regional', 'opt' => 0],
            ['name' => 'Independence Day', 'date' => "{$year}-08-15", 'type' => 'National', 'opt' => 0],
            ['name' => 'Gandhi Jayanti',   'date' => "{$year}-10-02", 'type' => 'National', 'opt' => 0],
            ['name' => 'Christmas Day',    'date' => "{$year}-12-25", 'type' => 'Festival', 'opt' => 0],
        ];
        foreach ($holidays as $h) {
            $exists = $this->db->table('hr_holidays')->where('tenant_id', $tenantId)->where('holiday_date', $h['date'])->get()->getRowArray();
            if (! $exists) {
                $this->db->table('hr_holidays')->insert([
                    'tenant_id'        => $tenantId,
                    'company_id'       => $companyId,
                    'branch_id'        => $branchId,
                    'holiday_group_id' => $hgId,
                    'name'             => $h['name'],
                    'holiday_date'     => $h['date'],
                    'holiday_type'     => $h['type'],
                    'is_optional'      => $h['opt'],
                    'status'           => 'Active',
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ]);
            }
        }

        // 6. Leave Types & Leave Policy
        $leaveTypes = [
            ['code' => 'CL',  'name' => 'Casual Leave',      'is_paid' => 1, 'annual' => 12, 'monthly' => 1.0,  'cf' => 0,  'max' => 12, 'prob' => 1],
            ['code' => 'SL',  'name' => 'Sick Leave',        'is_paid' => 1, 'annual' => 6,  'monthly' => 0.5,  'cf' => 0,  'max' => 6,  'prob' => 1],
            ['code' => 'EL',  'name' => 'Earned Leave',      'is_paid' => 1, 'annual' => 15, 'monthly' => 1.25, 'cf' => 15, 'max' => 30, 'prob' => 0],
            ['code' => 'UL',  'name' => 'Loss of Pay (Unpaid)','is_paid'=> 0,'annual' => 365,'monthly' => 0,    'cf' => 0,  'max' => 365,'prob' => 1],
            ['code' => 'CO',  'name' => 'Compensatory Off',  'is_paid' => 1, 'annual' => 0,  'monthly' => 0,    'cf' => 0,  'max' => 10, 'prob' => 1],
        ];
        $ltIds = [];
        foreach ($leaveTypes as $lt) {
            $row = $this->db->table('hr_leave_types')->where('tenant_id', $tenantId)->where('code', $lt['code'])->get()->getRowArray();
            if (! $row) {
                $this->db->table('hr_leave_types')->insert([
                    'tenant_id'           => $tenantId,
                    'code'                => $lt['code'],
                    'name'                => $lt['name'],
                    'is_paid'             => $lt['is_paid'],
                    'annual_allocation'   => $lt['annual'],
                    'monthly_accrual'     => $lt['monthly'],
                    'carry_forward_limit' => $lt['cf'],
                    'max_accumulation'    => $lt['max'],
                    'probation_eligible'  => $lt['prob'],
                    'status'              => 'Active',
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ]);
                $ltIds[$lt['code']] = (int) $this->db->insertID();
            } else {
                $ltIds[$lt['code']] = (int) $row['id'];
            }
        }

        if ($this->db->table('hr_leave_policies')->where('tenant_id', $tenantId)->countAllResults() === 0) {
            $this->db->table('hr_leave_policies')->insert([
                'tenant_id'           => $tenantId,
                'name'                => 'Standard Annual Leave Policy',
                'year_type'           => 'Calendar',
                'prorate_on_joining'  => 1,
                'exclude_holidays'    => 1,
                'exclude_weekly_offs' => 1,
                'status'              => 'Active',
                'created_at'          => $now,
            ]);
            $polId = (int) $this->db->insertID();
            foreach (['CL' => 12, 'SL' => 6, 'EL' => 15] as $code => $days) {
                $this->db->table('hr_leave_policy_rules')->insert([
                    'tenant_id'     => $tenantId,
                    'policy_id'     => $polId,
                    'leave_type_id' => $ltIds[$code],
                    'annual_days'   => $days,
                    'monthly_days'  => round($days / 12, 2),
                ]);
            }
        }

        // 7. Configurable Salary Components & Templates (no hardcoded rates - stored as editable DB configs)
        $components = [
            ['code' => 'BASIC',   'name' => 'Basic Salary',             'category' => 'Earning',      'calc_type' => 'Fixed',      'default_value' => 25000, 'percentage_of' => null,   'wage_ceiling' => null,  'is_taxable' => 1, 'is_statutory' => 0, 'prorate_by_days' => 1, 'sort_order' => 1],
            ['code' => 'HRA',     'name' => 'House Rent Allowance',     'category' => 'Earning',      'calc_type' => 'Percentage', 'default_value' => 40,    'percentage_of' => 'BASIC','wage_ceiling' => null,  'is_taxable' => 1, 'is_statutory' => 0, 'prorate_by_days' => 1, 'sort_order' => 2],
            ['code' => 'SPECIAL', 'name' => 'Special Allowance',        'category' => 'Earning',      'calc_type' => 'Fixed',      'default_value' => 10000, 'percentage_of' => null,   'wage_ceiling' => null,  'is_taxable' => 1, 'is_statutory' => 0, 'prorate_by_days' => 1, 'sort_order' => 3],
            ['code' => 'CONV',    'name' => 'Conveyance Allowance',     'category' => 'Earning',      'calc_type' => 'Fixed',      'default_value' => 2000,  'percentage_of' => null,   'wage_ceiling' => null,  'is_taxable' => 1, 'is_statutory' => 0, 'prorate_by_days' => 1, 'sort_order' => 4],
            ['code' => 'PF_EMP',  'name' => 'Employee Provident Fund',  'category' => 'Deduction',    'calc_type' => 'Percentage', 'default_value' => 12,    'percentage_of' => 'BASIC','wage_ceiling' => 15000, 'is_taxable' => 0, 'is_statutory' => 1, 'prorate_by_days' => 0, 'sort_order' => 11],
            ['code' => 'PT',      'name' => 'Professional Tax',         'category' => 'Deduction',    'calc_type' => 'Fixed',      'default_value' => 200,   'percentage_of' => null,   'wage_ceiling' => null,  'is_taxable' => 0, 'is_statutory' => 1, 'prorate_by_days' => 0, 'sort_order' => 12],
            ['code' => 'PF_ER',   'name' => 'Employer PF Contribution', 'category' => 'Employer',     'calc_type' => 'Percentage', 'default_value' => 12,    'percentage_of' => 'BASIC','wage_ceiling' => 15000, 'is_taxable' => 0, 'is_statutory' => 1, 'prorate_by_days' => 0, 'sort_order' => 21],
        ];
        $compIds = [];
        foreach ($components as $c) {
            $row = $this->db->table('hr_salary_components')->where('tenant_id', $tenantId)->where('code', $c['code'])->get()->getRowArray();
            if (! $row) {
                $this->db->table('hr_salary_components')->insert(array_merge($c, [
                    'tenant_id' => $tenantId, 'effective_from' => "{$year}-01-01", 'status' => 'Active', 'created_at' => $now, 'updated_at' => $now,
                ]));
                $compIds[$c['code']] = (int) $this->db->insertID();
            } else {
                $compIds[$c['code']] = (int) $row['id'];
            }
        }

        $tplRow = $this->db->table('hr_salary_templates')->where('tenant_id', $tenantId)->get()->getRowArray();
        if (! $tplRow) {
            $this->db->table('hr_salary_templates')->insert([
                'tenant_id'      => $tenantId,
                'name'           => 'Standard Executive CTC (47K Gross)',
                'description'    => 'Editable monthly gross template with configurable Basic, HRA, Special Allowance & PF',
                'monthly_gross'  => 47000.00,
                'annual_ctc'     => 585600.00,
                'effective_from' => "{$year}-01-01",
                'status'         => 'Active',
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
            $tplId = (int) $this->db->insertID();
            $tplItems = ['BASIC' => 25000, 'HRA' => 10000, 'SPECIAL' => 10000, 'CONV' => 2000, 'PF_EMP' => 1800, 'PT' => 200, 'PF_ER' => 1800];
            foreach ($tplItems as $code => $amt) {
                $this->db->table('hr_salary_template_items')->insert([
                    'tenant_id'    => $tenantId,
                    'template_id'  => $tplId,
                    'component_id' => $compIds[$code],
                    'amount'       => $amt,
                ]);
            }
        } else {
            $tplId = (int) $tplRow['id'];
        }

        // 8. Onboarding Template
        if ($this->db->table('hr_onboarding_templates')->where('tenant_id', $tenantId)->countAllResults() === 0) {
            $this->db->table('hr_onboarding_templates')->insert([
                'tenant_id'   => $tenantId,
                'name'        => 'Standard Corporate Onboarding',
                'description' => 'Default onboarding checklist integrated with CRM Task Manager',
                'status'      => 'Active',
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
            $obTplId = (int) $this->db->insertID();
            $obTasks = [
                ['title' => 'Verify KYC & Educational Documents', 'role' => 'HR', 'offset' => 1, 'att' => 1],
                ['title' => 'Configure Shift, Attendance & Leave Balance', 'role' => 'HR', 'offset' => 2, 'att' => 0],
                ['title' => 'Provision CRM Workspace & Project Access', 'role' => 'IT / Admin', 'offset' => 2, 'att' => 0],
                ['title' => '30-Day Manager Alignment Check-in', 'role' => 'Manager', 'offset' => 7, 'att' => 0],
            ];
            foreach ($obTasks as $i => $t) {
                $this->db->table('hr_onboarding_template_tasks')->insert([
                    'tenant_id'           => $tenantId,
                    'template_id'         => $obTplId,
                    'title'               => $t['title'],
                    'assigned_role'       => $t['role'],
                    'due_offset_days'     => $t['offset'],
                    'is_mandatory'        => 1,
                    'requires_attachment' => $t['att'],
                    'sort_order'          => $i + 1,
                ]);
            }
        }

        // 9. HR Settings
        $settings = [
            'employee_id_prefix'     => 'GLX-EMP',
            'leave_year_type'        => 'Calendar',
            'payroll_day'            => '1',
            'payroll_prorate_basis'  => 'calendar_days',
            'payslip_company_name'   => 'Glopixcel Technologies Pvt Ltd',
            'payslip_company_address'=> 'Chennai & Coimbatore Operations Center, Tamil Nadu, India',
            'payroll_currency'       => 'INR',
            'biometric_adapter'      => 'manual_or_import',
        ];
        foreach ($settings as $k => $v) {
            $exists = $this->db->table('hr_settings')->where('tenant_id', $tenantId)->where('setting_key', $k)->get()->getRowArray();
            if (! $exists) {
                $this->db->table('hr_settings')->insert([
                    'tenant_id'     => $tenantId,
                    'setting_key'   => $k,
                    'setting_value' => $v,
                    'updated_at'    => $now,
                ]);
            }
        }

        // 10. Link Existing Users as Employees (preventing duplicates)
        $users = $this->db->table('users')->orderBy('id', 'ASC')->get()->getResultArray();
        $firstEmpId = null;
        foreach ($users as $idx => $u) {
            $uid = (int) $u['id'];
            $tId = (int) ($u['tenant_id'] ?? $tenantId);
            $emp = $this->db->table('hr_employees')->where('user_id', $uid)->get()->getRowArray();
            if (! $emp) {
                $name = trim((string) ($u['full_name'] ?: $u['username']));
                $parts = preg_split('/\s+/', $name, 2) ?: [$name, ''];
                $empCode = sprintf('GLX-EMP-%04d', $idx + 1);
                $this->db->table('hr_employees')->insert([
                    'tenant_id'            => $tId,
                    'user_id'              => $uid,
                    'employee_code'        => $empCode,
                    'first_name'           => $parts[0],
                    'last_name'            => $parts[1] ?? '',
                    'full_name'            => $name,
                    'phone_number'         => $u['phone_number'] ?: '987650000' . ($idx + 1),
                    'official_email'       => $u['username'] . '@glopixcel.local',
                    'company_id'           => $companyId,
                    'branch_id'            => $branchId,
                    'department_id'        => $firstDeptId,
                    'designation_id'       => $idx === 0 ? $desigIds['MGR-ENG'] : $desigIds['EXEC-SL'],
                    'employment_type_id'   => $empTypeIds['FT'],
                    'reporting_manager_id' => $idx === 0 ? null : $firstEmpId,
                    'shift_id'             => $shiftIds['GEN'],
                    'weekly_off_policy_id' => $woId,
                    'attendance_policy_id' => $apId,
                    'holiday_group_id'     => $hgId,
                    'date_of_joining'      => date('Y-01-15'),
                    'probation_months'     => 6,
                    'probation_end_date'   => date('Y-07-15'),
                    'work_location'        => 'Chennai HQ',
                    'work_mode'            => 'Office',
                    'status'               => 'Active',
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);
                $empId = (int) $this->db->insertID();
                $firstEmpId ??= $empId;

                // Seed initial leave balances for current year
                foreach (['CL' => 12.00, 'SL' => 6.00, 'EL' => 15.00] as $code => $bal) {
                    $this->db->table('hr_leave_balances')->insert([
                        'tenant_id'     => $tId,
                        'employee_id'   => $empId,
                        'leave_type_id' => $ltIds[$code],
                        'leave_year'    => $year,
                        'allocated'     => $bal,
                        'balance'       => $bal,
                        'updated_at'    => $now,
                    ]);
                }

                // Seed current salary assignment
                $this->db->table('hr_employee_salaries')->insert([
                    'tenant_id'        => $tId,
                    'employee_id'      => $empId,
                    'template_id'      => $tplId,
                    'effective_from'   => "{$year}-01-01",
                    'monthly_gross'    => 47000.00,
                    'total_deductions' => 2000.00,
                    'employer_contrib' => 1800.00,
                    'net_salary'       => 45000.00,
                    'annual_ctc'       => 585600.00,
                    'revision_reason'  => 'Initial onboarding compensation',
                    'is_current'       => 1,
                    'created_at'       => $now,
                ]);
                $salId = (int) $this->db->insertID();
                foreach (['BASIC' => ['Basic Salary', 'Earning', 25000], 'HRA' => ['House Rent Allowance', 'Earning', 10000], 'SPECIAL' => ['Special Allowance', 'Earning', 10000], 'CONV' => ['Conveyance Allowance', 'Earning', 2000], 'PF_EMP' => ['Employee Provident Fund', 'Deduction', 1800], 'PT' => ['Professional Tax', 'Deduction', 200], 'PF_ER' => ['Employer PF Contribution', 'Employer', 1800]] as $code => $meta) {
                    $this->db->table('hr_employee_salary_items')->insert([
                        'tenant_id'          => $tId,
                        'employee_salary_id' => $salId,
                        'component_id'       => $compIds[$code],
                        'component_code'     => $code,
                        'component_name'     => $meta[0],
                        'category'           => $meta[1],
                        'amount'             => $meta[2],
                    ]);
                }
            } else {
                $firstEmpId ??= (int) $emp['id'];
            }
        }

        // Sync GLX-EMP sequence counter so next auto-generated code never collides
        $empCount = (int) $this->db->table('hr_employees')->where('tenant_id', $tenantId)->countAllResults();
        $seqRow = $this->db->table('tm_sequences')->where('tenant_id', $tenantId)->where('seq_key', 'GLX-EMP')->get()->getRowArray();
        if (! $seqRow) {
            $this->db->table('tm_sequences')->insert(['tenant_id' => $tenantId, 'seq_key' => 'GLX-EMP', 'last_number' => $empCount, 'updated_at' => $now]);
        } elseif ((int) $seqRow['last_number'] < $empCount) {
            $this->db->table('tm_sequences')->where('id', (int) $seqRow['id'])->update(['last_number' => $empCount, 'updated_at' => $now]);
        }
    }
}
