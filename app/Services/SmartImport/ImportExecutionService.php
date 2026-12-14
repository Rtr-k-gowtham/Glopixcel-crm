<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\FollowUpModel;
use App\Models\ImportChangeLogModel;
use App\Models\ImportJobModel;
use App\Models\ImportSessionModel;
use App\Models\ImportStagingRowModel;
use App\Models\LeadModel;
use App\Models\LeadNoteModel;
use App\Services\ActivityLogService;
use App\Services\LeadService;
use CodeIgniter\Database\BaseConnection;
use Config\SmartImport;
use RuntimeException;

class ImportExecutionService
{
    private BaseConnection $db;
    private SmartImport $config;
    private LeadService $leadService;
    private ActivityLogService $activityLog;

    public function __construct()
    {
        $this->db          = db_connect();
        $this->config      = config(SmartImport::class);
        $this->leadService = new LeadService();
        $this->activityLog = new ActivityLogService();
    }

    /**
     * Build pre-import preview summary + field-level before/after diffs for updates.
     *
     * @return array<string, mixed>
     */
    public function buildPreview(int $sessionId): array
    {
        $session = model(ImportSessionModel::class)->find($sessionId);
        if ($session === null) {
            throw new RuntimeException('Import session not found.');
        }

        $stagingMdl = model(ImportStagingRowModel::class);
        $rows       = $stagingMdl->where('import_session_id', $sessionId)->orderBy('id', 'ASC')->findAll();
        $leadModel  = model(LeadModel::class);

        $summary = [
            'total'          => count($rows),
            'valid'          => 0,
            'invalid'        => 0,
            'warnings'       => 0,
            'new_leads'      => 0,
            'to_update'      => 0,
            'skip_duplicate' => 0,
            'excluded'       => 0,
            'manual_review'  => 0,
        ];

        $diffSamples = [];

        foreach ($rows as $row) {
            if ($row['validation_status'] === 'invalid') {
                $summary['invalid']++;
                continue;
            }
            $summary['valid']++;
            if ($row['validation_status'] === 'warning') {
                $summary['warnings']++;
            }

            $action = (string) $row['selected_action'];
            if ($action === 'exclude') {
                $summary['excluded']++;
            } elseif ($action === 'skip') {
                $summary['skip_duplicate']++;
            } elseif ($action === 'manual_review') {
                $summary['manual_review']++;
            } elseif (in_array($action, ['update', 'fill_missing'], true) && ! empty($row['matched_record_id'])) {
                $summary['to_update']++;
                if (count($diffSamples) < 15) {
                    $existing = $leadModel->find((int) $row['matched_record_id']);
                    $norm     = json_decode((string) $row['normalized_data'], true) ?: [];
                    if ($existing !== null) {
                        $diffSamples[] = [
                            'row_id'            => (int) $row['id'],
                            'source_row_number' => (int) $row['source_row_number'],
                            'lead_code'         => $existing['lead_code'],
                            'company_name'      => $existing['company_name'],
                            'action'            => $action,
                            'changes'           => $this->computeFieldDiffs($existing, $norm, $action === 'fill_missing'),
                        ];
                    }
                }
            } else {
                $summary['new_leads']++;
            }
        }

        return [
            'summary'      => $summary,
            'diff_samples' => $diffSamples,
            'import_mode'  => $session['import_mode'],
        ];
    }

