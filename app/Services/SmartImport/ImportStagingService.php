<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\ImportColumnModel;
use App\Models\ImportSessionModel;
use App\Models\ImportStagingRowModel;
use Config\SmartImport;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

class ImportStagingService
{
    private SmartImport $config;
    private SpreadsheetAnalyzerService $analyzer;
    private ImportFileService $fileSvc;

    public function __construct()
    {
        $this->config   = config(SmartImport::class);
        $this->analyzer = new SpreadsheetAnalyzerService();
        $this->fileSvc  = new ImportFileService();
    }

    /**
     * Load selected worksheets chunk-by-chunk into import_staging_rows.
     */
    public function stageSelectedSheets(int $sessionId): int
    {
        $sessionModel = model(ImportSessionModel::class);
        $session      = $sessionModel->find($sessionId);
        if ($session === null) {
            throw new RuntimeException('Import session not found.');
        }

        $filePath = $this->fileSvc->getSessionFilePath($session);
        if (! is_file($filePath)) {
            throw new RuntimeException('Source spreadsheet file no longer exists.');
        }

        $wsMeta         = json_decode((string) ($session['worksheet_metadata'] ?? '{}'), true) ?: [];
        $selectedSheets = json_decode((string) ($session['selected_sheets'] ?? '[]'), true) ?: [];
        $overrides      = json_decode((string) ($session['header_overrides'] ?? '{}'), true) ?: [];
        $includeHidden  = ! empty($overrides['include_hidden']);

        $columns        = model(ImportColumnModel::class)->where('import_session_id', $sessionId)->findAll();
        $colsBySheet    = [];
        foreach ($columns as $c) {
            $colsBySheet[$c['worksheet_name']][(int) $c['source_column_index']] = (string) $c['source_header'];
        }

        $stagingMdl = model(ImportStagingRowModel::class);
        $stagingMdl->where('import_session_id', $sessionId)->delete();

        $totalStaged = 0;
        $now         = date('Y-m-d H:i:s');
        $fileType    = (string) $session['file_type'];

        if (in_array($fileType, ['csv', 'tsv'], true)) {
            $sheetInfo = $wsMeta['worksheets'][0] ?? [];
            $sheetName = (string) ($sheetInfo['name'] ?? 'Sheet1');
            $startRow  = (int) ($sheetInfo['data_start_row'] ?? 2);
            $endRow    = (int) ($sheetInfo['data_end_row'] ?? $this->config->maxRowsPerImport);
            $headers   = $colsBySheet[$sheetName] ?? ($sheetInfo['headers'] ?? []);

            $encoding  = (string) ($session['detected_encoding'] ?: 'UTF-8');
            $delimiter = $this->analyzer->normalizeDelimiter((string) ($session['detected_delimiter'] ?: 'comma'));

            $batch = [];
            foreach ($this->analyzer->streamCsvRows($filePath, $encoding, $delimiter) as $rowNum => $rowVals) {
                if ($rowNum < $startRow || $rowNum > $endRow) {
                    continue;
                }
                if ($this->isRowEmpty($rowVals)) {
                    continue;
                }
                if ($totalStaged >= $this->config->maxRowsPerImport) {
                    break;
                }

                $rawAssoc = $this->mapRowToHeaders($headers, $rowVals);
                $batch[]  = [
                    'import_session_id' => $sessionId,
                    'worksheet_name'    => $sheetName,
                    'source_row_number' => $rowNum,
                    'raw_data'          => json_encode($rawAssoc, JSON_UNESCAPED_UNICODE),
                    'validation_status' => 'pending',
                    'duplicate_status'  => 'new',
                    'selected_action'   => 'insert',
                    'processing_status' => 'pending',
                    'idempotency_key'   => hash('sha256', $sheetName . '|' . $rowNum),
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ];
                $totalStaged++;

                if (count($batch) >= 250) {
                    $stagingMdl->insertBatch($batch);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                $stagingMdl->insertBatch($batch);
            }
        } else {
            $dateBase = (int) ($wsMeta['excel_date_base'] ?? 1900);
            $sheetsByName = [];
            foreach ($wsMeta['worksheets'] ?? [] as $ws) {
                $sheetsByName[$ws['name']] = $ws;
            }
            if ($selectedSheets === []) {
                $selectedSheets = [array_key_first($sheetsByName) ?: 'Sheet1'];
            }

            foreach ($selectedSheets as $sheetName) {
                $wsInfo = $sheetsByName[$sheetName] ?? null;
                if ($wsInfo === null) {
                    continue;
                }

                $startRow   = (int) ($wsInfo['data_start_row'] ?? 2);
                $endRow     = (int) ($wsInfo['data_end_row'] ?? $wsInfo['total_raw_rows'] ?? $this->config->maxRowsPerImport);
                $headers    = $colsBySheet[$sheetName] ?? ($wsInfo['headers'] ?? []);
                $colCount   = max(1, count($headers));
                $hiddenSet  = array_flip($wsInfo['hidden_rows'] ?? []);
                $chunkSize  = $this->config->chunkSize;

                for ($chunkStart = $startRow; $chunkStart <= $endRow; $chunkStart += $chunkSize) {
                    $chunkEnd = min($endRow, $chunkStart + $chunkSize - 1);

                    $reader = IOFactory::createReaderForFile($filePath);
                    $reader->setReadDataOnly(true);
                    if (method_exists($reader, 'setLoadSheetsOnly')) {
                        $reader->setLoadSheetsOnly([$sheetName]);
                    }
                    $filter = new class ($chunkStart, $chunkEnd) implements IReadFilter {
                        public function __construct(private int $s, private int $e)
                        {
                        }

                        public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                        {
                            return $row >= $this->s && $row <= $this->e;
                        }
                    };
                    $reader->setReadFilter($filter);
                    $spreadsheet = $reader->load($filePath);
                    $sheet       = $spreadsheet->getSheetByName($sheetName) ?: $spreadsheet->getActiveSheet();

                    $batch = [];
                    for ($r = $chunkStart; $r <= $chunkEnd; $r++) {
                        if (! $includeHidden && isset($hiddenSet[$r])) {
                            continue;
                        }
                        if ($totalStaged >= $this->config->maxRowsPerImport) {
                            break;
                        }

                        $rowVals = [];
                        for ($c = 1; $c <= $colCount; $c++) {
                            $cell = $sheet->getCell([$c, $r]);
                            $val  = $cell->getValue();
                            if ($cell->isFormula()) {
                                $val = $cell->getOldCalculatedValue();
                            }
                            if ($val !== null && $val !== '' && ExcelDate::isDateTime($cell) && is_numeric($val)) {
                                try {
                                    $val = ExcelDate::excelToDateTimeObject((float) $val, $dateBase === 1904 ? 'UTC' : null)->format('Y-m-d H:i:s');
                                } catch (\Throwable) {
                                }
                            }
                            $rowVals[] = $val === null ? '' : (string) $val;
                        }

                        if ($this->isRowEmpty($rowVals)) {
                            continue;
                        }

                        $rawAssoc = $this->mapRowToHeaders($headers, $rowVals);
                        $batch[]  = [
                            'import_session_id' => $sessionId,
                            'worksheet_name'    => $sheetName,
                            'source_row_number' => $r,
                            'raw_data'          => json_encode($rawAssoc, JSON_UNESCAPED_UNICODE),
                            'validation_status' => 'pending',
                            'duplicate_status'  => 'new',
                            'selected_action'   => 'insert',
                            'processing_status' => 'pending',
                            'idempotency_key'   => hash('sha256', $sheetName . '|' . $r),
                            'created_at'        => $now,
                            'updated_at'        => $now,
                        ];
                        $totalStaged++;
                    }

                    if ($batch !== []) {
                        $stagingMdl->insertBatch($batch);
                    }
                    $spreadsheet->disconnectWorksheets();
                    unset($spreadsheet);
                }
            }
        }

        $sessionModel->update($sessionId, ['total_rows' => $totalStaged]);

        return $totalStaged;
    }

    /**
     * Group repeated errors and unmatched master values across staging rows.
     *
     * @return array{
     *     error_groups: list<array{message: string, count: int}>,
     *     unknown_masters: list<array{field: string, value: string, count: int}>
     * }
     */
    public function getConflictSummary(int $sessionId): array
    {
        $rows = model(ImportStagingRowModel::class)
            ->select('mapped_data, validation_status, validation_errors, normalized_data')
            ->where('import_session_id', $sessionId)
            ->findAll();

        $errCounts     = [];
        $unknownMaster = [];

        foreach ($rows as $row) {
            $errors = json_decode((string) ($row['validation_errors'] ?? '[]'), true) ?: [];
            foreach ($errors as $e) {
                $errCounts[$e] = ($errCounts[$e] ?? 0) + 1;
            }

            $mapped = json_decode((string) ($row['mapped_data'] ?? '{}'), true) ?: [];
            $norm   = json_decode((string) ($row['normalized_data'] ?? '{}'), true) ?: [];

            foreach (['lead_type_id' => 'lead_types', 'volume_id' => 'volumes', 'product_id' => 'products', 'state_id' => 'states', 'district_id' => 'districts'] as $fKey => $mType) {
                $rawVal = trim((string) ($mapped[$fKey] ?? ''));
                if ($rawVal !== '' && empty($norm[$fKey])) {
                    $k = $mType . '::' . $rawVal;
                    if (! isset($unknownMaster[$k])) {
                        $unknownMaster[$k] = ['master_type' => $mType, 'field' => $fKey, 'value' => $rawVal, 'count' => 0];
                    }
                    $unknownMaster[$k]['count']++;
                }
            }
        }

        arsort($errCounts);
        $errorGroups = [];
        foreach ($errCounts as $msg => $cnt) {
            $errorGroups[] = ['message' => $msg, 'count' => $cnt];
        }

        usort($unknownMaster, static fn ($a, $b) => $b['count'] <=> $a['count']);

        return [
            'error_groups'    => array_slice($errorGroups, 0, 30),
            'unknown_masters' => array_values($unknownMaster),
        ];
    }

    /**
     * Apply a bulk value replacement across matching staging rows for a CRM field.
     */
    public function applyBulkCorrection(int $sessionId, string $field, string $findValue, string $replaceValue): int
    {
        $mdl  = model(ImportStagingRowModel::class);
        $rows = $mdl->where('import_session_id', $sessionId)->findAll();
        $cnt  = 0;

        foreach ($rows as $row) {
            $mapped = json_decode((string) ($row['mapped_data'] ?? '{}'), true) ?: [];
            $cur    = trim((string) ($mapped[$field] ?? ''));
            $isMatch = ($findValue === '' && $cur === '')
                || ($findValue !== '' && mb_strtolower($cur, 'UTF-8') === mb_strtolower(trim($findValue), 'UTF-8'));

            if ($isMatch) {
                $mapped[$field] = $replaceValue;
                $mdl->update($row['id'], [
                    'mapped_data'       => json_encode($mapped, JSON_UNESCAPED_UNICODE),
                    'processing_status' => 'edited',
                ]);
                $cnt++;
            }
        }

        return $cnt;
    }

    private function isRowEmpty(array $vals): bool
    {
        foreach ($vals as $v) {
            if (trim((string) $v) !== '') {
                return false;
            }
        }

        return true;
    }

    private function mapRowToHeaders(array $headers, array $vals): array
    {
        $assoc = [];
        foreach ($headers as $idx => $header) {
            $assoc[$header] = trim((string) ($vals[$idx] ?? ''));
        }

        return $assoc;
    }
}
