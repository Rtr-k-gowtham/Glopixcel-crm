<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddScopeAndFeaturesToQuotations extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('scope_of_work', 'quotations')) {
            $this->forge->addColumn('quotations', [
                'scope_of_work' => ['type' => 'TEXT', 'null' => true, 'after' => 'terms'],
            ]);
        }
        if (! $this->db->fieldExists('features', 'quotations')) {
            $this->forge->addColumn('quotations', [
                'features' => ['type' => 'TEXT', 'null' => true, 'after' => 'scope_of_work'],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->fieldExists('features', 'quotations')) {
            $this->forge->dropColumn('quotations', 'features');
        }
        if ($this->db->fieldExists('scope_of_work', 'quotations')) {
            $this->forge->dropColumn('quotations', 'scope_of_work');
        }
    }
}
