<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\SmartImport\ImportExecutionService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class ImportProcess extends BaseCommand
{
    protected $group       = 'SmartImport';
    protected $name        = 'import:process';
    protected $description = 'Execute a staged Glopixcel Smart Import session in chunked batches.';
    protected $usage       = 'import:process <sessionId> <actorUserId> [jobId]';

    public function run(array $params): void
    {
        $sessionId = (int) ($params[0] ?? 0);
        $actorId   = (int) ($params[1] ?? 1);
        $jobId     = isset($params[2]) ? (int) $params[2] : null;

        if ($sessionId <= 0) {
            CLI::error('Invalid session ID.');

            return;
        }

        CLI::write("Processing Smart Import session #{$sessionId}...", 'yellow');
        $res = (new ImportExecutionService())->execute($sessionId, $actorId, $jobId);
        CLI::write("Completed status={$res['status']}, inserted={$res['inserted_rows']}, updated={$res['updated_rows']}, skipped={$res['skipped_rows']}, failed={$res['failed_rows']}", 'green');
    }
}
