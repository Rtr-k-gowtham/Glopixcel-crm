<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateTaskManagementCoreTables extends Migration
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

        // 1. Projects
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'project_code'        => ['type' => 'VARCHAR', 'constraint' => 30],
            'name'                => ['type' => 'VARCHAR', 'constraint' => 180],
            'description'         => ['type' => 'TEXT', 'null' => true],
            'project_type'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Client'],
            'lead_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'deal_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'customer_name'       => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'company_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'department_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'manager_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'start_date'          => ['type' => 'DATE', 'null' => true],
            'expected_end_date'   => ['type' => 'DATE', 'null' => true],
            'actual_end_date'     => ['type' => 'DATE', 'null' => true],
            'estimated_hours'     => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'budget'              => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0.00],
            'priority'            => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Medium'],
            'status'              => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Planned'],
            'progress_percent'    => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'billing_type'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Fixed Cost'],
            'tags_text'           => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'settings_json'       => ['type' => 'TEXT', 'null' => true],
            'is_template'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('project_code');
        $this->forge->addKey(['tenant_id', 'status']);
        $this->forge->addKey(['tenant_id', 'manager_id']);
        $this->forge->addForeignKey('company_id', 'tm_companies', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('branch_id', 'tm_branches', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('department_id', 'tm_departments', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('manager_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tm_projects', true, $attrs);

        // 2. Project Members
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'project_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'role'        => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'Member'],
            'is_external' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['project_id', 'user_id']);
        $this->forge->addForeignKey('project_id', 'tm_projects', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_project_members', true, $attrs);

        // 3. Milestones
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'milestone_code'      => ['type' => 'VARCHAR', 'constraint' => 30],
            'project_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'name'                => ['type' => 'VARCHAR', 'constraint' => 180],
            'description'         => ['type' => 'TEXT', 'null' => true],
            'owner_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'start_date'          => ['type' => 'DATE', 'null' => true],
            'due_date'            => ['type' => 'DATE', 'null' => true],
            'completion_date'     => ['type' => 'DATE', 'null' => true],
            'estimated_hours'     => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 0.00],
            'weight'              => ['type' => 'DECIMAL', 'constraint' => '6,2', 'default' => 1.00],
            'progress_percent'    => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'status'              => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Not Started'],
            'completion_criteria' => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'all_tasks_completed'],
            'depends_on_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'deliverables'        => ['type' => 'TEXT', 'null' => true],
            'sort_order'          => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('milestone_code');
        $this->forge->addKey(['tenant_id', 'project_id', 'status']);
        $this->forge->addForeignKey('project_id', 'tm_projects', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('owner_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tm_milestones', true, $attrs);

        // 4. Recurrence Rules (created before tm_tasks)
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'            => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'title'                => ['type' => 'VARCHAR', 'constraint' => 180],
            'template_payload_json'=> ['type' => 'TEXT'],
            'frequency'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'weekly'],
            'interval_value'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'weekdays_json'        => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'working_day_rule'     => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'none'],
            'start_date'           => ['type' => 'DATE'],
            'end_date'             => ['type' => 'DATE', 'null' => true],
            'max_occurrences'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'due_offset_days'      => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'holiday_policy'       => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'skip_to_next_working'],
            'missed_policy'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'generate_latest'],
            'status'               => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
            'occurrences_generated'=> ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'next_run_date'        => ['type' => 'DATE', 'null' => true],
            'last_generated_at'    => ['type' => 'DATETIME', 'null' => true],
            'created_by'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'status', 'next_run_date']);
        $this->forge->createTable('tm_task_recurrence_rules', true, $attrs);

        // 5. Tasks (Unified Task Engine)
        $this->forge->addField([
            'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'            => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_code'            => ['type' => 'VARCHAR', 'constraint' => 30],
            'title'                => ['type' => 'VARCHAR', 'constraint' => 220],
            'description'          => ['type' => 'TEXT', 'null' => true],
            'task_type'            => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'Independent Task'],
            'company_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'branch_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'department_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'project_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'milestone_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'parent_task_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'crm_entity_type'      => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'crm_entity_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'primary_assignee_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'owner_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'assigned_by'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'reviewer_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'priority'             => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Medium'],
            'status'               => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Assigned'],
            'schedule_state'       => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => 'Immediate'],
            'planned_start_date'   => ['type' => 'DATE', 'null' => true],
            'planned_start_time'   => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
            'due_date'             => ['type' => 'DATE', 'null' => true],
            'due_time'             => ['type' => 'VARCHAR', 'constraint' => 10, 'null' => true],
            'scheduled_publish_at' => ['type' => 'DATETIME', 'null' => true],
            'activated_at'         => ['type' => 'DATETIME', 'null' => true],
            'completed_at'         => ['type' => 'DATETIME', 'null' => true],
            'estimated_hours'      => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => 0.00],
            'actual_hours'         => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => 0.00],
            'progress_percent'     => ['type' => 'TINYINT', 'constraint' => 3, 'unsigned' => true, 'default' => 0],
            'approval_required'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'is_billable'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'visibility'           => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Team'],
            'is_template'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'is_archived'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'recurrence_rule_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'reminder_config_json' => ['type' => 'TEXT', 'null' => true],
            'sort_order'           => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_by'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_by'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'           => ['type' => 'DATETIME', 'null' => true],
            'updated_at'           => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'           => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('task_code');
        $this->forge->addKey(['tenant_id', 'status', 'due_date']);
        $this->forge->addKey(['tenant_id', 'project_id', 'milestone_id']);
        $this->forge->addKey(['tenant_id', 'primary_assignee_id']);
        $this->forge->addKey(['tenant_id', 'parent_task_id']);
        $this->forge->addKey(['tenant_id', 'crm_entity_type', 'crm_entity_id']);
        $this->forge->addKey(['schedule_state', 'scheduled_publish_at']);
        $this->forge->addForeignKey('company_id', 'tm_companies', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('branch_id', 'tm_branches', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('department_id', 'tm_departments', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('project_id', 'tm_projects', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('milestone_id', 'tm_milestones', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('primary_assignee_id', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->forge->addForeignKey('recurrence_rule_id', 'tm_task_recurrence_rules', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tm_tasks', true, $attrs);

        // 6. Task Assignees
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'role'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Assignee'],
            'acknowledged_at' => ['type' => 'DATETIME', 'null' => true],
            'assigned_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['task_id', 'user_id']);
        $this->forge->addKey(['tenant_id', 'user_id']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_assignees', true, $attrs);

        // 7. Task Watchers
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'  => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['task_id', 'user_id']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_watchers', true, $attrs);

        // 8. Task Dependencies
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'          => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'depends_on_task_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'dependency_type'    => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'FS'],
            'lag_hours'          => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_by'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['task_id', 'depends_on_task_id']);
        $this->forge->addKey(['tenant_id', 'depends_on_task_id']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('depends_on_task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_dependencies', true, $attrs);

        // 9. Checklists
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'title'               => ['type' => 'VARCHAR', 'constraint' => 255],
            'is_completed'        => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'completed_by'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'completed_at'        => ['type' => 'DATETIME', 'null' => true],
            'responsible_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'sort_order'          => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['task_id', 'sort_order']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_checklists', true, $attrs);

        // 10. Comments
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'parent_comment_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'body'              => ['type' => 'TEXT'],
            'mentions_json'     => ['type' => 'TEXT', 'null' => true],
            'is_internal'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['task_id', 'created_at']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_comments', true, $attrs);

        // 11. Attachments
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'project_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'milestone_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'file_name'       => ['type' => 'VARCHAR', 'constraint' => 255],
            'stored_path'     => ['type' => 'VARCHAR', 'constraint' => 255],
            'mime_type'       => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'file_size'       => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'attachment_type' => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'General'],
            'uploaded_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'task_id']);
        $this->forge->addKey(['tenant_id', 'project_id']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('project_id', 'tm_projects', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_attachments', true, $attrs);

        // 12. Status History
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'from_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'to_status'   => ['type' => 'VARCHAR', 'constraint' => 30],
            'changed_by'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'reason'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'comments'    => ['type' => 'TEXT', 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['task_id', 'created_at']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_status_history', true, $attrs);

        // 13. Assignment History
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'from_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'to_user_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'changed_by'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'action'       => ['type' => 'VARCHAR', 'constraint' => 30],
            'reason'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['task_id', 'created_at']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_assignment_history', true, $attrs);

        // 14. TM Activity Logs
        $this->forge->addField([
            'id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'project_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'milestone_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'action'        => ['type' => 'VARCHAR', 'constraint' => 60],
            'description'   => ['type' => 'TEXT'],
            'metadata_json' => ['type' => 'TEXT', 'null' => true],
            'created_at'    => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'task_id']);
        $this->forge->addKey(['tenant_id', 'project_id']);
        $this->forge->createTable('tm_task_activity_logs', true, $attrs);

        // 15. Task Schedules
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'start_datetime'  => ['type' => 'DATETIME'],
            'end_datetime'    => ['type' => 'DATETIME'],
            'is_all_day'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'has_conflict'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'conflicts_json'  => ['type' => 'TEXT', 'null' => true],
            'override_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'approved_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'user_id', 'start_datetime']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_schedules', true, $attrs);

        // 16. Recurrence Instances (Idempotent Guard)
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'rule_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'task_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'occurrence_date'   => ['type' => 'DATE'],
            'occurrence_number' => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['rule_id', 'occurrence_date']);
        $this->forge->addForeignKey('rule_id', 'tm_task_recurrence_rules', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_recurrence_instances', true, $attrs);

        // 17. Timesheets
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'user_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'period_start'     => ['type' => 'DATE'],
            'period_end'       => ['type' => 'DATE'],
            'total_minutes'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'billable_minutes' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => 'Open'],
            'submitted_at'     => ['type' => 'DATETIME', 'null' => true],
            'approved_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_at'      => ['type' => 'DATETIME', 'null' => true],
            'rejection_reason' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'user_id', 'period_start', 'period_end']);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_timesheets', true, $attrs);

        // 18. Time Entries
        $this->forge->addField([
            'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'project_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'timesheet_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'source'              => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'timer'],
            'work_date'           => ['type' => 'DATE'],
            'started_at'          => ['type' => 'DATETIME', 'null' => true],
            'paused_at'           => ['type' => 'DATETIME', 'null' => true],
            'ended_at'            => ['type' => 'DATETIME', 'null' => true],
            'accumulated_seconds' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'duration_minutes'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'is_running'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'is_billable'         => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'notes'               => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'edit_reason'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'          => ['type' => 'DATETIME', 'null' => true],
            'updated_at'          => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'user_id', 'is_running']);
        $this->forge->addKey(['tenant_id', 'task_id', 'work_date']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('timesheet_id', 'tm_timesheets', 'id', 'SET NULL', 'CASCADE');
        $this->forge->createTable('tm_time_entries', true, $attrs);

        // 19. Timesheet Approvals
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'timesheet_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'reviewer_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'action'       => ['type' => 'VARCHAR', 'constraint' => 25],
            'comments'     => ['type' => 'TEXT', 'null' => true],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('timesheet_id', 'tm_timesheets', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('reviewer_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_timesheet_approvals', true, $attrs);

        // 20. Task Approvals
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'submitted_by'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'current_level'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'completion_notes' => ['type' => 'TEXT', 'null' => true],
            'actual_hours'     => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => 0.00],
            'submitted_at'     => ['type' => 'DATETIME', 'null' => true],
            'decided_at'       => ['type' => 'DATETIME', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'task_id', 'status']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('submitted_by', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_approvals', true, $attrs);

        // 21. Task Approval Steps
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'approval_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'step_order'  => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'reviewer_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'status'      => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
            'comments'    => ['type' => 'TEXT', 'null' => true],
            'decided_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'reviewer_id', 'status']);
        $this->forge->addForeignKey('approval_id', 'tm_task_approvals', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('reviewer_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_approval_steps', true, $attrs);

        // 22. Extension Requests
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'          => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'requested_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'current_due_date'   => ['type' => 'DATE', 'null' => true],
            'requested_due_date' => ['type' => 'DATE'],
            'reason'             => ['type' => 'TEXT'],
            'status'             => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => 'Pending'],
            'reviewed_by'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'review_notes'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'status']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_extension_requests', true, $attrs);

        // 23. Templates
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'name'        => ['type' => 'VARCHAR', 'constraint' => 150],
            'category'    => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'General'],
            'scope'       => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'task_bundle'],
            'description' => ['type' => 'TEXT', 'null' => true],
            'is_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_by'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'is_active']);
        $this->forge->createTable('tm_task_templates', true, $attrs);

        // 24. Template Items
        $this->forge->addField([
            'id'                     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'              => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'template_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'parent_item_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'title'                  => ['type' => 'VARCHAR', 'constraint' => 200],
            'description'            => ['type' => 'TEXT', 'null' => true],
            'task_type'              => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'Project Task'],
            'priority'               => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Medium'],
            'default_role'           => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
            'estimated_hours'        => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => 2.00],
            'start_offset_days'      => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'due_offset_days'        => ['type' => 'INT', 'constraint' => 11, 'default' => 2],
            'checklist_json'         => ['type' => 'TEXT', 'null' => true],
            'depends_on_item_index'  => ['type' => 'INT', 'constraint' => 11, 'null' => true],
            'sort_order'             => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('template_id', 'tm_task_templates', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_template_items', true, $attrs);

        // 25. Tags & Task Tags
        $this->forge->addField([
            'id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id' => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'name'      => ['type' => 'VARCHAR', 'constraint' => 60],
            'color'     => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => '#9224CC'],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'name']);
        $this->forge->createTable('tm_tags', true, $attrs);

        $this->forge->addField([
            'id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'task_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'tag_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['task_id', 'tag_id']);
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('tag_id', 'tm_tags', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_task_tags', true, $attrs);

        // 26. Custom Fields
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'entity_type'  => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'task'],
            'field_key'    => ['type' => 'VARCHAR', 'constraint' => 60],
            'label'        => ['type' => 'VARCHAR', 'constraint' => 100],
            'field_type'   => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'text'],
            'options_json' => ['type' => 'TEXT', 'null' => true],
            'is_active'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['tenant_id', 'entity_type', 'field_key']);
        $this->forge->createTable('tm_custom_fields', true, $attrs);

        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'custom_field_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'entity_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'field_value'     => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey(['custom_field_id', 'entity_id']);
        $this->forge->addForeignKey('custom_field_id', 'tm_custom_fields', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_custom_field_values', true, $attrs);

        // 27. Saved Views
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'user_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'name'         => ['type' => 'VARCHAR', 'constraint' => 100],
            'module'       => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'tasks'],
            'filters_json' => ['type' => 'TEXT'],
            'is_shared'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_saved_views', true, $attrs);

        // 28. Automation Rules & Logs
        $this->forge->addField([
            'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'name'            => ['type' => 'VARCHAR', 'constraint' => 150],
            'trigger_event'   => ['type' => 'VARCHAR', 'constraint' => 50],
            'conditions_json' => ['type' => 'TEXT', 'null' => true],
            'actions_json'    => ['type' => 'TEXT'],
            'is_active'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
            'created_by'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'      => ['type' => 'DATETIME', 'null' => true],
            'updated_at'      => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['tenant_id', 'trigger_event', 'is_active']);
        $this->forge->createTable('tm_automation_rules', true, $attrs);

        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'   => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'rule_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'task_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'dedupe_key'  => ['type' => 'VARCHAR', 'constraint' => 120],
            'status'      => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => 'Executed'],
            'result_json' => ['type' => 'TEXT', 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('dedupe_key');
        $this->forge->addForeignKey('rule_id', 'tm_automation_rules', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_automation_logs', true, $attrs);

        // 29. Reminders & Escalations
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'tenant_id'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            'task_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'user_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'reminder_type'    => ['type' => 'VARCHAR', 'constraint' => 30],
            'escalation_level' => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'dedupe_key'       => ['type' => 'VARCHAR', 'constraint' => 120],
            'scheduled_for'    => ['type' => 'DATETIME'],
            'sent_at'          => ['type' => 'DATETIME', 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('dedupe_key');
        $this->forge->addForeignKey('task_id', 'tm_tasks', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('tm_reminders', true, $attrs);
    }

    public function down(): void
    {
        $tables = [
            'tm_reminders',
            'tm_automation_logs',
            'tm_automation_rules',
            'tm_saved_views',
            'tm_custom_field_values',
            'tm_custom_fields',
            'tm_task_tags',
            'tm_tags',
            'tm_template_items',
            'tm_task_templates',
            'tm_extension_requests',
            'tm_task_approval_steps',
            'tm_task_approvals',
            'tm_timesheet_approvals',
            'tm_time_entries',
            'tm_timesheets',
            'tm_task_recurrence_instances',
            'tm_task_schedules',
            'tm_task_activity_logs',
            'tm_task_assignment_history',
            'tm_task_status_history',
            'tm_task_attachments',
            'tm_task_comments',
            'tm_task_checklists',
            'tm_task_dependencies',
            'tm_task_watchers',
            'tm_task_assignees',
            'tm_tasks',
            'tm_task_recurrence_rules',
            'tm_milestones',
            'tm_project_members',
            'tm_projects',
        ];
        foreach ($tables as $t) {
            $this->forge->dropTable($t, true);
        }
    }
}
