<?php

declare(strict_types=1);

namespace App\Models\Meetings;

use CodeIgniter\Model;

class CrmMeetingModel extends Model
{
    protected $table          = 'crm_meetings';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'tenant_id',
        'meeting_number',
        'legacy_meeting_id',
        'lead_id',
        'organizer_id',
        'assigned_user_id',
        'google_account_id',
        'meeting_title',
        'meeting_type',
        'meeting_mode',
        'meeting_location',
        'meeting_description',
        'internal_notes',
        'client_feedback',
        'next_action',
        'start_datetime',
        'end_datetime',
        'timezone',
        'duration_minutes',
        'actual_duration_minutes',
        'google_calendar_id',
        'google_event_id',
        'google_conference_id',
        'conference_request_id',
        'google_meet_link',
        'google_calendar_link',
        'conference_status',
        'conference_error',
        'meeting_status',
        'meeting_outcome',
        'sync_status',
        'idempotency_key',
        'cancellation_reason',
        'next_followup_at',
        'created_by',
        'updated_by',
    ];
}
