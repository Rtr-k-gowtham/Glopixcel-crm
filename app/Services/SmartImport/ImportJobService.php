<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\ImportJobModel;
use App\Models\ImportSessionModel;
use App\Models\ImportStagingRowModel;
use Config\SmartImport;

class ImportJobService
{
    public function dispatchOrRun(int $sessionId, int $actorId): array
    {
        $session = model(ImportSessionModel::class)->find($sessionId);
        if ($session === null) {
            throw new \RuntimeException('Import session not found.');
        }

        $jobMdl  = model(ImportJobModel::class);
        $cfg     = config(SmartImport::class);
        $total   = (int) $session['total_rows'];
        $jobId   = (int) $jobMdl->insert([
            'import_session_id' => $sessionId,
            'status'            => 'queued',
            'progress'          => 0,
            'total_rows'        => $total,
            'processed_rows'    => 0,
            'batch_size'        => $cfg->chunkSize,
            'retry_count'       => 0,
        ], true);

        // For larger files (> 500 rows), spawn background Spark CLI worker when shell exec is available;
        // otherwise execute chunked batches cleanly in-process.
        if ($total > $cfg->chunkSize && function_exists('proc_open')) {
            $php = PHP_BINARY;
            $cmd = escapeshellarg($php) . ' ' . escapeshellarg(ROOTPATH . 'spark') . ' import:process ' . $sessionId . ' ' . $actorId . ' ' . $jobId;
            if (DIRECTORY_SEPARATOR === '\\') {
                @pclose(@popen('start /B "" ' . $cmd, 'r'));
            } else {
                @exec($cmd . ' > /dev/null 2>&1 &');
            }

            return [
                'async'   => true,
                'job_id'  => $jobId,
                'session' => model(ImportSessionModel::class)->find($sessionId),
            ];
        }

        $final = (new ImportExecutionService())->execute($sessionId, $actorId, $jobId);

        return [
            'async'   => false,
            'job_id'  => $jobId,
            'session' => $final,
        ];
    }

    public function retryFailed(int $sessionId, int $actorId): array
    {
        $stagingMdl = model(ImportStagingRowModel::class);
        $stagingMdl->where('import_session_id', $sessionId)
            ->where('processing_status', 'failed')
            ->where('validation_status !=', 'invalid')
            ->set(['processing_status' => 'pending'])
            ->update();

        $jobMdl = model(ImportJobModel::class);
        $latest = $jobMdl->where('import_session_id', $sessionId)->orderBy('id', 'DESC')->first();
        if ($latest !== null) {
            $jobMdl->update($latest['id'], ['retry_count' => ((int) $latest['retry_count']) + 1]);
        }

        return $this->dispatchOrRun($sessionId, $actorId);
    }
}
