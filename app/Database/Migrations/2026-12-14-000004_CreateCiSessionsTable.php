<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateCiSessionsTable extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('ci_sessions')) {
            return;
        }

        $driver = strtolower((string) $this->db->DBDriver);
        if ($driver === 'sqlite3') {
            $this->db->query("
                CREATE TABLE IF NOT EXISTS ci_sessions (
                    id VARCHAR(128) NOT NULL PRIMARY KEY,
                    ip_address VARCHAR(45) NOT NULL,
                    timestamp DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
                    data BLOB NOT NULL
                )
            ");
            $this->db->query('CREATE INDEX IF NOT EXISTS ci_sessions_timestamp ON ci_sessions (timestamp)');
        } else {
            $this->db->query("
                CREATE TABLE IF NOT EXISTS `ci_sessions` (
                    `id` VARCHAR(128) NOT NULL,
                    `ip_address` VARCHAR(45) NOT NULL,
                    `timestamp` TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
                    `data` MEDIUMBLOB NOT NULL,
                    PRIMARY KEY (`id`),
                    KEY `ci_sessions_timestamp` (`timestamp`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('ci_sessions', true);
    }
}
