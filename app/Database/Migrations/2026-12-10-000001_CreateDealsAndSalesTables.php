<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateDealsAndSalesTables extends Migration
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

        // 1. Add conversion tracking columns to leads (idempotent)
        $leadCols = [];
        if (! $this->db->fieldExists('lead_status', 'leads')) {
            $leadCols['lead_status'] = ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Open', 'after' => 'product_id'];
        }
        if (! $this->db->fieldExists('converted_deal_id', 'leads')) {
            $leadCols['converted_deal_id'] = ['type' => 'INT', 'constraint' => 11, 'null' => true, 'after' => 'lead_status'];
        }
        if (! $this->db->fieldExists('converted_at', 'leads')) {
            $leadCols['converted_at'] = ['type' => 'DATETIME', 'null' => true, 'after' => 'converted_deal_id'];
        }
        if ($leadCols !== []) {
            $this->forge->addColumn('leads', $leadCols);
        }

        // 2. deal_stages
        if (! $this->db->tableExists('deal_stages')) {
            $this->forge->addField([
                'id'          => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'name'        => ['type' => 'VARCHAR', 'constraint' => 80],
                'slug'        => ['type' => 'VARCHAR', 'constraint' => 80],
                'probability' => ['type' => 'INT', 'constraint' => 3, 'default' => 10],
                'color'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => '#9224CC'],
                'sort_order'  => ['type' => 'INT', 'constraint' => 5, 'default' => 0],
                'is_won'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'is_lost'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'is_active'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('slug');
            $this->forge->createTable('deal_stages', true, $attrs);
        }

        // 3. deals
        if (! $this->db->tableExists('deals')) {
            $this->forge->addField([
                'id'                  => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'deal_code'           => ['type' => 'VARCHAR', 'constraint' => 30],
                'lead_id'             => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'title'               => ['type' => 'VARCHAR', 'constraint' => 200],
                'company_name'        => ['type' => 'VARCHAR', 'constraint' => 180],
                'contact_person'      => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'phone_number'        => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => ''],
                'email'               => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'state_id'            => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'district_id'         => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'product_id'          => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'volume_id'           => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'meeting_type'        => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'Online'],
                'stage_id'            => ['type' => 'INT', 'constraint' => 11],
                'deal_value'          => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'probability'         => ['type' => 'INT', 'constraint' => 3, 'default' => 10],
                'weighted_value'      => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'expected_close_date' => ['type' => 'DATE', 'null' => true],
                'actual_close_date'   => ['type' => 'DATE', 'null' => true],
                'status'              => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'open'],
                'loss_reason'         => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'loss_notes'          => ['type' => 'TEXT', 'null' => true],
                'is_locked'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'owner_id'            => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'notes'               => ['type' => 'TEXT', 'null' => true],
                'created_by'          => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'          => ['type' => 'DATETIME', 'null' => true],
                'updated_at'          => ['type' => 'DATETIME', 'null' => true],
                'deleted_at'          => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('deal_code');
            $this->forge->addKey('stage_id');
            $this->forge->addKey('status');
            $this->forge->addKey('owner_id');
            $this->forge->addKey('district_id');
            $this->forge->addKey('lead_id');
            $this->forge->addForeignKey('lead_id', 'leads', 'id', 'SET NULL', 'SET NULL');
            $this->forge->addForeignKey('stage_id', 'deal_stages', 'id', 'RESTRICT', 'CASCADE');
            $this->forge->addForeignKey('owner_id', 'users', 'id', 'SET NULL', 'SET NULL');
            $this->forge->createTable('deals', true, $attrs);
        }

        // 4. deal_activities
        if (! $this->db->tableExists('deal_activities')) {
            $this->forge->addField([
                'id'             => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'deal_id'        => ['type' => 'INT', 'constraint' => 11],
                'activity_type'  => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'note'],
                'title'          => ['type' => 'VARCHAR', 'constraint' => 180],
                'description'    => ['type' => 'TEXT', 'null' => true],
                'follow_up_date' => ['type' => 'DATE', 'null' => true],
                'follow_up_time' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'is_completed'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'user_id'        => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'     => ['type' => 'DATETIME', 'null' => true],
                'updated_at'     => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('deal_id');
            $this->forge->addKey('follow_up_date');
            $this->forge->addForeignKey('deal_id', 'deals', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('deal_activities', true, $attrs);
        }

        // 5. deal_items
        if (! $this->db->tableExists('deal_items')) {
            $this->forge->addField([
                'id'               => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'deal_id'          => ['type' => 'INT', 'constraint' => 11],
                'product_id'       => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'item_name'        => ['type' => 'VARCHAR', 'constraint' => 180],
                'quantity'         => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => '1.00'],
                'unit_price'       => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'discount_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '0.00'],
                'gst_percent'      => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '18.00'],
                'line_total'       => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'created_at'       => ['type' => 'DATETIME', 'null' => true],
                'updated_at'       => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('deal_id');
            $this->forge->addForeignKey('deal_id', 'deals', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('deal_items', true, $attrs);
        }

        // 6. deal_attachments
        if (! $this->db->tableExists('deal_attachments')) {
            $this->forge->addField([
                'id'          => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'deal_id'     => ['type' => 'INT', 'constraint' => 11],
                'file_name'   => ['type' => 'VARCHAR', 'constraint' => 255],
                'file_path'   => ['type' => 'VARCHAR', 'constraint' => 255],
                'file_size'   => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
                'uploaded_by' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('deal_id');
            $this->forge->addForeignKey('deal_id', 'deals', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('deal_attachments', true, $attrs);
        }

        // 7. sales_orders
        if (! $this->db->tableExists('sales_orders')) {
            $this->forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'order_code'        => ['type' => 'VARCHAR', 'constraint' => 30],
                'deal_id'           => ['type' => 'INT', 'constraint' => 11],
                'lead_id'           => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'company_name'      => ['type' => 'VARCHAR', 'constraint' => 180],
                'contact_person'    => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'phone_number'      => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => ''],
                'email'             => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'product_id'        => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'product_name'      => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'final_deal_value'  => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'advance_amount'    => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'balance_due'       => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'po_number'         => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'actual_close_date' => ['type' => 'DATE', 'null' => true],
                'status'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pending_billing'],
                'owner_id'          => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_by'        => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'        => ['type' => 'DATETIME', 'null' => true],
                'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('order_code');
            $this->forge->addUniqueKey('deal_id');
            $this->forge->addForeignKey('deal_id', 'deals', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('sales_orders', true, $attrs);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('sales_orders', true);
        $this->forge->dropTable('deal_attachments', true);
        $this->forge->dropTable('deal_items', true);
        $this->forge->dropTable('deal_activities', true);
        $this->forge->dropTable('deals', true);
        $this->forge->dropTable('deal_stages', true);
    }
}
