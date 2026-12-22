<?php

declare(strict_types=1);

namespace App\Models\Meetings;

use CodeIgniter\Model;

class MeetingNotificationLogModel extends Model
{
    protected $table         = 'crm_meeting_notification_logs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'tenant_id',
        'meeting_id',
        'channel',
        'recipient',
        'template_name',
        'external_message_id',
        'delivery_status',
        'retry_count',
        'error_message',
        'payload_json',
        'sent_at',
        'created_at',
    ];
}
