<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddUserProfileFields extends Migration
{
    public function up(): void
    {
        $fields = [
            'full_name' => [
                'type'       => 'VARCHAR',
                'constraint' => 120,
                'null'       => true,
                'after'      => 'username',
            ],
            'phone_number' => [
                'type'       => 'VARCHAR',
                'constraint' => 25,
                'null'       => true,
                'after'      => 'full_name',
            ],
            'last_login_at' => [
                'type'  => 'DATETIME',
                'null'  => true,
                'after' => 'last_active',
            ],
        ];

        $this->forge->addColumn('users', $fields);

        if ($this->db->getPlatform() === 'MySQLi') {
            $this->db->query('CREATE INDEX idx_users_active ON users (active)');
            $this->db->query('CREATE INDEX idx_users_phone ON users (phone_number)');
        }
    }

    public function down(): void
    {
        if ($this->db->getPlatform() === 'MySQLi') {
            $this->db->query('DROP INDEX idx_users_active ON users');
            $this->db->query('DROP INDEX idx_users_phone ON users');
        }

        $this->forge->dropColumn('users', ['full_name', 'phone_number', 'last_login_at']);
    }
}
