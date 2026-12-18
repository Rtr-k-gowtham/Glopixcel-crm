<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateHrmOrgAndEmployeeTables extends Migration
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

        // 1. Designations
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'department_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'code'          => ['type' => 'VARCHAR', 'constraint' => 30],
            'name'          => ['type' => 'VARCHAR', 'constraint' => 120],
            'level_grade'   => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'status'        => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->addForeignKey('department_id', 'tm_departments', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('hr_designations', true, $attrs);

        // 2. Employment Types
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'code'        => ['type' => 'VARCHAR', 'constraint' => 30],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->createTable('hr_employment_types', true, $attrs);

        // 3. Shifts
        $this->forge->addField([
            'id'                     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'              => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'code'                   => ['type' => 'VARCHAR', 'constraint' => 30],
            'name'                   => ['type' => 'VARCHAR', 'constraint' => 120],
            'shift_type'             => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'General'],
            'start_time'             => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '09:30'],
            'end_time'               => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '18:30'],
            'break_minutes'          => ['type' => 'INT', 'constraint' => 11, 'default' => 60],
            'min_full_day_hours'     => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 8.00],
            'min_half_day_hours'     => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 4.00],
            'grace_minutes'          => ['type' => 'INT', 'constraint' => 11, 'default' => 15],
            'early_exit_grace_mins'  => ['type' => 'INT', 'constraint' => 11, 'default' => 15],
            'overtime_eligible'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'is_overnight'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'is_flexible'            => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'status'                 => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'             => ['type' => 'DATETIME', 'null' => true],
            'updated_at'             => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->createTable('hr_shifts', true, $attrs);

        // 4. Weekly Off Policies
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'name'              => ['type' => 'VARCHAR', 'constraint' => 120],
            'off_days_json'     => ['type' => 'TEXT'],
            'alternate_sat_json'=> ['type' => 'TEXT', 'null' => true],
            'status'            => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_weekly_off_policies', true, $attrs);

        // 5. Attendance Policies
        $this->forge->addField([
            'id'                        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'                 => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'name'                      => ['type' => 'VARCHAR', 'constraint' => 120],
            'allow_web_checkin'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'allow_remote_checkin'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'allow_multiple_punches'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'auto_half_day_on_late_cnt' => ['type' => 'INT', 'constraint' => 11, 'default' => 3],
            'require_reg_for_mp'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'overtime_min_threshold_m'  => ['type' => 'INT', 'constraint' => 11, 'default' => 30],
            'status'                    => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'                => ['type' => 'DATETIME', 'null' => true],
            'updated_at'                => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_attendance_policies', true, $attrs);

        // 6. Holiday Groups & HR Holidays
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'company_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 120],
            'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'status'      => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_holiday_groups', true, $attrs);

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'company_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'holiday_group_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'name'             => ['type' => 'VARCHAR', 'constraint' => 150],
            'holiday_date'     => ['type' => 'DATE'],
            'holiday_type'     => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'National'],
            'description'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_optional'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'holiday_date']);
        $this->forge->addForeignKey('holiday_group_id', 'hr_holiday_groups', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('hr_holidays', true, $attrs);

        // 7. Employees Master
        $this->forge->addField([
            'id'                     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'              => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'user_id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'employee_code'          => ['type' => 'VARCHAR', 'constraint' => 30],
            'first_name'             => ['type' => 'VARCHAR', 'constraint' => 80],
            'last_name'              => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'full_name'              => ['type' => 'VARCHAR', 'constraint' => 160],
            'profile_photo_path'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'dob'                    => ['type' => 'DATE', 'null' => true],
            'gender'                 => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'phone_number'           => ['type' => 'VARCHAR', 'constraint' => 30],
            'personal_email'         => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'official_email'         => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'address'                => ['type' => 'TEXT', 'null' => true],
            'emergency_contact_name' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'emergency_contact_phone'=> ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'company_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'department_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'designation_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'employment_type_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'reporting_manager_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'shift_id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'weekly_off_policy_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'attendance_policy_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'holiday_group_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'date_of_joining'        => ['type' => 'DATE'],
            'probation_months'       => ['type' => 'INT', 'constraint' => 11, 'default' => 6],
            'probation_end_date'     => ['type' => 'DATE', 'null' => true],
            'confirmation_date'      => ['type' => 'DATE', 'null' => true],
            'last_working_date'      => ['type' => 'DATE', 'null' => true],
            'work_location'          => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'work_mode'              => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Office'],
            'status'                 => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Active'],
            'pan_masked'             => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'uan_masked'             => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'esi_number_masked'      => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'created_by'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_by'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'             => ['type' => 'DATETIME', 'null' => true],
            'updated_at'             => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'             => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('employee_code');
        $this->forge->addUniqueKey('user_id');
        $this->forge->addKey(['tenant_id', 'status', 'department_id']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('company_id', 'tm_companies', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('branch_id', 'tm_branches', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('department_id', 'tm_departments', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('designation_id', 'hr_designations', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('employment_type_id', 'hr_employment_types', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('hr_employees', true, $attrs);

        // 8. Employee Documents (private storage outside public/)
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'document_type'   => ['type' => 'VARCHAR', 'constraint' => 80],
            'document_title'  => ['type' => 'VARCHAR', 'constraint' => 180],
            'file_name'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'stored_path'     => ['type' => 'VARCHAR', 'constraint' => 255],
            'mime_type'       => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'file_size'       => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'is_confidential' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'verified_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'verified_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'verified_at'     => ['type' => 'DATETIME', 'null' => true],
            'uploaded_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_employee_documents', true, $attrs);

        // 9. Bank Details (masked + protected)
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'account_holder_name' => ['type' => 'VARCHAR', 'constraint' => 160],
            'bank_name'           => ['type' => 'VARCHAR', 'constraint' => 140, 'null' => true],
            'account_number_enc'  => ['type' => 'TEXT'],
            'account_last4'       => ['type' => 'VARCHAR', 'constraint' => 10],
            'ifsc_code'           => ['type' => 'VARCHAR', 'constraint' => 20],
            'payment_frequency'   => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Monthly'],
            'is_primary'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('employee_id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_employee_bank_details', true, $attrs);

        // 10. Employee Employment History
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'event_type'   => ['type' => 'VARCHAR', 'constraint' => 50],
            'summary'      => ['type' => 'VARCHAR', 'constraint' => 255],
            'old_data_json'=> ['type' => 'TEXT', 'null' => true],
            'new_data_json'=> ['type' => 'TEXT', 'null' => true],
            'changed_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'effective_on' => ['type' => 'DATE', 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_employee_history', true, $attrs);

        // 11. Onboarding Templates, Tasks & Probation
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'          => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'name'               => ['type' => 'VARCHAR', 'constraint' => 150],
            'department_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'designation_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'employment_type_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'description'        => ['type' => 'TEXT', 'null' => true],
            'status'             => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_onboarding_templates', true, $attrs);

        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'            => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'template_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'title'                => ['type' => 'VARCHAR', 'constraint' => 180],
            'description'          => ['type' => 'TEXT', 'null' => true],
            'assigned_role'        => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'HR'],
            'due_offset_days'      => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'is_mandatory'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'requires_attachment'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'requires_approval'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'sort_order'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('template_id', 'hr_onboarding_templates', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_onboarding_template_tasks', true, $attrs);

        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'template_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'In Progress'],
            'progress_percent' => ['type' => 'TINYINT', 'constraint' => 3, 'default' => 0],
            'started_at'       => ['type' => 'DATETIME', 'null' => true],
            'completed_at'     => ['type' => 'DATETIME', 'null' => true],
            'approved_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('employee_id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_onboarding_records', true, $attrs);

        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'          => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'onboarding_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'employee_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'tm_task_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'title'              => ['type' => 'VARCHAR', 'constraint' => 180],
            'description'        => ['type' => 'TEXT', 'null' => true],
            'assigned_user_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'assigned_role'      => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'HR'],
            'due_date'           => ['type' => 'DATE', 'null' => true],
            'is_mandatory'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'status'             => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'completed_at'       => ['type' => 'DATETIME', 'null' => true],
            'completed_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'notes'              => ['type' => 'TEXT', 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('onboarding_id', 'hr_onboarding_records', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_onboarding_tasks', true, $attrs);

        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'            => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'probation_start_date' => ['type' => 'DATE'],
            'probation_end_date'   => ['type' => 'DATE'],
            'review_date'          => ['type' => 'DATE', 'null' => true],
            'manager_feedback'     => ['type' => 'TEXT', 'null' => true],
            'hr_notes'             => ['type' => 'TEXT', 'null' => true],
            'decision'             => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'extended_until'       => ['type' => 'DATE', 'null' => true],
            'reviewed_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'decided_at'           => ['type' => 'DATETIME', 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_probation_reviews', true, $attrs);

        // 12. Offboarding / Exit Records & Tasks
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'          => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'employee_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'exit_type'          => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Resignation'],
            'resignation_date'   => ['type' => 'DATE'],
            'notice_period_days' => ['type' => 'INT', 'constraint' => 11, 'default' => 30],
            'last_working_date'  => ['type' => 'DATE'],
            'reason'             => ['type' => 'TEXT', 'null' => true],
            'exit_interview_notes'=>['type' => 'TEXT', 'null' => true],
            'settlement_amount'  => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => 0.00],
            'status'             => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending Manager'],
            'manager_approved_by'=> ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'hr_approved_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'access_deactivated' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_offboarding_records', true, $attrs);

        $this->forge->addField([
            'id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'      => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'offboarding_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'employee_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'tm_task_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'category'       => ['type' => 'VARCHAR', 'constraint' => 50, 'default' => 'Handover'],
            'title'          => ['type' => 'VARCHAR', 'constraint' => 180],
            'status'         => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'completed_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'completed_at'   => ['type' => 'DATETIME', 'null' => true],
            'created_at'     => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('offboarding_id', 'hr_offboarding_records', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('hr_offboarding_tasks', true, $attrs);

        // 13. HR Settings, Audit Logs, Cron Logs, Import Batches
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'setting_key'   => ['type' => 'VARCHAR', 'constraint' => 80],
            'setting_value' => ['type' => 'TEXT', 'null' => true],
            'updated_by'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'setting_key']);
        $this->forge->createTable('hr_settings', true, $attrs);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'entity_type'   => ['type' => 'VARCHAR', 'constraint' => 50],
            'entity_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'action'        => ['type' => 'VARCHAR', 'constraint' => 60],
            'description'   => ['type' => 'TEXT'],
            'metadata_json' => ['type' => 'TEXT', 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'entity_type', 'entity_id']);
        $this->forge->createTable('hr_audit_logs', true, $attrs);

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'job_name'        => ['type' => 'VARCHAR', 'constraint' => 80],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 30],
            'processed_count' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'details_json'    => ['type' => 'TEXT', 'null' => true],
            'error_message'   => ['type' => 'TEXT', 'null' => true],
            'started_at'      => ['type' => 'DATETIME'],
            'completed_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_cron_logs', true, $attrs);

        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'import_type'   => ['type' => 'VARCHAR', 'constraint' => 40],
            'file_name'     => ['type' => 'VARCHAR', 'constraint' => 255],
            'total_rows'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'inserted_rows' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'updated_rows'  => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'failed_rows'   => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'errors_json'   => ['type' => 'TEXT', 'null' => true],
            'imported_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->createTable('hr_import_batches', true, $attrs);
    }

    public function down(): void
    {
        $tables = [
            'hr_import_batches',
            'hr_cron_logs',
            'hr_audit_logs',
            'hr_settings',
            'hr_offboarding_tasks',
            'hr_offboarding_records',
            'hr_probation_reviews',
            'hr_onboarding_tasks',
            'hr_onboarding_records',
            'hr_onboarding_template_tasks',
            'hr_onboarding_templates',
            'hr_employee_history',
            'hr_employee_bank_details',
            'hr_employee_documents',
            'hr_employees',
            'hr_holidays',
            'hr_holiday_groups',
            'hr_attendance_policies',
            'hr_weekly_off_policies',
            'hr_shifts',
            'hr_employment_types',
            'hr_designations',
        ];
        foreach ($tables as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