    /**
     * Execute staged import in chunks inside DB transactions with idempotency protection.
     *
     * @return array<string, mixed>
     */
    public function execute(int $sessionId, int $actorId, ?int $jobId = null): array
    {
        $sessionMdl = model(ImportSessionModel::class);
        $session    = $sessionMdl->find($sessionId);
        if ($session === null) {
            throw new RuntimeException('Import session not found.');
        }

        if ($session['status'] === 'cancelled') {
            throw new RuntimeException('Import session was cancelled.');
        }

        $stagingMdl = model(ImportStagingRowModel::class);
        $jobMdl     = model(ImportJobModel::class);
        $leadMdl    = model(LeadModel::class);
        $changeMdl  = model(ImportChangeLogModel::class);

        $now = date('Y-m-d H:i:s');
        $sessionMdl->update($sessionId, [
            'status'     => 'importing',
            'started_at' => $session['started_at'] ?: $now,
        ]);

        if ($jobId !== null) {
            $jobMdl->update($jobId, [
                'status'     => 'importing',
                'started_at' => $now,
            ]);
        }

        $totalEligible = $stagingMdl->where('import_session_id', $sessionId)->countAllResults();
        $batchSize     = min(200, max(50, (int) $this->config->chunkSize));

        $inserted = (int) ($session['inserted_rows'] ?? 0);
        $updated  = (int) ($session['updated_rows'] ?? 0);
        $skipped  = (int) ($session['skipped_rows'] ?? 0);
        $failed   = (int) ($session['failed_rows'] ?? 0);

        while (true) {
            // Re-check cancellation between batches
            $freshSession = $sessionMdl->find($sessionId);
            if ($freshSession !== null && $freshSession['status'] === 'cancelled') {
                if ($jobId !== null) {
                    $jobMdl->update($jobId, ['status' => 'cancelled']);
                }
                break;
            }

            $pendingRows = $stagingMdl->where('import_session_id', $sessionId)
                ->whereIn('processing_status', ['pending', 'edited'])
                ->orderBy('id', 'ASC')
                ->findAll($batchSize);

            if ($pendingRows === []) {
                break;
            }

            $this->db->transBegin();
            try {
                foreach ($pendingRows as $row) {
                    // Idempotency guard: if change log already exists for this staging row, skip duplicate write
                    if ($changeMdl->where('import_session_id', $sessionId)->where('staging_row_id', $row['id'])->countAllResults() > 0) {
                        $stagingMdl->update($row['id'], ['processing_status' => 'completed']);
                        continue;
                    }

                    if ($row['validation_status'] === 'invalid') {
                        $failed++;
                        $stagingMdl->update($row['id'], ['processing_status' => 'failed']);
                        continue;
                    }

                    $action = (string) $row['selected_action'];
                    if (in_array($action, ['skip', 'exclude', 'manual_review'], true)) {
                        $skipped++;
                        $stagingMdl->update($row['id'], ['processing_status' => 'skipped']);
                        continue;
                    }

                    $norm = json_decode((string) $row['normalized_data'], true) ?: [];

                    if (in_array($action, ['update', 'fill_missing'], true) && ! empty($row['matched_record_id'])) {
                        $targetId = (int) $row['matched_record_id'];
                        $existing = $leadMdl->find($targetId);
                        if ($existing === null) {
                            $failed++;
                            $stagingMdl->update($row['id'], ['processing_status' => 'failed']);
                            continue;
                        }

                        $updatePayload = [];
                        $editableCols  = ['company_name', 'phone_number', 'contact_person', 'email', 'state_id', 'district_id', 'lead_type_id', 'meeting_type', 'volume_id', 'product_id', 'assigned_user_id'];
                        foreach ($editableCols as $col) {
                            $newVal = $norm[$col] ?? null;
                            if ($newVal === null || $newVal === '') {
                                continue;
                            }
                            if ($action === 'fill_missing' && ! empty($existing[$col])) {
                                continue;
                            }
                            $updatePayload[$col] = $newVal;
                        }

                        if ($updatePayload !== []) {
                            $leadMdl->update($targetId, $updatePayload);
                            $after = $leadMdl->find($targetId);
                            $changeMdl->insert([
                                'import_session_id' => $sessionId,
                                'staging_row_id'    => $row['id'],
                                'entity_type'       => 'leads',
                                'record_id'         => $targetId,
                                'operation'         => 'update',
                                'before_data'       => json_encode($existing, JSON_UNESCAPED_UNICODE),
                                'after_data'        => json_encode($after, JSON_UNESCAPED_UNICODE),
                                'created_at'        => date('Y-m-d H:i:s'),
                            ]);
                            $this->activityLog->log(
                                'leads',
                                'smart_import_updated',
                                "Smart Import ({$session['import_code']}) updated {$existing['lead_code']}",
                                $targetId,
                                $actorId
                            );
                            $updated++;
                        } else {
                            $skipped++;
                        }

                        $stagingMdl->update($row['id'], ['processing_status' => 'completed']);
                        continue;
                    }

                    // Insert new lead using LeadService safe ID generator and validation conventions
                    $leadCode = $this->leadService->generateNextLeadCode();
                    $leadData = [
                        'lead_code'        => $leadCode,
                        'company_name'     => (string) ($norm['company_name'] ?? ''),
                        'phone_number'     => (string) ($norm['phone_number'] ?? ''),
                        'contact_person'   => $norm['contact_person'] ?? null,
                        'email'            => $norm['email'] ?? null,
                        'state_id'         => $norm['state_id'] ?? null,
                        'district_id'      => $norm['district_id'] ?? null,
                        'lead_type_id'     => (int) $norm['lead_type_id'],
                        'meeting_type'     => $norm['meeting_type'] ?? 'Online',
                        'volume_id'        => $norm['volume_id'] ?? null,
                        'product_id'       => $norm['product_id'] ?? null,
                        'assigned_user_id' => $norm['assigned_user_id'] ?? $actorId,
                        'created_by'       => $actorId,
                    ];

                    $newLeadId = (int) $leadMdl->insert($leadData, true);
                    if ($newLeadId <= 0) {
                        throw new RuntimeException('Failed to insert lead during import.');
                    }

                    // Optional Follow-up
                    if (! empty($norm['follow_up_date'])) {
                        model(FollowUpModel::class)->insert([
                            'lead_id'          => $newLeadId,
                            'follow_up_date'   => $norm['follow_up_date'],
                            'follow_up_time'   => $norm['follow_up_time'] ?? null,
                            'assigned_user_id' => $leadData['assigned_user_id'],
                            'status'           => $norm['follow_up_status'] ?? 'Pending',
                            'notes'            => $norm['notes'] ?? null,
                            'created_by'       => $actorId,
                        ]);
                    }

                    // Optional Notes
                    if (! empty($norm['notes'])) {
                        model(LeadNoteModel::class)->insert([
                            'lead_id'    => $newLeadId,
                            'note'       => $norm['notes'],
                            'created_by' => $actorId,
                        ]);
                    }

                    $insertedRow = $leadMdl->find($newLeadId);
                    $changeMdl->insert([
                        'import_session_id' => $sessionId,
                        'staging_row_id'    => $row['id'],
                        'entity_type'       => 'leads',
                        'record_id'         => $newLeadId,
                        'operation'         => 'insert',
                        'before_data'       => null,
                        'after_data'        => json_encode($insertedRow, JSON_UNESCAPED_UNICODE),
                        'created_at'        => date('Y-m-d H:i:s'),
                    ]);

                    $this->activityLog->log(
                        'leads',
                        'smart_import_created',
                        "Smart Import ({$session['import_code']}) created {$leadCode} ({$leadData['company_name']})",
                        $newLeadId,
                        $actorId
                    );

                    $stagingMdl->update($row['id'], ['processing_status' => 'completed']);
                    $inserted++;
                }

                $this->db->transCommit();
            } catch (\Throwable $e) {
                $this->db->transRollback();
                $sessionMdl->update($sessionId, ['status' => 'failed']);
                if ($jobId !== null) {
                    $jobMdl->update($jobId, ['status' => 'failed', 'last_error' => $e->getMessage()]);
                }
                throw $e;
            }

            $processed = $inserted + $updated + $skipped + $failed;
            $progress  = $totalEligible > 0 ? min(100, (int) round(($processed / $totalEligible) * 100)) : 100;

            $sessionMdl->update($sessionId, [
                'inserted_rows' => $inserted,
                'updated_rows'  => $updated,
                'skipped_rows'  => $skipped,
                'failed_rows'   => $failed,
            ]);
            if ($jobId !== null) {
                $jobMdl->update($jobId, [
                    'progress'       => $progress,
                    'processed_rows' => $processed,
                ]);
            }
        }

        $finalSession = $sessionMdl->find($sessionId);
        if ($finalSession !== null && $finalSession['status'] !== 'cancelled') {
            $finalStatus = $failed > 0 ? 'completed_with_errors' : 'completed';
            $doneAt      = date('Y-m-d H:i:s');
            $sessionMdl->update($sessionId, [
                'status'        => $finalStatus,
                'inserted_rows' => $inserted,
                'updated_rows'  => $updated,
                'skipped_rows'  => $skipped,
                'failed_rows'   => $failed,
                'completed_at'  => $doneAt,
            ]);
            if ($jobId !== null) {
                $jobMdl->update($jobId, [
                    'status'       => $finalStatus,
                    'progress'     => 100,
                    'completed_at' => $doneAt,
                ]);
            }
        }

        return $sessionMdl->find($sessionId) ?? [];
    }

    private function computeFieldDiffs(array $existing, array $norm, bool $fillMissingOnly): array
    {
        $fields = [
            'company_name'   => 'Company Name',
            'phone_number'   => 'Phone Number',
            'contact_person' => 'Contact Person',
            'email'          => 'Email ID',
            'meeting_type'   => 'Meeting Type',
        ];
        $diffs = [];
        foreach ($fields as $key => $label) {
            $old = (string) ($existing[$key] ?? '');
            $new = (string) ($norm[$key] ?? '');
            if ($new === '' || ($fillMissingOnly && $old !== '')) {
                continue;
            }
            if ($old !== $new) {
                $diffs[] = ['field' => $label, 'before' => $old ?: '(empty)', 'after' => $new];
            }
        }

        return $diffs;
    }
}
