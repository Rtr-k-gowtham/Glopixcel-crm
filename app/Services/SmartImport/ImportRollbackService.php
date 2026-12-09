<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\ImportChangeLogModel;
use App\Models\ImportSessionModel;
use App\Models\LeadModel;
use App\Services\ActivityLogService;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class ImportRollbackService
{
    private BaseConnection $db;
    private ActivityLogService $activityLog;

    public function __construct()
    {
        $this->db          = db_connect();
        $this->activityLog = new ActivityLogService();
    }

    /**
     * Inspect change logs and detect records modified post-import or having dependent follow-ups/meetings/notes.
     *
     * @return array{
     *     eligible_inserts: int,
     *     eligible_updates: int,
     *     conflicts: list<array<string, mixed>>,
     *     can_rollback: bool
     * }
     */
    public function previewRollback(int $sessionId): array
    {
        $session = model(ImportSessionModel::class)->find($sessionId);
        if ($session === null) {
            throw new RuntimeException('Import session not found.');
        }

        $logs      = model(ImportChangeLogModel::class)->where('import_session_id', $sessionId)->where('rolled_back', 0)->findAll();
        $leadMdl   = model(LeadModel::class);
        $eligibleI = 0;
        $eligibleU = 0;
        $conflicts = [];

        foreach ($logs as $log) {
            if ($log['entity_type'] !== 'leads') {
                continue;
            }
            $leadId = (int) $log['record_id'];
            $lead   = $leadMdl->find($leadId);

            if ($lead === null) {
                $conflicts[] = ['record_id' => $leadId, 'reason' => 'Lead was already deleted manually.'];
                continue;
            }

            if ($log['operation'] === 'insert') {
                $stagingRow = ! empty($log['staging_row_id'])
                    ? $this->db->table('import_staging_rows')->select('normalized_data')->where('id', (int) $log['staging_row_id'])->get()->getRowArray()
                    : null;
                $norm = $stagingRow ? (json_decode((string) ($stagingRow['normalized_data'] ?? '{}'), true) ?: []) : [];
                $importedFuCount   = ! empty($norm['follow_up_date']) ? 1 : 0;
                $importedNoteCount = ! empty($norm['notes']) ? 1 : 0;

                $fuCount   = $this->db->table('follow_ups')->where('lead_id', $leadId)->countAllResults();
                $mtCount   = $this->db->table('meetings')->where('lead_id', $leadId)->countAllResults();
                $noteCount = $this->db->table('lead_notes')->where('lead_id', $leadId)->countAllResults();
                $modified  = strtotime((string) $lead['updated_at']) > (strtotime((string) $log['created_at']) + 2);

                if ($fuCount > $importedFuCount || $mtCount > 0 || $noteCount > $importedNoteCount || $modified) {
                    $conflicts[] = [
                        'record_id' => $leadId,
                        'lead_code' => $lead['lead_code'],
                        'company'   => $lead['company_name'],
                        'reason'    => 'Modified or has dependent CRM activities added after import.',
                    ];
                } else {
                    $eligibleI++;
                }
            } elseif ($log['operation'] === 'update') {
                $modified = strtotime((string) $lead['updated_at']) > (strtotime((string) $log['created_at']) + 2);
                if ($modified) {
                    $conflicts[] = [
                        'record_id' => $leadId,
                        'lead_code' => $lead['lead_code'],
                        'company'   => $lead['company_name'],
                        'reason'    => 'Record was modified manually after import.',
                    ];
                } else {
                    $eligibleU++;
                }
            }
        }

        return [
            'eligible_inserts' => $eligibleI,
            'eligible_updates' => $eligibleU,
            'conflicts'        => $conflicts,
            'can_rollback'     => ($eligibleI + $eligibleU) > 0,
        ];
    }

    /**
     * Safely roll back eligible inserted/updated records while preserving conflicted records.
     *
     * @return array<string, int>
     */
    public function executeRollback(int $sessionId, int $actorId): array
    {
        $sessionMdl = model(ImportSessionModel::class);
        $session    = $sessionMdl->find($sessionId);
        if ($session === null) {
            throw new RuntimeException('Import session not found.');
        }

        $preview = $this->previewRollback($sessionId);
        $conflictIds = array_flip(array_column($preview['conflicts'], 'record_id'));

        $changeMdl = model(ImportChangeLogModel::class);
        $leadMdl   = model(LeadModel::class);
        $logs      = $changeMdl->where('import_session_id', $sessionId)->where('rolled_back', 0)->findAll();

        $revertedInserts = 0;
        $revertedUpdates = 0;

        $this->db->transBegin();
        try {
            foreach ($logs as $log) {
                $leadId = (int) $log['record_id'];
                if ($log['entity_type'] !== 'leads' || isset($conflictIds[$leadId])) {
                    continue;
                }

                if ($log['operation'] === 'insert') {
                    $leadMdl->delete($leadId);
                    $changeMdl->update($log['id'], ['rolled_back' => 1]);
                    $revertedInserts++;
                } elseif ($log['operation'] === 'update' && ! empty($log['before_data'])) {
                    $before = json_decode((string) $log['before_data'], true);
                    if (is_array($before)) {
                        unset($before['id'], $before['created_at'], $before['deleted_at']);
                        $leadMdl->update($leadId, $before);
                        $changeMdl->update($log['id'], ['rolled_back' => 1]);
                        $revertedUpdates++;
                    }
                }
            }

            $sessionMdl->update($sessionId, ['status' => 'rolled_back']);
            $this->activityLog->log(
                'smart_import',
                'rollback',
                "Rolled back {$session['import_code']} (reverted {$revertedInserts} inserts, {$revertedUpdates} updates; preserved " . count($conflictIds) . " conflicted)",
                null,
                $actorId
            );
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'reverted_inserts'  => $revertedInserts,
            'reverted_updates'  => $revertedUpdates,
            'preserved_conflicts' => count($conflictIds),
        ];
    }
}
