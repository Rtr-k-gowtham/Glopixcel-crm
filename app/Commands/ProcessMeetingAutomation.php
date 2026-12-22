<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\LeadModel;
use App\Services\Meetings\MeetingAutomationService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ProcessMeetingAutomation extends BaseCommand
{
    protected $group       = 'Meetings';
    protected $name        = 'meetings:process-automation';
    protected $description = 'Evaluate eligible leads with preferred meeting dates against active meeting automation rules.';

    public function run(array $params)
    {
        $leads = model(LeadModel::class)
            ->where('preferred_meeting_date !=', null)
            ->where('preferred_meeting_time !=', null)
            ->findAll(50);

        $svc   = new MeetingAutomationService();
        $total = 0;
        foreach ($leads as $lead) {
            $res    = $svc->evaluateLeadTrigger((int) ($lead['tenant_id'] ?? 1), 'appointment_confirmed', $lead, [], (int) ($lead['assigned_user_id'] ?? 1));
            $total += (int) ($res['executed'] ?? 0);
        }

        CLI::write("Meeting automation sweep finished. Executed: {$total}", 'green');
    }
}
