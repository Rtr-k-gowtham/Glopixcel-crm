<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateGoogleMeetAutomationTables extends Migration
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

        // 0. Optional lead preference & WhatsApp eligibility fields on leads
        $leadCols = [];
        if (! $this->db->fieldExists('whatsapp_number', 'leads')) {
            $leadCols['whatsapp_number'] = ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true];
        }
        if (! $this->db->fieldExists('whatsapp_opt_in', 'leads')) {
            $leadCols['whatsapp_opt_in'] = ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0];
        }
        if (! $this->db->fieldExists('preferred_meeting_date', 'leads')) {
            $leadCols['preferred_meeting_date'] = ['type' => 'DATE', 'null' => true];
        }
        if (! $this->db->fieldExists('preferred_meeting_time', 'leads')) {
            $leadCols['preferred_meeting_time'] = ['type' => 'TIME', 'null' => true];
        }
        if ($leadCols !== []) {
            $this->forge->addColumn('leads', $leadCols);
        }

        // 1. crm_google_accounts (OAuth 2.0 per-user or Workspace Service Account with DWD)
        if (! $this->db->tableExists('crm_google_accounts')) {
            $this->forge->addField([
                'id'                        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'                 => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'user_id'                   => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'google_email'              => ['type' => 'VARCHAR', 'constraint' => 190],
                'authentication_type'       => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'oauth2'],
                'impersonated_email'        => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
                'encrypted_refresh_token'   => ['type' => 'TEXT', 'null' => true],
                'encrypted_access_token'    => ['type' => 'TEXT', 'null' => true],
                'encrypted_service_json'    => ['type' => 'LONGTEXT', 'null' => true],
                'service_account_json_path' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'token_expiry'              => ['type' => 'DATETIME', 'null' => true],
                'calendar_id'               => ['type' => 'VARCHAR', 'constraint' => 190, 'default' => 'primary'],
                'scopes'                    => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'meet_enabled'              => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'is_default'                => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'connection_status'         => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'connected'],
                'last_error'                => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'last_sync_at'              => ['type' => 'DATETIME', 'null' => true],
                'sync_token'                => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'created_at'                => ['type' => 'DATETIME', 'null' => true],
                'updated_at'                => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['tenant_id', 'connection_status']);
            $this->forge->addKey(['tenant_id', 'user_id']);
            $this->forge->addKey('google_email');
            $this->forge->createTable('crm_google_accounts', true, $attrs);
        }

        // 2. crm_meeting_settings (Tenant-level Enterprise Google Meet & Booking Configuration)
        if (! $this->db->tableExists('crm_meeting_settings')) {
            $this->forge->addField([
                'id'                            => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'                     => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'enabled'                       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'auto_create_enabled'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'default_duration_minutes'      => ['type' => 'INT', 'constraint' => 11, 'default' => 30],
                'default_meeting_type'          => ['type' => 'VARCHAR', 'constraint' => 60, 'default' => 'Product Demo'],
                'default_title_template'        => ['type' => 'VARCHAR', 'constraint' => 255, 'default' => '{{meeting_type}} - {{company_name}}'],
                'default_description'           => ['type' => 'TEXT', 'null' => true],
                'default_timezone'              => ['type' => 'VARCHAR', 'constraint' => 64, 'default' => 'Asia/Kolkata'],
                'default_organizer_id'          => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'default_google_account_id'     => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'working_days_json'             => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => '[1,2,3,4,5,6]'],
                'work_start_time'               => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '09:30'],
                'work_end_time'                 => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '18:30'],
                'break_start_time'              => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '13:00'],
                'break_end_time'                => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => '14:00'],
                'buffer_minutes'                => ['type' => 'INT', 'constraint' => 11, 'default' => 15],
                'min_notice_minutes'            => ['type' => 'INT', 'constraint' => 11, 'default' => 30],
                'max_advance_days'              => ['type' => 'INT', 'constraint' => 11, 'default' => 30],
                'enable_email_invitations'      => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'enable_whatsapp_notifications' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'enable_reminders'              => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'default_reminder_minutes_json' => ['type' => 'VARCHAR', 'constraint' => 120, 'default' => '[1440,60,15]'],
                'enable_conflict_detection'     => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'enable_auto_followup'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'enable_calendar_sync'          => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'whatsapp_templates_json'       => ['type' => 'TEXT', 'null' => true],
                'last_sync_at'                  => ['type' => 'DATETIME', 'null' => true],
                'created_at'                    => ['type' => 'DATETIME', 'null' => true],
                'updated_at'                    => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('tenant_id');
            $this->forge->createTable('crm_meeting_settings', true, $attrs);
        }

        // 3. crm_meetings (Enterprise Google Meet + Offline Meeting Management)
        if (! $this->db->tableExists('crm_meetings')) {
            $this->forge->addField([
                'id'                      => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'               => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'meeting_number'          => ['type' => 'VARCHAR', 'constraint' => 40],
                'legacy_meeting_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'lead_id'                 => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'organizer_id'            => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'assigned_user_id'        => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'google_account_id'       => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'meeting_title'           => ['type' => 'VARCHAR', 'constraint' => 255],
                'meeting_type'            => ['type' => 'VARCHAR', 'constraint' => 80, 'default' => 'Product Demo'],
                'meeting_mode'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Google Meet'],
                'meeting_location'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'meeting_description'     => ['type' => 'TEXT', 'null' => true],
                'internal_notes'          => ['type' => 'TEXT', 'null' => true],
                'client_feedback'         => ['type' => 'TEXT', 'null' => true],
                'next_action'             => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'start_datetime'          => ['type' => 'DATETIME'],
                'end_datetime'            => ['type' => 'DATETIME'],
                'timezone'                => ['type' => 'VARCHAR', 'constraint' => 64, 'default' => 'Asia/Kolkata'],
                'duration_minutes'        => ['type' => 'INT', 'constraint' => 11, 'default' => 30],
                'actual_duration_minutes' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'google_calendar_id'      => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
                'google_event_id'         => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
                'google_conference_id'    => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
                'conference_request_id'   => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'google_meet_link'        => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'google_calendar_link'    => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'conference_status'       => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
                'conference_error'        => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'meeting_status'          => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Scheduled'],
                'meeting_outcome'         => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
                'sync_status'             => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
                'idempotency_key'         => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'cancellation_reason'     => ['type' => 'TEXT', 'null' => true],
                'next_followup_at'        => ['type' => 'DATETIME', 'null' => true],
                'created_by'              => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'updated_by'              => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'              => ['type' => 'DATETIME', 'null' => true],
                'updated_at'              => ['type' => 'DATETIME', 'null' => true],
                'deleted_at'              => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('meeting_number');
            $this->forge->addUniqueKey(['tenant_id', 'idempotency_key']);
            $this->forge->addKey(['tenant_id', 'meeting_status', 'start_datetime']);
            $this->forge->addKey(['tenant_id', 'organizer_id', 'start_datetime']);
            $this->forge->addKey('lead_id');
            $this->forge->addKey('google_event_id');
            $this->forge->addForeignKey('lead_id', 'leads', 'id', 'CASCADE', 'CASCADE');
            $this->forge->addForeignKey('google_account_id', 'crm_google_accounts', 'id', 'SET NULL', 'CASCADE');
            $this->forge->createTable('crm_meetings', true, $attrs);
        }

        // 4. crm_meeting_participants
        if (! $this->db->tableExists('crm_meeting_participants')) {
            $this->forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'meeting_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'participant_type'  => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'client'],
                'participant_name'  => ['type' => 'VARCHAR', 'constraint' => 160],
                'email'             => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
                'mobile'            => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'whatsapp_opt_in'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'invitation_status' => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pending'],
                'response_status'   => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'needsAction'],
                'created_at'        => ['type' => 'DATETIME', 'null' => true],
                'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('meeting_id');
            $this->forge->addForeignKey('meeting_id', 'crm_meetings', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('crm_meeting_participants', true, $attrs);
        }

        // 5. crm_meeting_reminders
        if (! $this->db->tableExists('crm_meeting_reminders')) {
            $this->forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'meeting_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'recipient_id'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'channel'           => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'in_app'],
                'reminder_minutes'  => ['type' => 'INT', 'constraint' => 11, 'default' => 30],
                'scheduled_at'      => ['type' => 'DATETIME'],
                'sent_at'           => ['type' => 'DATETIME', 'null' => true],
                'status'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'Pending'],
                'retry_count'       => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
                'failure_reason'    => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'deduplication_key' => ['type' => 'VARCHAR', 'constraint' => 160],
                'created_at'        => ['type' => 'DATETIME', 'null' => true],
                'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('deduplication_key');
            $this->forge->addKey(['status', 'scheduled_at']);
            $this->forge->addKey('meeting_id');
            $this->forge->addForeignKey('meeting_id', 'crm_meetings', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('crm_meeting_reminders', true, $attrs);
        }

        // 6. crm_meeting_logs
        if (! $this->db->tableExists('crm_meeting_logs')) {
            $this->forge->addField([
                'id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'    => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'meeting_id'   => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'action'       => ['type' => 'VARCHAR', 'constraint' => 60],
                'old_values'   => ['type' => 'TEXT', 'null' => true],
                'new_values'   => ['type' => 'TEXT', 'null' => true],
                'performed_by' => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'   => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey('meeting_id');
            $this->forge->addForeignKey('meeting_id', 'crm_meetings', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('crm_meeting_logs', true, $attrs);
        }

        // 7. crm_meeting_automation_rules
        if (! $this->db->tableExists('crm_meeting_automation_rules')) {
            $this->forge->addField([
                'id'              => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'       => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'rule_name'       => ['type' => 'VARCHAR', 'constraint' => 160],
                'trigger_type'    => ['type' => 'VARCHAR', 'constraint' => 60],
                'conditions_json' => ['type' => 'TEXT', 'null' => true],
                'actions_json'    => ['type' => 'TEXT', 'null' => true],
                'priority'        => ['type' => 'INT', 'constraint' => 11, 'default' => 10],
                'is_active'       => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 1],
                'created_by'      => ['type' => 'INT', 'constraint' => 11, 'null' => true],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
                'updated_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['tenant_id', 'trigger_type', 'is_active']);
            $this->forge->createTable('crm_meeting_automation_rules', true, $attrs);
        }

        // 8. crm_meeting_automation_executions (idempotency guard against duplicate triggers)
        if (! $this->db->tableExists('crm_meeting_automation_executions')) {
            $this->forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'rule_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'lead_id'           => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'trigger_event'     => ['type' => 'VARCHAR', 'constraint' => 60],
                'execution_status'  => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'success'],
                'deduplication_key' => ['type' => 'VARCHAR', 'constraint' => 180],
                'meeting_id'        => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'message'           => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'executed_at'       => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('deduplication_key');
            $this->forge->addKey(['tenant_id', 'rule_id']);
            $this->forge->addForeignKey('rule_id', 'crm_meeting_automation_rules', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('crm_meeting_automation_executions', true, $attrs);
        }

        // 9. crm_meeting_notification_logs
        if (! $this->db->tableExists('crm_meeting_notification_logs')) {
            $this->forge->addField([
                'id'                  => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'           => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'meeting_id'          => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'channel'             => ['type' => 'VARCHAR', 'constraint' => 30],
                'recipient'           => ['type' => 'VARCHAR', 'constraint' => 190],
                'template_name'       => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
                'external_message_id' => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
                'delivery_status'     => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'pending'],
                'retry_count'         => ['type' => 'INT', 'constraint' => 11, 'default' => 0],
                'error_message'       => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
                'payload_json'        => ['type' => 'TEXT', 'null' => true],
                'sent_at'             => ['type' => 'DATETIME', 'null' => true],
                'created_at'          => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addKey(['meeting_id', 'channel']);
            $this->forge->addKey('external_message_id');
            $this->forge->addForeignKey('meeting_id', 'crm_meetings', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('crm_meeting_notification_logs', true, $attrs);
        }

        // 10. crm_google_calendar_channels (Two-way Google Calendar Watch channels)
        if (! $this->db->tableExists('crm_google_calendar_channels')) {
            $this->forge->addField([
                'id'                => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'tenant_id'         => ['type' => 'INT', 'constraint' => 11, 'default' => 1],
                'google_account_id' => ['type' => 'INT', 'constraint' => 11, 'unsigned' => true],
                'channel_id'        => ['type' => 'VARCHAR', 'constraint' => 120],
                'resource_id'       => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
                'calendar_id'       => ['type' => 'VARCHAR', 'constraint' => 190, 'default' => 'primary'],
                'webhook_token'     => ['type' => 'VARCHAR', 'constraint' => 120],
                'expiration_at'     => ['type' => 'DATETIME', 'null' => true],
                'status'            => ['type' => 'VARCHAR', 'constraint' => 30, 'default' => 'active'],
                'created_at'        => ['type' => 'DATETIME', 'null' => true],
                'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            ]);
            $this->forge->addPrimaryKey('id');
            $this->forge->addUniqueKey('channel_id');
            $this->forge->addForeignKey('google_account_id', 'crm_google_accounts', 'id', 'CASCADE', 'CASCADE');
            $this->forge->createTable('crm_google_calendar_channels', true, $attrs);
        }

        // Register google_meet & activate whatsapp_cloud in existing integrations catalog
        if ($this->db->tableExists('integrations')) {
            $now = date('Y-m-d H:i:s');
            $gm  = $this->db->table('integrations')->where('provider', 'google_meet')->get()->getRowArray();
            if ($gm === null) {
                $this->db->table('integrations')->insert([
                    'provider'    => 'google_meet',
                    'name'        => 'Google Meet & Calendar',
                    'category'    => 'Google Workspace',
                    'description' => 'Automated Google Meet link generation, FreeBusy scheduling, and 2-way Google Calendar sync.',
                    'icon_name'   => 'video',
                    'status'      => 'active',
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            }
            $this->db->table('integrations')->where('provider', 'whatsapp_cloud')->update([
                'status'     => 'active',
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('crm_google_calendar_channels', true);
        $this->forge->dropTable('crm_meeting_notification_logs', true);
        $this->forge->dropTable('crm_meeting_automation_executions', true);
        $this->forge->dropTable('crm_meeting_automation_rules', true);
        $this->forge->dropTable('crm_meeting_logs', true);
        $this->forge->dropTable('crm_meeting_reminders', true);
        $this->forge->dropTable('crm_meeting_participants', true);
        $this->forge->dropTable('crm_meetings', true);
        $this->forge->dropTable('crm_meeting_settings', true);
        $this->forge->dropTable('crm_google_accounts', true);

        foreach (['whatsapp_number', 'whatsapp_opt_in', 'preferred_meeting_date', 'preferred_meeting_time'] as $col) {
            if ($this->db->fieldExists($col, 'leads')) {
                $this->forge->dropColumn('leads', $col);
            }
        }
    }
}
