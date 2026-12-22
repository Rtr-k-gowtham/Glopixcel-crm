<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Meetings\MeetingReminderService;
use App\Services\Meetings\MeetingSyncService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ProcessMeetingQueue extends BaseCommand
{
    protected $group       = 'Meetings';
    protected $name        = 'meetings:process-queue';
    protected $description = 'Run unified meeting background cycle: reminders, pending Meet retries, and Calendar sync.';

    public function run(array $params)
    {
        $rem  = (new MeetingReminderService())->processDueReminders(100);
        $sync = (new MeetingSyncService())->syncConnectedAccounts();
        $ret  = (new MeetingSyncService())->retryPendingConferences();

        CLI::write('Meeting queue finished: ' . json_encode([
            'reminders'   => $rem,
            'sync'        => $sync,
            'conferences' => $ret,
        ]), 'green');
    }
}
