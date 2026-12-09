<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use Config\SmartImport;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

class SpreadsheetAnalyzerService
{
    private SmartImport $config;
    private HeaderDetectionService $headerDetection;

    public function __construct()
    {
        $this->config          = config(SmartImport::class);
        $this->headerDetection = new HeaderDetectionService();
    }

    /**
     * Analyze file structure, encoding, delimiter, worksheets, merged cells, hidden rows/cols, and probable headers.
     *
     * @return array<string, mixed>
     */
    public function analyze(string $filePath, string $fileType, array $overrides = [], ?int $userId = null): array
    {
        if (! is_file($filePath)) {
            throw new RuntimeException('Uploaded import file could not be found.');
        }

        if (in_array($fileType, ['csv', 'tsv'], true)) {
            return $this->analyzeDelimited($filePath, $fileType, $overrides, $userId);
        }

        return $this->analyzeSpreadsheet($filePath, $fileType, $overrides, $userId);
    }

    /**
     * @return array<string, mixed>
     */
    private function analyzeDelimited(string $filePath, string $fileType, array $overrides, ?int $userId): array
    {
        $encodingInfo = $this->detectEncoding($filePath);
        $encoding     = ! empty($overrides['encoding']) ? (string) $overrides['encoding'] : $encodingInfo['encoding'];

        $sampleLines  = $this->readTextLines($filePath, $encoding, 30);
        $delimiter    = ! empty($overrides['delimiter'])
            ? $this->normalizeDelimiter((string) $overrides['delimiter'])
            : ($fileType === 'tsv' ? "\t" : $this->detectDelimiter($sampleLines));

        $rows = $this->readCsvSampleRows($filePath, $encoding, $delimiter, 40);
        $totalLines = $this->countCsvLogicalRows($filePath, $encoding, $delimiter);

        $structure = $this->headerDetection->detectStructure($rows, $totalLines, $userId);
        if (! empty($overrides['header_row'])) {
            $hr = max(1, (int) $overrides['header_row']);
            $structure['header_row']     = $hr;
            $structure['data_start_row'] = ! empty($overrides['data_start_row']) ? (int) $overrides['data_start_row'] : ($hr + 1);
            $structure['headers']        = $this->extractHeadersFromRow($rows[$hr - 1] ?? []);
        }
        if (! empty($overrides['data_end_row'])) {
            $structure['data_end_row'] = (int) $overrides['data_end_row'];
        }

        $emptyCols = $this->detectEmptyColumns($rows, $structure['data_start_row'] - 1, count($structure['headers']));

        return [
            'encoding'           => $encoding,
            'has_bom'            => $encodingInfo['has_bom'],
            'delimiter'          => $this->delimiterLabel($delimiter),
            'delimiter_char'     => $delimiter,
            'excel_date_base'    => 1900,
            'worksheets'         => [
                [
                    'name'                  => 'Sheet1',
                    'estimated_rows'        => max(0, $structure['data_end_row'] - $structure['data_start_row'] + 1),
                    'total_raw_rows'        => $totalLines,
                    'column_count'          => count($structure['headers']),
                    'header_row'            => $structure['header_row'],
                    'data_start_row'        => $structure['data_start_row'],
                    'data_end_row'          => $structure['data_end_row'],
                    'headers'               => $structure['headers'],
                    'leading_title_rows'    => $structure['leading_title_rows'],
                    'trailing_summary_rows' => $structure['trailing_summary_rows'],
                    'empty_rows'            => $structure['empty_rows'],
                    'empty_columns'         => $emptyCols,
                    'duplicate_headers'     => $structure['duplicate_headers'],
                    'merged_header_cells'   => [],
                    'hidden_rows'           => [],
                    'hidden_columns'        => [],
                    'sample_rows'           => array_slice($rows, max(0, $structure['data_start_row'] - 1), 10),
                    'confidence'            => $structure['confidence'],
                    'estimated_quality'     => $this->estimateQuality($structure['headers'], $structure['confidence']),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function analyzeSpreadsheet(string $filePath, string $fileType, array $overrides, ?int $userId): array
    {
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);

        // Apply row/col limits during analysis preview
        $previewFilter = new class (45, $this->config->maxColumnsPerSheet) implements IReadFilter {
            public function __construct(private int $maxRow, private int $maxCol)
            {
            }

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->maxRow;
            }
        };
        $reader->setReadFilter($previewFilter);

        $infoList = method_exists($reader, 'listWorksheetInfo') ? $reader->listWorksheetInfo($filePath) : [];
        if (count($infoList) > $this->config->maxWorksheets) {
            throw new RuntimeException("Workbook exceeds maximum supported worksheet limit ({$this->config->maxWorksheets}).");
        }

        $spreadsheet = $reader->load($filePath);
        $dateBase    = ExcelDate::getExcelCalendar() === ExcelDate::CALENDAR_MAC_1904 ? 1904 : 1900;

        $worksheets = [];
        foreach ($spreadsheet->getAllSheets() as $idx => $sheet) {
            $name         = $sheet->getTitle();
            $totalRawRows = (int) ($infoList[$idx]['totalRows'] ?? $sheet->getHighestDataRow());
            $maxColIdx    = (int) ($infoList[$idx]['totalColumns'] ?? 0);

            $rows = [];
            $highestCol = min($this->config->maxColumnsPerSheet, max(1, $maxColIdx ?: 26));
            $highestRow = min(45, max(1, $totalRawRows));

            for ($r = 1; $r <= $highestRow; $r++) {
                $rowVals = [];
                for ($c = 1; $c <= $highestCol; $c++) {
                    $cell = $sheet->getCell([$c, $r]);
                    $val  = $cell->getValue();
                    // Never evaluate formulas dynamically; read safe cached value only on formula cells
                    if ($cell->isFormula()) {
                        $val = $cell->getOldCalculatedValue();
                    }
                    if ($val !== null && $val !== '' && ExcelDate::isDateTime($cell) && is_numeric($val)) {
                        try {
                            $val = ExcelDate::excelToDateTimeObject((float) $val, $dateBase === 1904 ? 'UTC' : null)->format('Y-m-d H:i:s');
                        } catch (\Throwable) {
                            // Keep raw string
                        }
                    }
                    $rowVals[] = $val === null ? '' : (string) $val;
                }
                $rows[] = $rowVals;
            }

            // Detect hidden rows & columns
            $hiddenRows = [];
            foreach ($sheet->getRowDimensions() as $rNum => $dim) {
                if (! $dim->getVisible()) {
                    $hiddenRows[] = (int) $rNum;
                }
            }
            $hiddenCols = [];
            foreach ($sheet->getColumnDimensions() as $colLetter => $dim) {
                if (! $dim->getVisible()) {
                    $hiddenCols[] = $colLetter;
                }
            }

            // Detect merged header cells in top 10 rows
            $mergedTop = [];
            foreach ($sheet->getMergeCells() as $range) {
                if (preg_match('/^[A-Z]+(\d+):[A-Z]+(\d+)$/', $range, $mm) === 1 && (int) $mm[1] <= 10) {
                    $mergedTop[] = $range;
                }
            }

            $sheetOverride = $overrides['sheets'][$name] ?? $overrides;
            $structure     = $this->headerDetection->detectStructure($rows, $totalRawRows, $userId);

            if (! empty($sheetOverride['header_row'])) {
                $hr = max(1, (int) $sheetOverride['header_row']);
                $structure['header_row']     = $hr;
                $structure['data_start_row'] = ! empty($sheetOverride['data_start_row']) ? (int) $sheetOverride['data_start_row'] : ($hr + 1);
                $structure['headers']        = $this->extractHeadersFromRow($rows[$hr - 1] ?? []);
            }
            if (! empty($sheetOverride['data_end_row'])) {
                $structure['data_end_row'] = (int) $sheetOverride['data_end_row'];
            }

            $emptyCols = $this->detectEmptyColumns($rows, $structure['data_start_row'] - 1, count($structure['headers']));

            $worksheets[] = [
                'name'                  => $name,
                'estimated_rows'        => max(0, $structure['data_end_row'] - $structure['data_start_row'] + 1),
                'total_raw_rows'        => $totalRawRows,
                'column_count'          => count($structure['headers']),
                'header_row'            => $structure['header_row'],
                'data_start_row'        => $structure['data_start_row'],
                'data_end_row'          => $structure['data_end_row'],
                'headers'               => $structure['headers'],
                'leading_title_rows'    => $structure['leading_title_rows'],
                'trailing_summary_rows' => $structure['trailing_summary_rows'],
                'empty_rows'            => $structure['empty_rows'],
                'empty_columns'         => $emptyCols,
                'duplicate_headers'     => $structure['duplicate_headers'],
                'merged_header_cells'   => $mergedTop,
                'hidden_rows'           => $hiddenRows,
                'hidden_columns'        => $hiddenCols,
                'sample_rows'           => array_slice($rows, max(0, $structure['data_start_row'] - 1), 10),
                'confidence'            => $structure['confidence'],
                'estimated_quality'     => $this->estimateQuality($structure['headers'], $structure['confidence']),
            ];
        }

        $spreadsheet->disconnectWorksheets();

        return [
            'encoding'        => 'UTF-8',
            'has_bom'         => false,
            'delimiter'       => 'Workbook',
            'delimiter_char'  => '',
            'excel_date_base' => $dateBase,
            'worksheets'      => $worksheets,
        ];
    }

    /**
     * Read delimited rows streamingly (used by staging too).
     *
     * @return list<list<string>>
     */
    public function readCsvSampleRows(string $filePath, string $encoding, string $delimiter, int $limit): array
    {
        $rows = [];
        foreach ($this->streamCsvRows($filePath, $encoding, $delimiter) as $row) {
            $rows[] = $row;
            if (count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Memory-efficient generator for CSV/TSV rows handling UTF-8 BOM, UTF-16, quoted fields, and multiline values.
     *
     * @return \Generator<int, list<string>>
     */
    public function streamCsvRows(string $filePath, string $encoding, string $delimiter): \Generator
    {
        $raw = (string) file_get_contents($filePath);
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        } elseif (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF") || stripos($encoding, 'UTF-16') !== false) {
            $raw = mb_convert_encoding($raw, 'UTF-8', $encoding === 'UTF-8' ? 'UTF-16' : $encoding);
            $raw = ltrim($raw, "\xEF\xBB\xBF");
        } elseif ($encoding !== 'UTF-8') {
            $raw = mb_convert_encoding($raw, 'UTF-8', $encoding);
        }

        $fp = fopen('php://temp', 'r+b');
        fwrite($fp, $raw);
        rewind($fp);

        $rowNum = 0;
        while (($row = fgetcsv($fp, 0, $delimiter, '"', '\\')) !== false) {
            $rowNum++;
            yield $rowNum => array_map(static fn ($v) => (string) ($v ?? ''), $row);
        }

        fclose($fp);
    }

    /**
     * @return array{encoding: string, has_bom: bool}
     */
    public function detectEncoding(string $filePath): array
    {
        $fp = fopen($filePath, 'rb');
        $sample = $fp ? (fread($fp, 4096) ?: '') : '';
        if ($fp) {
            fclose($fp);
        }

        if (str_starts_with($sample, "\xEF\xBB\xBF")) {
            return ['encoding' => 'UTF-8', 'has_bom' => true];
        }
        if (str_starts_with($sample, "\xFF\xFE")) {
            return ['encoding' => 'UTF-16LE', 'has_bom' => true];
        }
        if (str_starts_with($sample, "\xFE\xFF")) {
            return ['encoding' => 'UTF-16BE', 'has_bom' => true];
        }
        if (mb_check_encoding($sample, 'UTF-8')) {
            return ['encoding' => 'UTF-8', 'has_bom' => false];
        }

        return ['encoding' => 'ISO-8859-1', 'has_bom' => false];
    }

    public function detectDelimiter(array $lines): string
    {
        $candidates = [',', ';', "\t", '|'];
        $bestDelim  = ',';
        $bestScore  = -1;

        foreach ($candidates as $delim) {
            $counts = [];
            foreach ($lines as $line) {
                if (trim($line) === '') {
                    continue;
                }
                $parsed = str_getcsv($line, $delim, '"', '\\');
                $counts[] = count($parsed);
            }
            if ($counts === []) {
                continue;
            }
            $avgCols = array_sum($counts) / count($counts);
            $consistent = count(array_unique($counts)) === 1 ? 1.3 : 1.0;
            $score = ($avgCols > 1 ? $avgCols * 10 * $consistent : 0);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestDelim = $delim;
            }
        }

        return $bestDelim;
    }

    private function readTextLines(string $filePath, string $encoding, int $limit): array
    {
        $raw = (string) file_get_contents($filePath, false, null, 0, 16384);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        if (stripos($encoding, 'UTF-16') !== false) {
            $raw = mb_convert_encoding($raw, 'UTF-8', $encoding);
        }

        return array_slice(preg_split('/\r\n|\r|\n/', $raw) ?: [], 0, $limit);
    }

    private function countCsvLogicalRows(string $filePath, string $encoding, string $delimiter): int
    {
        $count = 0;
        foreach ($this->streamCsvRows($filePath, $encoding, $delimiter) as $row) {
            $count++;
            if ($count >= $this->config->maxRowsPerImport) {
                break;
            }
        }

        return $count;
    }

    private function extractHeadersFromRow(array $rawRow): array
    {
        $last = -1;
        foreach ($rawRow as $i => $v) {
            if (trim((string) $v) !== '') {
                $last = $i;
            }
        }
        $headers = [];
        $seen    = [];
        for ($c = 0; $c <= max(0, $last); $c++) {
            $lbl = trim((string) ($rawRow[$c] ?? '')) ?: ('Column ' . ($c + 1));
            $k   = mb_strtolower($lbl, 'UTF-8');
            if (isset($seen[$k])) {
                $seen[$k]++;
                $lbl .= ' (' . $seen[$k] . ')';
            } else {
                $seen[$k] = 1;
            }
            $headers[] = $lbl;
        }

        return $headers;
    }

    private function detectEmptyColumns(array $rows, int $dataStartIdx, int $colCount): array
    {
        $empty = [];
        for ($c = 0; $c < $colCount; $c++) {
            $hasVal = false;
            for ($r = max(0, $dataStartIdx); $r < count($rows); $r++) {
                if (trim((string) ($rows[$r][$c] ?? '')) !== '') {
                    $hasVal = true;
                    break;
                }
            }
            if (! $hasVal) {
                $empty[] = $c;
            }
        }

        return $empty;
    }

    private function estimateQuality(array $headers, int $confidence): string
    {
        if (count($headers) >= 4 && $confidence >= 70) {
            return 'High';
        }
        if (count($headers) >= 2 && $confidence >= 50) {
            return 'Medium';
        }

        return 'Low';
    }

    public function normalizeDelimiter(string $delim): string
    {
        return match (strtolower($delim)) {
            'tab', '\t'       => "\t",
            'semicolon', ';'  => ';',
            'pipe', '|'       => '|',
            default           => ',',
        };
    }

    private function delimiterLabel(string $delim): string
    {
        return match ($delim) {
            "\t"    => 'tab',
            ';'     => 'semicolon',
            '|'     => 'pipe',
            default => 'comma',
        };
    }
}
