<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateHrmAttendanceLeavePayrollTables extends Migration
{
    private function tableAttributes(): array
    {
        if ($this->db->getPlatform() === 'MySQLi') {
            return [
                'ENGINE'  => 'InnoDB',
                'CHARSET' => 'utf8mb4',
                'COLLATE' => 'utf8mb4_unicode_ci',
            ];
        }

        return [];
    }

    public function up(): void
    {
        $attrs = $this->tableAttributes();

        // 1. Shift Assignments
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'      => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'department_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'shift_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'effective_from' => ['type' => 'DATE'],
            'effective_to'   => ['type' => 'DATE', 'null' => true],
            'created_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('shift_id', 'hr_shifts', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_shift_assignments', true, $attrs);

        // 2. Daily Attendance & Punch Logs & Regularization
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'attendance_date'  => ['type' => 'DATE'],
            'shift_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'check_in_at'      => ['type' => 'DATETIME', 'null' => true],
            'check_out_at'     => ['type' => 'DATETIME', 'null' => true],
            'break_minutes'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'gross_minutes'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'net_minutes'      => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'late_minutes'     => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'early_exit_mins'  => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'overtime_minutes' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'status_code'      => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'P'],
            'source'           => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Web'],
            'work_mode'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Office'],
            'is_finalized'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'notes'            => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['employee_id', 'attendance_date']);
        $this->forge->addKey(['tenant_id', 'attendance_date', 'status_code']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_attendance', true, $attrs);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'attendance_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'employee_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'punch_type'    => ['type' => 'VARCHAR', 'constraint' => 20],
            'punch_at'      => ['type' => 'DATETIME'],
            'source'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Web'],
            'ip_address'    => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'notes'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_attendance_logs', true, $attrs);

        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'            => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'attendance_date'      => ['type' => 'DATE'],
            'request_type'         => ['type' => 'VARCHAR', 'constraint' => 40],
            'requested_check_in'   => ['type' => 'DATETIME', 'null' => true],
            'requested_check_out'  => ['type' => 'DATETIME', 'null' => true],
            'requested_shift_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'original_snapshot_json'=> ['type' => 'TEXT', 'null' => true],
            'reason'               => ['type' => 'TEXT'],
            'status'               => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'reviewed_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'review_notes'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'reviewed_at'          => ['type' => 'DATETIME', 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_attendance_requests', true, $attrs);

        // 3. Leave Types, Policies, Balances, Transactions, Requests, Comp Off
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'code'                => ['type' => 'VARCHAR', 'constraint' => 20],
            'name'                => ['type' => 'VARCHAR', 'constraint' => 100],
            'is_paid'             => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'annual_allocation'   => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 12.00],
            'monthly_accrual'     => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 1.00],
            'carry_forward_limit' => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0.00],
            'max_accumulation'    => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 30.00],
            'encashable'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'half_day_allowed'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'requires_document'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'probation_eligible'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'min_days'            => ['type' => 'DECIMAL', 'constraint' => '4,2', 'default' => 0.50],
            'max_days'            => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 30.00],
            'status'              => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->createTable('hr_leave_types', true, $attrs);

        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'name'                => ['type' => 'VARCHAR', 'constraint' => 140],
            'year_type'           => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Calendar'],
            'prorate_on_joining'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'exclude_holidays'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'exclude_weekly_offs' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'sandwich_rule'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'allow_negative'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'require_hr_approval' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'status'              => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_leave_policies', true, $attrs);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'policy_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'leave_type_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'annual_days'   => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 12.00],
            'monthly_days'  => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 1.00],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('policy_id', 'hr_leave_policies', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('leave_type_id', 'hr_leave_types', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_leave_policy_rules', true, $attrs);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'leave_type_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'leave_year'    => ['type' => 'INT', 'constraint' => 11],
            'allocated'     => ['type' => 'DECIMAL', 'constraint' => '7,2', 'default' => 0.00],
            'accrued'       => ['type' => 'DECIMAL', 'constraint' => '7,2', 'default' => 0.00],
            'carry_forward' => ['type' => 'DECIMAL', 'constraint' => '7,2', 'default' => 0.00],
            'used'          => ['type' => 'DECIMAL', 'constraint' => '7,2', 'default' => 0.00],
            'adjusted'      => ['type' => 'DECIMAL', 'constraint' => '7,2', 'default' => 0.00],
            'balance'       => ['type' => 'DECIMAL', 'constraint' => '7,2', 'default' => 0.00],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['employee_id', 'leave_type_id', 'leave_year']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('leave_type_id', 'hr_leave_types', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_leave_balances', true, $attrs);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'leave_type_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'leave_year'    => ['type' => 'INT', 'constraint' => 11],
            'txn_type'      => ['type' => 'VARCHAR', 'constraint' => 30],
            'days'          => ['type' => 'DECIMAL', 'constraint' => '7,2'],
            'balance_after' => ['type' => 'DECIMAL', 'constraint' => '7,2'],
            'reference_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'dedupe_key'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'remarks'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_by'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('dedupe_key');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_leave_transactions', true, $attrs);

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'leave_type_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'start_date'       => ['type' => 'DATE'],
            'end_date'         => ['type' => 'DATE'],
            'day_portion'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Full Day'],
            'total_days'       => ['type' => 'DECIMAL', 'constraint' => '5,2'],
            'reason'           => ['type' => 'TEXT'],
            'contact_info'     => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'attachment_path'  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'manager_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approval_notes'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'decided_at'       => ['type' => 'DATETIME', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'employee_id', 'status']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('leave_type_id', 'hr_leave_types', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_leave_requests', true, $attrs);

        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'worked_date'  => ['type' => 'DATE'],
            'days_earned'  => ['type' => 'DECIMAL', 'constraint' => '4,2', 'default' => 1.00],
            'reason'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'status'       => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'approved_by'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_comp_off_requests', true, $attrs);

        // 4. Salary Components, Templates, Employee Salaries
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'code'            => ['type' => 'VARCHAR', 'constraint' => 30],
            'name'            => ['type' => 'VARCHAR', 'constraint' => 120],
            'category'        => ['type' => 'VARCHAR', 'constraint' => 30],
            'calc_type'       => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => 'Fixed'],
            'default_value'   => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'percentage_of'   => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'formula_expr'    => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'wage_ceiling'    => ['type' => 'DECIMAL', 'constraint' => '15,2', 'null' => true],
            'is_taxable'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'is_statutory'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'prorate_by_days' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'rounding_mode'   => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'nearest_rupee'],
            'sort_order'      => ['type' => 'INT', 'constraint' => 11, 'default' => 10],
            'effective_from'  => ['type' => 'DATE', 'null' => true],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->createTable('hr_salary_components', true, $attrs);

        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'          => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'name'               => ['type' => 'VARCHAR', 'constraint' => 140],
            'description'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'monthly_gross'      => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'annual_ctc'         => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'effective_from'     => ['type' => 'DATE', 'null' => true],
            'status'             => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_salary_templates', true, $attrs);

        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'template_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'component_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'amount'       => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('template_id', 'hr_salary_templates', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('component_id', 'hr_salary_components', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_salary_template_items', true, $attrs);

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'template_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'effective_from'  => ['type' => 'DATE'],
            'effective_to'    => ['type' => 'DATE', 'null' => true],
            'monthly_gross'   => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'total_deductions'=> ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'employer_contrib'=> ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'net_salary'      => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'annual_ctc'      => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'revision_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_current'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_employee_salaries', true, $attrs);

        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'          => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_salary_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'component_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'component_code'     => ['type' => 'VARCHAR', 'constraint' => 30],
            'component_name'     => ['type' => 'VARCHAR', 'constraint' => 120],
            'category'           => ['type' => 'VARCHAR', 'constraint' => 30],
            'amount'             => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_salary_id', 'hr_employee_salaries', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_employee_salary_items', true, $attrs);

        // 5. Payroll Runs, Items, Component Breakdown, Payslips, Payments, Advances, Loans, Finance Postings
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'run_code'         => ['type' => 'VARCHAR', 'constraint' => 30],
            'payroll_month'    => ['type' => 'INT', 'constraint' => 2],
            'payroll_year'     => ['type' => 'INT', 'constraint' => 4],
            'company_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'department_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Draft'],
            'employee_count'   => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'total_gross'      => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'total_deductions' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'total_employer'   => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'total_net'        => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'validation_json'  => ['type' => 'TEXT', 'null' => true],
            'processed_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'finalized_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'finalized_at'     => ['type' => 'DATETIME', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('run_code');
        $this->forge->createTable('hr_payroll_runs', true, $attrs);

        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'payroll_run_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'employee_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'payroll_month'     => ['type' => 'INT', 'constraint' => 2],
            'payroll_year'      => ['type' => 'INT', 'constraint' => 4],
            'month_days'        => ['type' => 'INT', 'constraint' => 11],
            'payable_days'      => ['type' => 'DECIMAL', 'constraint' => '6,2'],
            'lop_days'          => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0.00],
            'paid_leave_days'   => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0.00],
            'overtime_hours'    => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 0.00],
            'overtime_pay'      => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'adjustment_amount' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'adjustment_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'gross_earnings'    => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'total_deductions'  => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'employer_contrib'  => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'net_salary'        => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'payment_status'    => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'is_reversed'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('payroll_run_id', 'hr_payroll_runs', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_payroll_items', true, $attrs);

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'payroll_item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'component_code'  => ['type' => 'VARCHAR', 'constraint' => 30],
            'component_name'  => ['type' => 'VARCHAR', 'constraint' => 120],
            'category'        => ['type' => 'VARCHAR', 'constraint' => 30],
            'amount'          => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('payroll_item_id', 'hr_payroll_items', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_payroll_item_components', true, $attrs);

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'payslip_number'  => ['type' => 'VARCHAR', 'constraint' => 40],
            'payroll_run_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'payroll_item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'employee_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'payroll_month'   => ['type' => 'INT', 'constraint' => 2],
            'payroll_year'    => ['type' => 'INT', 'constraint' => 4],
            'generated_at'    => ['type' => 'DATETIME'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('payslip_number');
        $this->forge->addUniqueKey('payroll_item_id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_payslips', true, $attrs);

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'payroll_run_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'payroll_item_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'employee_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'amount'          => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'payment_date'    => ['type' => 'DATE'],
            'payment_mode'    => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'Bank Transfer'],
            'reference_no'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'paid_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('payroll_run_id', 'hr_payroll_runs', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_salary_payments', true, $attrs);

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'amount'           => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'recovered_amount' => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'advance_date'     => ['type' => 'DATE'],
            'reason'           => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => 'Active'],
            'approved_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_salary_advances', true, $attrs);

        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'          => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'loan_title'         => ['type' => 'VARCHAR', 'constraint' => 120],
            'principal_amount'   => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'monthly_emi'        => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'outstanding_amount' => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'start_date'         => ['type' => 'DATE'],
            'status'             => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => 'Active'],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_employee_loans', true, $attrs);

        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'payroll_run_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'posting_ref'       => ['type' => 'VARCHAR', 'constraint' => 80],
            'entry_type'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Salary Expense'],
            'department_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'amount'            => ['type' => 'DECIMAL', 'constraint' => '15,2'],
            'posted_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('posting_ref');
        $this->forge->addForeignKey('payroll_run_id', 'hr_payroll_runs', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_finance_postings', true, $attrs);

        // 6. Workflows, Approvals, Announcements & ESS Change Requests
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'module_key'  => ['type' => 'VARCHAR', 'constraint' => 40],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 120],
            'steps_json'  => ['type' => 'TEXT'],
            'is_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_approval_workflows', true, $attrs);

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'entity_type' => ['type' => 'VARCHAR', 'constraint' => 40],
            'entity_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'step_order'  => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'reviewer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status'      => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => 'Pending'],
            'comments'    => ['type' => 'TEXT', 'null' => true],
            'decided_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_approval_requests', true, $attrs);

        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'  => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'title'      => ['type' => 'VARCHAR', 'constraint' => 180],
            'body'       => ['type' => 'TEXT'],
            'priority'   => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Normal'],
            'publish_on' => ['type' => 'DATE'],
            'expires_on' => ['type' => 'DATE', 'null' => true],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_announcements', true, $attrs);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'field_group'   => ['type' => 'VARCHAR', 'constraint' => 60],
            'payload_json'  => ['type' => 'TEXT'],
            'reason'        => ['type' => 'VARCHAR', 'constraint' => 255],
            'status'        => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => 'Pending'],
            'reviewed_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_ess_change_requests', true, $attrs);
    }

    public function down(): void
    {
        $tables = [
            'hr_ess_change_requests',
            'hr_announcements',
            'hr_approval_requests',
            'hr_approval_workflows',
            'hr_finance_postings',
            'hr_employee_loans',
            'hr_salary_advances',
            'hr_salary_payments',
            'hr_payslips',
            'hr_payroll_item_components',
            'hr_payroll_items',
            'hr_payroll_runs',
            'hr_employee_salary_items',
            'hr_employee_salaries',
            'hr_salary_template_items',
            'hr_salary_templates',
            'hr_salary_components',
            'hr_comp_off_requests',
            'hr_leave_requests',
            'hr_leave_transactions',
            'hr_leave_balances',
            'hr_leave_policy_rules',
            'hr_leave_policies',
            'hr_leave_types',
            'hr_attendance_requests',
            'hr_attendance_logs',
            'hr_attendance',
            'hr_shift_assignments',
        ];
        foreach ($tables as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
