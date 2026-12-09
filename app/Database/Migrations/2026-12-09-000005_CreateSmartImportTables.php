<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateSmartImportTables extends Migration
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
        $longTextType = $this->db->getPlatform() === 'MySQLi' ? 'LONGTEXT' : 'TEXT';

        // 1. import_mapping_profiles
        $this->forge->addField([
            'id'                     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'profile_name'           => ['type' => 'VARCHAR', 'constraint' => 120],
            'source_system'          => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'file_type'              => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'structural_fingerprint' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'worksheet_config'       => ['type' => 'TEXT', 'null' => true],
            'mapping_config'         => ['type' => 'TEXT', 'null' => true],
            'transformation_config'  => ['type' => 'TEXT', 'null' => true],
            'duplicate_config'       => ['type' => 'TEXT', 'null' => true],
            'master_aliases'         => ['type' => 'TEXT', 'null' => true],
            'import_mode'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'insert_only'],
            'version'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
            'created_by'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'updated_by'             => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'created_at'             => ['type' => 'DATETIME', 'null' => true],
            'updated_at'             => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('structural_fingerprint');
        $this->forge->addKey('created_by');
        $this->forge->addForeignKey('created_by', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('import_mapping_profiles', true, $attrs);

        // 2. import_sessions
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'import_code'        => ['type' => 'VARCHAR', 'constraint' => 30],
            'user_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'original_file_name' => ['type' => 'VARCHAR', 'constraint' => 255],
            'stored_file_path'   => ['type' => 'VARCHAR', 'constraint' => 255],
            'file_type'          => ['type' => 'VARCHAR', 'constraint' => 20],
            'file_size'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'file_checksum'      => ['type' => 'VARCHAR', 'constraint' => 64],
            'detected_encoding'  => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
            'detected_delimiter' => ['type' => 'VARCHAR', 'constraint' => 16, 'null' => true],
            'worksheet_metadata' => ['type' => 'TEXT', 'null' => true],
            'selected_sheets'    => ['type' => 'TEXT', 'null' => true],
            'header_overrides'   => ['type' => 'TEXT', 'null' => true],
            'import_mode'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'insert_only'],
            'matching_key'       => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'phone_number'],
            'duplicate_strategy' => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'skip'],
            'date_format_hint'   => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'status'             => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'uploaded'],
            'total_rows'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'valid_rows'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'warning_rows'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'invalid_rows'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'duplicate_rows'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'inserted_rows'      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'updated_rows'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'skipped_rows'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'failed_rows'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'mapping_profile_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'started_at'         => ['type' => 'DATETIME', 'null' => true],
            'completed_at'       => ['type' => 'DATETIME', 'null' => true],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addUniqueKey('import_code');
        $this->forge->addKey('user_id');
        $this->forge->addKey('status');
        $this->forge->addKey('created_at');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('mapping_profile_id', 'import_mapping_profiles', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('import_sessions', true, $attrs);

        // 3. import_columns
        $this->forge->addField([
            'id'                    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'import_session_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'worksheet_name'        => ['type' => 'VARCHAR', 'constraint' => 120],
            'source_column_index'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'source_header'         => ['type' => 'VARCHAR', 'constraint' => 255],
            'normalized_header'     => ['type' => 'VARCHAR', 'constraint' => 255],
            'detected_data_type'    => ['type' => 'VARCHAR', 'constraint' => 40, 'default' => 'free_text'],
            'type_consistency'      => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => '0.00'],
            'profile_stats'         => ['type' => 'TEXT', 'null' => true],
            'sample_values'         => ['type' => 'TEXT', 'null' => true],
            'destination_field'     => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'matching_score'        => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'mapping_status'        => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'unmapped'],
            'mapping_reason'        => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'candidate_scores'      => ['type' => 'TEXT', 'null' => true],
            'transformation_config' => ['type' => 'TEXT', 'null' => true],
            'default_value'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'is_ignored'            => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'            => ['type' => 'DATETIME', 'null' => true],
            'updated_at'            => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('import_session_id');
        $this->forge->addKey('destination_field');
        $this->forge->addForeignKey('import_session_id', 'import_sessions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('import_columns', true, $attrs);

        // 4. import_staging_rows
        $this->forge->addField([
            'id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'import_session_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'worksheet_name'     => ['type' => 'VARCHAR', 'constraint' => 120],
            'source_row_number'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'raw_data'           => ['type' => $longTextType],
            'mapped_data'        => ['type' => $longTextType, 'null' => true],
            'normalized_data'    => ['type' => $longTextType, 'null' => true],
            'validation_status'  => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pending'],
            'validation_errors'  => ['type' => 'TEXT', 'null' => true],
            'warnings'           => ['type' => 'TEXT', 'null' => true],
            'duplicate_status'   => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'new'],
            'duplicate_score'    => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'matched_record_id'  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'matched_fields'     => ['type' => 'TEXT', 'null' => true],
            'conflicting_fields' => ['type' => 'TEXT', 'null' => true],
            'selected_action'    => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'insert'],
            'processing_status'  => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pending'],
            'idempotency_key'    => ['type' => 'VARCHAR', 'constraint' => 64],
            'created_at'         => ['type' => 'DATETIME', 'null' => true],
            'updated_at'         => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('import_session_id');
        $this->forge->addKey(['import_session_id', 'validation_status']);
        $this->forge->addKey(['import_session_id', 'duplicate_status']);
        $this->forge->addKey(['import_session_id', 'processing_status']);
        $this->forge->addUniqueKey(['import_session_id', 'idempotency_key']);
        $this->forge->addForeignKey('import_session_id', 'import_sessions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('import_staging_rows', true, $attrs);

        // 5. import_field_aliases
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'source_alias'      => ['type' => 'VARCHAR', 'constraint' => 120],
            'normalized_alias'  => ['type' => 'VARCHAR', 'constraint' => 120],
            'destination_field' => ['type' => 'VARCHAR', 'constraint' => 80],
            'language'          => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'en'],
            'scope'             => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'personal'],
            'user_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approval_count'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 1],
            'rejection_count'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'status'            => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'approved'],
            'last_approved_at'  => ['type' => 'DATETIME', 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('normalized_alias');
        $this->forge->addKey('destination_field');
        $this->forge->addKey('scope');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('import_field_aliases', true, $attrs);

        // 6. import_master_mappings
        $this->forge->addField([
            'id'                    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'master_type'           => ['type' => 'VARCHAR', 'constraint' => 40],
            'source_value'          => ['type' => 'VARCHAR', 'constraint' => 150],
            'normalized_value'      => ['type' => 'VARCHAR', 'constraint' => 150],
            'destination_master_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'destination_label'     => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
            'profile_id'            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'approved_by'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'status'                => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'approved'],
            'created_at'            => ['type' => 'DATETIME', 'null' => true],
            'updated_at'            => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey(['master_type', 'normalized_value']);
        $this->forge->addForeignKey('profile_id', 'import_mapping_profiles', 'id', 'SET NULL', 'SET NULL');
        $this->forge->addForeignKey('approved_by', 'users', 'id', 'SET NULL', 'SET NULL');
        $this->forge->createTable('import_master_mappings', true, $attrs);

        // 7. import_change_logs
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'import_session_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'staging_row_id'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'entity_type'       => ['type' => 'VARCHAR', 'constraint' => 40],
            'record_id'         => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'operation'         => ['type' => 'VARCHAR', 'constraint' => 20],
            'before_data'       => ['type' => 'TEXT', 'null' => true],
            'after_data'        => ['type' => 'TEXT', 'null' => true],
            'rolled_back'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('import_session_id');
        $this->forge->addKey(['entity_type', 'record_id']);
        $this->forge->addForeignKey('import_session_id', 'import_sessions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('import_change_logs', true, $attrs);

        // 8. import_jobs
        $this->forge->addField([
            'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'import_session_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
            'status'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'queued'],
            'progress'          => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
            'total_rows'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'processed_rows'    => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'batch_size'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 500],
            'retry_count'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'default' => 0],
            'last_error'        => ['type' => 'TEXT', 'null' => true],
            'started_at'        => ['type' => 'DATETIME', 'null' => true],
            'completed_at'      => ['type' => 'DATETIME', 'null' => true],
            'created_at'        => ['type' => 'DATETIME', 'null' => true],
            'updated_at'        => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addPrimaryKey('id');
        $this->forge->addKey('import_session_id');
        $this->forge->addKey('status');
        $this->forge->addForeignKey('import_session_id', 'import_sessions', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('import_jobs', true, $attrs);
    }

    public function down(): void
    {
        $this->forge->dropTable('import_jobs', true);
        $this->forge->dropTable('import_change_logs', true);
        $this->forge->dropTable('import_master_mappings', true);
        $this->forge->dropTable('import_field_aliases', true);
        $this->forge->dropTable('import_staging_rows', true);
        $this->forge->dropTable('import_columns', true);
        $this->forge->dropTable('import_sessions', true);
        $this->forge->dropTable('import_mapping_profiles', true);
    }
}
