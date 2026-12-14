<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSalesAndInvoicesTables extends Migration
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

        if (! $this->db->tableExists('sales_payments')) {
            $this->forge->addField([
                'id'             => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'sales_order_id' => ['type' => 'INT', 'constraint' => 11],
                'amount'         => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'payment_date'   => ['type' => 'DATE'],
                'payment_mode'   => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'Bank Transfer'],
                'reference_no'   => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'notes'          => ['type' => 'TEXT', 'null' => true],
                'recorded_by'    => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'     => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('sales_order_id');
            $this->forge->addForeignKey('sales_order_id', 'sales_orders', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('sales_payments', true, $attrs);
        }

        if (! $this->db->tableExists('invoices')) {
            $this->forge->addField([
                'id'              => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'invoice_number'  => ['type' => 'VARCHAR', 'constraint' => 30],
                'sales_order_id'  => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'deal_id'         => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'company_name'    => ['type' => 'VARCHAR', 'constraint' => 180],
                'contact_person'  => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'phone_number'    => ['type' => 'VARCHAR', 'constraint' => 25, 'default' => ''],
                'email'           => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'billing_address' => ['type' => 'TEXT', 'null' => true],
                'gstin'           => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'po_number'       => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'invoice_date'    => ['type' => 'DATE'],
                'due_date'        => ['type' => 'DATE', 'null' => true],
                'subtotal'        => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'discount_total'  => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'tax_total'       => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'grand_total'     => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'amount_paid'     => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'balance_due'     => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'status'          => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Draft'],
                'terms'           => ['type' => 'TEXT', 'null' => true],
                'notes'           => ['type' => 'TEXT', 'null' => true],
                'created_by'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
                'updated_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('invoice_number');
            $this->forge->addKey('sales_order_id');
            $this->forge->addKey('status');
            $this->forge->addForeignKey('sales_order_id', 'sales_orders', 'id', 'SET NULL', 'CASCADE');
            $this->forge->createTable('invoices', true, $attrs);
        }

        if (! $this->db->tableExists('invoice_items')) {
            $this->forge->addField([
                'id'               => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'invoice_id'       => ['type' => 'INT', 'constraint' => 11],
                'item_name'        => ['type' => 'VARCHAR', 'constraint' => 180],
                'description'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'quantity'         => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => '1.00'],
                'unit_price'       => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'discount_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '0.00'],
                'gst_percent'      => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '18.00'],
                'line_total'       => ['type' => 'DECIMAL', 'constraint' => '15,2', 'default' => '0.00'],
                'created_at'       => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('invoice_id');
            $this->forge->addForeignKey('invoice_id', 'invoices', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('invoice_items', true, $attrs);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('invoice_items', true);
        $this->forge->dropTable('invoices', true);
        $this->forge->dropTable('sales_payments', true);
    }
}
