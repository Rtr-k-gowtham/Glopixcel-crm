<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTaskManagementOrgTables extends Migration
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

        // 1. Companies (Tenant Registry)
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'            => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'code'                 => ['type' => 'VARCHAR', 'constraint' => 30],
            'name'                 => ['type' => 'VARCHAR', 'constraint' => 180],
            'timezone'             => ['type' => 'VARCHAR', 'constraint' => 64, 'default' => 'Asia/Kolkata'],
            'work_start'           => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '09:30'],
            'work_end'             => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '18:30'],
            'daily_capacity_hours' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 8.00],
            'weekend_days_json'    => ['type' => 'TEXT', 'null' => true],
            'status'               => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->addKey('tenant_id');
        $this->forge->createTable('tm_companies', true, $attrs);

        // 2. Branches
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'  => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'company_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 30],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 150],
            'city'       => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'timezone'   => ['type' => 'VARCHAR', 'constraint' => 64, 'default' => 'Asia/Kolkata'],
            'status'     => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['company_id', 'code']);
        $this->forge->addKey('tenant_id');
        $this->forge->addForeignKey('company_id', 'tm_companies', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_branches', true, $attrs);

        // 3. Departments
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'  => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'company_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'branch_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'code'       => ['type' => 'VARCHAR', 'constraint' => 30],
            'name'       => ['type' => 'VARCHAR', 'constraint' => 150],
            'manager_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status'     => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'code']);
        $this->forge->addKey(['tenant_id', 'company_id']);
        $this->forge->addForeignKey('company_id', 'tm_companies', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('branch_id', 'tm_branches', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('manager_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tm_departments', true, $attrs);

        // 4. Employee Capacity Profiles
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'            => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'user_id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'company_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'department_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'reporting_manager_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'designation'          => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'work_start'           => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '09:30'],
            'work_end'             => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '18:30'],
            'daily_capacity_hours' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 8.00],
            'skills_json'          => ['type' => 'TEXT', 'null' => true],
            'hourly_rate'          => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('user_id');
        $this->forge->addKey(['tenant_id', 'department_id']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('company_id', 'tm_companies', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('branch_id', 'tm_branches', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('department_id', 'tm_departments', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('reporting_manager_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tm_employee_profiles', true, $attrs);

        // 5. Holidays
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'company_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'holiday_date' => ['type' => 'DATE'],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 150],
            'is_optional'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'holiday_date']);
        $this->forge->addForeignKey('company_id', 'tm_companies', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('branch_id', 'tm_branches', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tm_holidays', true, $attrs);

        // 6. Employee Leaves
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'  => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'start_date' => ['type' => 'DATE'],
            'end_date'   => ['type' => 'DATE'],
            'leave_type' => ['type' => 'VARCHAR', 'constraint' => 50, 'default' => 'Annual Leave'],
            'status'     => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Approved'],
            'reason'     => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'user_id', 'start_date', 'end_date']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_employee_leaves', true, $attrs);

        // 7. Sequences
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'seq_key'     => ['type' => 'VARCHAR', 'constraint' => 40],
            'last_number' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'seq_key']);
        $this->forge->createTable('tm_sequences', true, $attrs);

        // 8. TM Settings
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
        $this->forge->createTable('tm_settings', true, $attrs);

        // 9. Cron Execution Logs
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'job_name'        => ['type' => 'VARCHAR', 'constraint' => 80],
            'status'          => ['type' => 'VARCHAR', 'constraint' => 30],
            'processed_count' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'error_message'   => ['type' => 'TEXT', 'null' => true],
            'details_json'    => ['type' => 'TEXT', 'null' => true],
            'started_at'      => ['type' => 'DATETIME'],
            'completed_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['job_name', 'started_at']);
        $this->forge->createTable('tm_cron_logs', true, $attrs);
    }

    public function down(): void
    {
        $this->forge->dropTable('tm_cron_logs', true);
        $this->forge->dropTable('tm_settings', true);
        $this->forge->dropTable('tm_sequences', true);
        $this->forge->dropTable('tm_employee_leaves', true);
        $this->forge->dropTable('tm_holidays', true);
        $this->forge->dropTable('tm_employee_profiles', true);
        $this->forge->dropTable('tm_departments', true);
        $this->forge->dropTable('tm_branches', true);
        $this->forge->dropTable('tm_companies', true);
    }
}
