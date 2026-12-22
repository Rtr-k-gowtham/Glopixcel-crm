<?php

declare(strict_types=1);

namespace App\Models\Meetings;

use CodeIgniter\Model;

class MeetingParticipantModel extends Model
{
    protected $table         = 'crm_meeting_participants';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id',
        'meeting_id',
        'participant_type',
        'participant_name',
        'email',
        'mobile',
        'whatsapp_opt_in',
        'invitation_status',
        'response_status',
    ];
}
