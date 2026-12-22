<?php

declare(strict_types=1);

namespace App\Models\Meetings;

use CodeIgniter\Model;

class MeetingSettingModel extends Model
{
    protected $table         = 'crm_meeting_settings';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id',
        'enabled',
        'auto_create_enabled',
        'default_duration_minutes',
        'default_meeting_type',
        'default_title_template',
        'default_description',
        'default_timezone',
        'default_organizer_id',
        'default_google_account_id',
        'working_days_json',
        'work_start_time',
        'work_end_time',
        'break_start_time',
        'break_end_time',
        'buffer_minutes',
        'min_notice_minutes',
        'max_advance_days',
        'enable_email_invitations',
        'enable_whatsapp_notifications',
        'enable_reminders',
        'default_reminder_minutes_json',
        'enable_conflict_detection',
        'enable_auto_followup',
        'enable_calendar_sync',
        'whatsapp_templates_json',
        'last_sync_at',
    ];
}
