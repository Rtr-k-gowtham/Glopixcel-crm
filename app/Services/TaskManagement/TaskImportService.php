<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;
use PhpOffice\PhpSpreadsheet\IOFactory;

class TaskImportService
{
    public function parsePreview(string $filePath): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);
        if (count($rows) < 2) {
            return ['ok' => false, 'message' => 'Spreadsheet must contain a header row and at least one task row.'];
        }

        $headers = array_map(static fn ($h): string => trim((string) $h), $rows[0]);
        $dataRows = array_slice($rows, 1, 200);

        $suggestedMap = [];
        foreach ($headers as $idx => $h) {
            $norm = strtolower(preg_replace('/[^a-z0-9]+/', '', $h) ?: '');
            $suggestedMap[$idx] = match (true) {
                str_contains($norm, 'title') || str_contains($norm, 'taskname') => 'title',
                str_contains($norm, 'desc')                                      => 'description',
                str_contains($norm, 'priority')                                  => 'priority',
                str_contains($norm, 'due')                                       => 'due_date',
                str_contains($norm, 'start')                                     => 'planned_start_date',
                str_contains($norm, 'hour') || str_contains($norm, 'est')        => 'estimated_hours',
                str_contains($norm, 'project')                                   => 'project_name',
                str_contains($norm, 'assign') || str_contains($norm, 'email')    => 'assignee_lookup',
                default                                                          => '',
            };
        }

        return [
            'ok'            => true,
            'headers'       => $headers,
            'suggested_map' => $suggestedMap,
            'preview_rows'  => array_slice($dataRows, 0, 20),
            'total_rows'    => count($dataRows),
        ];
    }

    public function executeImport(int $tenantId, string $filePath, array $columnMap, int $userId): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $rows = array_slice($spreadsheet->getActiveSheet()->toArray(null, true, true, false), 1);
        $db = Database::connect();
        $taskService = new TaskService();

        $inserted = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $rIdx => $row) {
            $mapped = [];
            foreach ($columnMap as $colIdx => $field) {
                if ($field === '' || ! array_key_exists((int) $colIdx, $row)) {
                    continue;
                }
                $mapped[$field] = trim((string) ($row[(int) $colIdx] ?? ''));
            }

            if (empty($mapped['title'])) {
                $errors[] = 'Row ' . ($rIdx + 2) . ': Task title is required.';
                $skipped++;
                continue;
            }

            // Duplicate guard by title + due_date in active tasks
            $dupQ = $db->table('tm_tasks')->where('tenant_id', $tenantId)->where('title', $mapped['title'])->where('deleted_at', null);
            if (! empty($mapped['due_date'])) {
                $dupQ->where('due_date', $mapped['due_date']);
            }
            if ($dupQ->countAllResults() > 0) {
                $errors[] = 'Row ' . ($rIdx + 2) . ': Duplicate task title already exists (' . $mapped['title'] . ').';
                $skipped++;
                continue;
            }

            $projectId = null;
            if (! empty($mapped['project_name'])) {
                $proj = $db->table('tm_projects')->where('tenant_id', $tenantId)->groupStart()->where('name', $mapped['project_name'])->orWhere('project_code', $mapped['project_name'])->groupEnd()->get()->getRowArray();
                $projectId = $proj ? (int) $proj['id'] : null;
            }

            $assigneeId = null;
            if (! empty($mapped['assignee_lookup'])) {
                $u = $db->table('users')->where('tenant_id', $tenantId)->groupStart()->where('full_name', $mapped['assignee_lookup'])->orWhere('username', $mapped['assignee_lookup'])->groupEnd()->get()->getRowArray();
                $assigneeId = $u ? (int) $u['id'] : null;
            }

            $res = $taskService->createTask($tenantId, [
                'title'               => $mapped['title'],
                'description'         => $mapped['description'] ?? null,
                'priority'            => in_array($mapped['priority'] ?? '', ['Low', 'Medium', 'High', 'Critical'], true) ? $mapped['priority'] : 'Medium',
                'planned_start_date'  => ! empty($mapped['planned_start_date']) ? date('Y-m-d', strtotime($mapped['planned_start_date'])) : date('Y-m-d'),
                'due_date'            => ! empty($mapped['due_date']) ? date('Y-m-d', strtotime($mapped['due_date'])) : null,
                'estimated_hours'     => (float) ($mapped['estimated_hours'] ?? 0),
                'project_id'          => $projectId,
                'primary_assignee_id' => $assigneeId,
            ], $userId);

            if ($res['ok']) {
                $inserted++;
            } else {
                $errors[] = 'Row ' . ($rIdx + 2) . ': ' . ($res['message'] ?? 'Validation failed');
                $skipped++;
            }
        }

        return ['ok' => true, 'inserted' => $inserted, 'skipped' => $skipped, 'errors' => $errors];
    }
}
