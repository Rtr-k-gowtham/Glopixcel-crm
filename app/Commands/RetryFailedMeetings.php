<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Meetings\MeetingSyncService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class RetryFailedMeetings extends BaseCommand
{
    protected $group       = 'Meetings';
    protected $name        = 'meetings:retry-failed';
    protected $description = 'Retry pending Google Meet link generation and failed Google Calendar synchronizations.';

    public function run(array $params)
    {
        $stats = (new MeetingSyncService())->retryPendingConferences();
        CLI::write('Retry pending conferences: ' . json_encode($stats), 'green');
    }
}
