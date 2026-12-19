<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateQuotationsTables extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('quotations')) {
            $this->forge->addField([
                'id'                   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'            => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'quotation_number'     => ['type' => 'VARCHAR', 'constraint' => 40],
                'lead_id'              => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'deal_id'              => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'client_id'            => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'sales_order_id'       => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'converted_invoice_id' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'company_name'         => ['type' => 'VARCHAR', 'constraint' => 255],
                'contact_person'       => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
                'phone_number'         => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'email'                => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'billing_address'      => ['type' => 'TEXT', 'null' => true],
                'gstin'                => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'quote_date'           => ['type' => 'DATE'],
                'valid_until'          => ['type' => 'DATE', 'null' => true],
                'subtotal'             => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0.00],
                'discount_total'       => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0.00],
                'tax_total'            => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0.00],
                'grand_total'          => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0.00],
                'status'               => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Draft'],
                'terms'                => ['type' => 'TEXT', 'null' => true],
                'notes'                => ['type' => 'TEXT', 'null' => true],
                'owner_id'             => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_by'           => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'           => ['type' => 'DATETIME', 'null' => true],
                'updated_at'           => ['type' => 'DATETIME', 'null' => true],
                'deleted_at'           => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('quotation_number');
            $this->forge->addKey(['tenant_id', 'status']);
            $this->forge->createTable('quotations', true);
        }

        if (! $this->db->tableExists('quotation_items')) {
            $this->forge->addField([
                'id'               => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'quotation_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'item_name'        => ['type' => 'VARCHAR', 'constraint' => 255],
                'description'      => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'quantity'         => ['type' => 'DECIMAL', 'constraint' => '10,2', 'default' => 1.00],
                'unit_price'       => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0.00],
                'discount_percent' => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0.00],
                'gst_percent'      => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 18.00],
                'line_total'       => ['type' => 'DECIMAL', 'constraint' => '14,2', 'default' => 0.00],
                'created_at'       => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('quotation_id');
            $this->forge->createTable('quotation_items', true);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('quotation_items', true);
        $this->forge->dropTable('quotations', true);
    }
}
