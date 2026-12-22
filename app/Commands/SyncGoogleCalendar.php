<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Meetings\MeetingSyncService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SyncGoogleCalendar extends BaseCommand
{
    protected $group       = 'Meetings';
    protected $name        = 'meetings:sync-calendar';
    protected $description = 'Synchronize CRM-linked Google Calendar events & RSVPs incrementally.';

    public function run(array $params)
    {
        $stats = (new MeetingSyncService())->syncConnectedAccounts();
        CLI::write('Google Calendar sync complete: ' . json_encode($stats), 'green');
    }
}
