<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateIntegrationTables extends Migration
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

        // 1. Add tenant_id to users if missing
        if (! $this->db->fieldExists('tenant_id', 'users')) {
            $this->forge->addColumn('users', [
                'tenant_id' => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
            ]);
        }

        // 2. Add tenant_id & external attribution columns to leads if missing
        $leadCols = [];
        if (! $this->db->fieldExists('tenant_id', 'leads')) {
            $leadCols['tenant_id'] = ['type' => 'INT', 'constraint' => 11, 'default' => 1];
        }
        if (! $this->db->fieldExists('external_provider', 'leads')) {
            $leadCols['external_provider'] = ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true];
        }
        if (! $this->db->fieldExists('external_record_id', 'leads')) {
            $leadCols['external_record_id'] = ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true];
        }
        if (! $this->db->fieldExists('external_campaign_name', 'leads')) {
            $leadCols['external_campaign_name'] = ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true];
        }
        if (! $this->db->fieldExists('external_form_name', 'leads')) {
            $leadCols['external_form_name'] = ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true];
        }
        if (! $this->db->fieldExists('external_page_name', 'leads')) {
            $leadCols['external_page_name'] = ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true];
        }
        if (! $this->db->fieldExists('external_raw_data', 'leads')) {
            $leadCols['external_raw_data'] = ['type' => 'TEXT', 'null' => true];
        }
        if ($leadCols !== []) {
            $this->forge->addColumn('leads', $leadCols);
        }

        // 3. integrations catalog
        if (! $this->db->tableExists('integrations')) {
            $this->forge->addField([
                'id'          => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'provider'    => ['type' => 'VARCHAR', 'constraint' => 60],
                'name'        => ['type' => 'VARCHAR', 'constraint' => 120],
                'category'    => ['type' => 'VARCHAR', 'constraint' => 60],
                'description' => ['type' => 'VARCHAR', 'constraint' => 255],
                'icon_name'   => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'plug'],
                'status'      => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'active'],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('provider');
            $this->forge->createTable('integrations', true, $attrs);
        }

        // 4. integration_accounts
        if (! $this->db->tableExists('integration_accounts')) {
            $this->forge->addField([
                'id'                  => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'tenant_id'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'integration_id'      => ['type' => 'INT', 'constraint' => 11],
                'account_name'        => ['type' => 'VARCHAR', 'constraint' => 160],
                'external_account_id' => ['type' => 'VARCHAR', 'constraint' => 120],
                'connection_status'   => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'connected'],
                'is_enabled'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'connected_by'        => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'connected_at'        => ['type' => 'DATETIME', 'null' => true],
                'last_synced_at'      => ['type' => 'DATETIME', 'null' => true],
                'created_at'          => ['type' => 'DATETIME', 'null' => true],
                'updated_at'          => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('tenant_id');
            $this->forge->addKey('integration_id');
            $this->forge->addForeignKey('integration_id', 'integrations', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('integration_accounts', true, $attrs);
        }

        // 5. integration_tokens
        if (! $this->db->tableExists('integration_tokens')) {
            $this->forge->addField([
                'id'                      => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'tenant_id'               => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'integration_account_id'  => ['type' => 'INT', 'constraint' => 11],
                'encrypted_access_token'  => ['type' => 'TEXT'],
                'encrypted_refresh_token' => ['type' => 'TEXT', 'null' => true],
                'token_expires_at'        => ['type' => 'DATETIME', 'null' => true],
                'scopes'                  => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'created_at'              => ['type' => 'DATETIME', 'null' => true],
                'updated_at'              => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('integration_account_id');
            $this->forge->addForeignKey('integration_account_id', 'integration_accounts', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('integration_tokens', true, $attrs);
        }

        // 6. integration_settings
        if (! $this->db->tableExists('integration_settings')) {
            $this->forge->addField([
                'id'                     => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'tenant_id'              => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'integration_account_id' => ['type' => 'INT', 'constraint' => 11],
                'settings_json'          => ['type' => 'TEXT', 'null' => true],
                'sync_enabled'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'sync_frequency'         => ['type' => 'INT', 'constraint' => 11, 'default' => 15],
                'last_sync_at'           => ['type' => 'DATETIME', 'null' => true],
                'created_at'             => ['type' => 'DATETIME', 'null' => true],
                'updated_at'             => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('integration_account_id');
            $this->forge->addForeignKey('integration_account_id', 'integration_accounts', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('integration_settings', true, $attrs);
        }

        // 7. integration_sources
        if (! $this->db->tableExists('integration_sources')) {
            $this->forge->addField([
                'id'                     => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'tenant_id'              => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'integration_account_id' => ['type' => 'INT', 'constraint' => 11],
                'source_type'            => ['type' => 'VARCHAR', 'constraint' => 40],
                'external_page_id'       => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'external_page_name'     => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'external_form_id'       => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'spreadsheet_id'         => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'worksheet_name'         => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'last_synced_row'        => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'source_name'            => ['type' => 'VARCHAR', 'constraint' => 200],
                'status'                 => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'active'],
                'created_at'             => ['type' => 'DATETIME', 'null' => true],
                'updated_at'             => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('tenant_id');
            $this->forge->addKey('integration_account_id');
            $this->forge->addKey('external_page_id');
            $this->forge->addKey('external_form_id');
            $this->forge->addForeignKey('integration_account_id', 'integration_accounts', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('integration_sources', true, $attrs);
        }

        // 8. integration_field_mappings
        if (! $this->db->tableExists('integration_field_mappings')) {
            $this->forge->addField([
                'id'                    => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'tenant_id'             => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'integration_source_id' => ['type' => 'INT', 'constraint' => 11],
                'external_field'        => ['type' => 'VARCHAR', 'constraint' => 120],
                'crm_field'             => ['type' => 'VARCHAR', 'constraint' => 80],
                'default_value'         => ['type' => 'VARCHAR', 'constraint' => 180, 'null' => true],
                'is_required'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'created_at'            => ['type' => 'DATETIME', 'null' => true],
                'updated_at'            => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('integration_source_id');
            $this->forge->addForeignKey('integration_source_id', 'integration_sources', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('integration_field_mappings', true, $attrs);
        }

        // 9. integration_sync_logs
        if (! $this->db->tableExists('integration_sync_logs')) {
            $this->forge->addField([
                'id'                     => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'tenant_id'              => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'integration_account_id' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'integration_source_id'  => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'provider'               => ['type' => 'VARCHAR', 'constraint' => 60],
                'external_record_id'     => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
                'crm_record_id'          => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'event_type'             => ['type' => 'VARCHAR', 'constraint' => 60],
                'status'                 => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pending'],
                'error_message'          => ['type' => 'TEXT', 'null' => true],
                'raw_payload'            => ['type' => 'TEXT', 'null' => true],
                'retry_count'            => ['type' => 'INT', 'constraint' => 5, 'default' => 0],
                'next_retry_at'          => ['type' => 'DATETIME', 'null' => true],
                'execution_time_ms'      => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
                'created_at'             => ['type' => 'DATETIME', 'null' => true],
                'updated_at'             => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('tenant_id');
            $this->forge->addKey('provider');
            $this->forge->addKey('status');
            $this->forge->createTable('integration_sync_logs', true, $attrs);
        }

        // 10. integration_webhook_events
        if (! $this->db->tableExists('integration_webhook_events')) {
            $this->forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'provider'          => ['type' => 'VARCHAR', 'constraint' => 60],
                'external_event_id' => ['type' => 'VARCHAR', 'constraint' => 180],
                'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'payload'           => ['type' => 'TEXT'],
                'processing_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pending'],
                'error_message'     => ['type' => 'TEXT', 'null' => true],
                'received_at'       => ['type' => 'DATETIME', 'null' => true],
                'processed_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey(['provider', 'external_event_id']);
            $this->forge->createTable('integration_webhook_events', true, $attrs);
        }

        // 11. integration_oauth_states
        if (! $this->db->tableExists('integration_oauth_states')) {
            $this->forge->addField([
                'id'             => ['type' => 'INT', 'constraint' => 11, 'auto_increment' => true],
                'state_token'    => ['type' => 'VARCHAR', 'constraint' => 120],
                'tenant_id'      => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'user_id'        => ['type' => 'INT', 'constraint' => 11],
                'provider'       => ['type' => 'VARCHAR', 'constraint' => 60],
                'redirect_after' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'expires_at'     => ['type' => 'DATETIME'],
                'created_at'     => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('state_token');
            $this->forge->createTable('integration_oauth_states', true, $attrs);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('integration_oauth_states', true);
        $this->forge->dropTable('integration_webhook_events', true);
        $this->forge->dropTable('integration_sync_logs', true);
        $this->forge->dropTable('integration_field_mappings', true);
        $this->forge->dropTable('integration_sources', true);
        $this->forge->dropTable('integration_settings', true);
        $this->forge->dropTable('integration_tokens', true);
        $this->forge->dropTable('integration_accounts', true);
        $this->forge->dropTable('integrations', true);
    }
}
