<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Meetings\MeetingReminderService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ProcessMeetingReminders extends BaseCommand
{
    protected $group       = 'Meetings';
    protected $name        = 'meetings:process-reminders';
    protected $description = 'Dispatch due Google Meet / CRM meeting reminders across in-app, WhatsApp, and Email channels.';

    public function run(array $params)
    {
        $stats = (new MeetingReminderService())->processDueReminders(100);
        CLI::write('Meeting reminders processed: ' . json_encode($stats), 'green');
    }
}
