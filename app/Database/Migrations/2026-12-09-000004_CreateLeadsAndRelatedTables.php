<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateLeadsAndRelatedTables extends Migration
{
    private function tableAttributes(): array
    {
        if ($this->db->getPlatform() === 'MySQLi') {
            return [
                'ENGINE'  => 'InnoDB',
                'CHARSET' => 'utf8mb4',
                'COLLATE' => 'utf8mb4_general_ci',
            ];
        }

        return [];
    }

    public function up(): void
    {
        $attrs = $this->tableAttributes();

        // 1. Concurrency-safe Lead Sequence table
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'seq_key'     => ['type' => 'VARCHAR', 'constraint' => 40],
            'last_number' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'updated_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('seq_key');
        $this->forge->createTable('lead_sequences', true, $attrs);

        // 2. Leads table
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'lead_code'        => ['type' => 'VARCHAR', 'constraint' => 30],
            'company_name'     => ['type' => 'VARCHAR', 'constraint' => 180],
            'phone_number'     => ['type' => 'VARCHAR', 'constraint' => 25],
            'contact_person'   => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'email'            => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
            'state_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'district_id'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'lead_type_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'meeting_type'     => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Online'],
            'volume_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'product_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'assigned_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
            'deleted_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('lead_code');
        $this->forge->addKey('company_name');
        $this->forge->addKey('phone_number');
        $this->forge->addKey('email');
        $this->forge->addKey('state_id');
        $this->forge->addKey('district_id');
        $this->forge->addKey('lead_type_id');
        $this->forge->addKey('volume_id');
        $this->forge->addKey('product_id');
        $this->forge->addKey('assigned_user_id');
        $this->forge->addKey('created_at');
        $this->forge->addKey('deleted_at');
        $this->forge->addForeignKey('state_id', 'states', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->addForeignKey('district_id', 'districts', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->addForeignKey('lead_type_id', 'lead_types', 'id', 'RESTRICT', 'RESTRICT');
        $this->forge->addForeignKey('volume_id', 'volumes', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->addForeignKey('product_id', 'products', 'id', 'SET NULL', 'RESTRICT');
        $this->forge->addForeignKey('assigned_user_id', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('leads', true, $attrs);

        // 3. Follow-ups table
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'lead_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'follow_up_date'   => ['type' => 'DATE'],
            'follow_up_time'   => ['type' => 'TIME', 'null' => true],
            'assigned_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Pending'],
            'notes'            => ['type' => 'TEXT', 'null' => true],
            'completed_at'     => ['type' => 'DATETIME', 'null' => true],
            'created_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('lead_id');
        $this->forge->addKey('follow_up_date');
        $this->forge->addKey('status');
        $this->forge->addKey('assigned_user_id');
        $this->forge->addForeignKey('lead_id', 'leads', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('assigned_user_id', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('follow_ups', true, $attrs);

        // 4. Meetings table
        $this->forge->addField([
            'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'lead_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'meeting_type'     => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Online'],
            'meeting_date'     => ['type' => 'DATE'],
            'meeting_time'     => ['type' => 'TIME', 'null' => true],
            'meeting_link'     => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'meeting_location' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'assigned_user_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'agenda'           => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'notes'            => ['type' => 'TEXT', 'null' => true],
            'status'           => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Scheduled'],
            'created_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'       => ['type' => 'DATETIME', 'null' => true],
            'updated_at'       => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('lead_id');
        $this->forge->addKey('meeting_date');
        $this->forge->addKey('status');
        $this->forge->addKey('assigned_user_id');
        $this->forge->addForeignKey('lead_id', 'leads', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('assigned_user_id', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('meetings', true, $attrs);

        // 5. Lead Notes table
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'lead_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'note'       => ['type' => 'TEXT'],
            'created_by' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
            'updated_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('lead_id');
        $this->forge->addForeignKey('lead_id', 'leads', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('lead_notes', true, $attrs);

        // 6. Activity Logs table
        $this->forge->addField([
            'id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'lead_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'user_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'module'      => ['type' => 'VARCHAR', 'constraint' => 50],
            'action'      => ['type' => 'VARCHAR', 'constraint' => 50],
            'description' => ['type' => 'VARCHAR', 'constraint' => 500],
            'metadata'    => ['type' => 'TEXT', 'null' => true],
            'ip_address'  => ['type' => 'VARCHAR', 'constraint' => 45, 'null' => true],
            'created_at'  => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('lead_id');
        $this->forge->addKey('user_id');
        $this->forge->addKey('module');
        $this->forge->addKey('created_at');
        $this->forge->addForeignKey('lead_id', 'leads', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('activity_logs', true, $attrs);

        // 7. Notifications table
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'title'      => ['type' => 'VARCHAR', 'constraint' => 150],
            'message'    => ['type' => 'VARCHAR', 'constraint' => 350],
            'link'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'type'       => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'info'],
            'is_read'    => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('user_id');
        $this->forge->addKey('is_read');
        $this->forge->addKey('created_at');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('notifications', true, $attrs);

        // 8. Import History table
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'batch_token'       => ['type' => 'VARCHAR', 'constraint' => 64],
            'file_name'         => ['type' => 'VARCHAR', 'constraint' => 255],
            'stored_path'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'error_report_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'total_rows'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'valid_rows'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'invalid_rows'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'duplicate_rows'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'imported_rows'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'status'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'validated'],
            'uploaded_by'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('batch_token');
        $this->forge->addKey('uploaded_by');
        $this->forge->addKey('status');
        $this->forge->addKey('created_at');
        $this->forge->addForeignKey('uploaded_by', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('import_history', true, $attrs);
    }

    public function down(): void
    {
        $this->forge->dropTable('import_history', true);
        $this->forge->dropTable('notifications', true);
        $this->forge->dropTable('activity_logs', true);
        $this->forge->dropTable('lead_notes', true);
        $this->forge->dropTable('meetings', true);
        $this->forge->dropTable('follow_ups', true);
        $this->forge->dropTable('leads', true);
        $this->forge->dropTable('lead_sequences', true);
    }
}
