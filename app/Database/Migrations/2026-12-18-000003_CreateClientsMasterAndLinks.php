<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateClientsMasterAndLinks extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('clients')) {
            $this->forge->addField([
                'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'client_code'     => ['type' => 'VARCHAR', 'constraint' => 30],
                'company_name'    => ['type' => 'VARCHAR', 'constraint' => 255],
                'contact_person'  => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
                'phone_number'    => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'email'           => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'gstin'           => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'billing_address' => ['type' => 'TEXT', 'null' => true],
                'state_id'        => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'district_id'     => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'industry'        => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'source_lead_id'  => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'source_deal_id'  => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'owner_id'        => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'status'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'Active'],
                'notes'           => ['type' => 'TEXT', 'null' => true],
                'created_by'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
                'updated_at'      => ['type' => 'DATETIME', 'null' => true],
                'deleted_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('client_code');
            $this->forge->addKey(['tenant_id', 'status']);
            $this->forge->createTable('clients', true);
        }

        if (! $this->db->fieldExists('converted_client_id', 'leads')) {
            $this->forge->addColumn('leads', [
                'converted_client_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'converted_deal_id'],
            ]);
        }

        if (! $this->db->fieldExists('converted_client_id', 'deals')) {
            $this->forge->addColumn('deals', [
                'converted_client_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'lead_id'],
            ]);
        }

        if (! $this->db->fieldExists('client_id', 'tm_projects')) {
            $this->forge->addColumn('tm_projects', [
                'client_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true, 'after' => 'deal_id'],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('client_id', 'tm_projects')) {
            $this->forge->dropColumn('tm_projects', 'client_id');
        }
        if ($this->db->fieldExists('converted_client_id', 'deals')) {
            $this->forge->dropColumn('deals', 'converted_client_id');
        }
        if ($this->db->fieldExists('converted_client_id', 'leads')) {
            $this->forge->dropColumn('leads', 'converted_client_id');
        }
        $this->forge->dropTable('clients', true);
    }
}
