<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\Integrations\SyncEngineService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class IntegrationSyncWorker extends BaseCommand
{
    protected $group       = 'Integrations';
    protected $name        = 'integrations:sync';
    protected $description = 'Run scheduled Google Sheets / Meta polling and retry failed sync logs.';

    public function run(array $params)
    {
        $res = (new SyncEngineService())->runScheduledSyncs();
        CLI::write("Synced sources: {$res['synced_sources']}, Retried failed logs: {$res['retried']}", 'green');
    }
}
