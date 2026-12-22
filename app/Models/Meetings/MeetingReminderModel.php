<?php

declare(strict_types=1);

namespace App\Models\Meetings;

use CodeIgniter\Model;

class MeetingReminderModel extends Model
{
    protected $table         = 'crm_meeting_reminders';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id',
        'meeting_id',
        'recipient_id',
        'channel',
        'reminder_minutes',
        'scheduled_at',
        'sent_at',
        'status',
        'retry_count',
        'failure_reason',
        'deduplication_key',
    ];
}
