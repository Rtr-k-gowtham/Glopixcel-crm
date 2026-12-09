<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

class HeaderDetectionService
{
    private HeaderAliasService $aliasService;

    public function __construct()
    {
        $this->aliasService = new HeaderAliasService();
    }

    /**
     * Inspect initial rows to identify the most probable header row (1-based) and trailing summary rows.
     *
     * @param list<list<mixed>> $rows 0-indexed rows from top of sheet
     * @param array<int, string> $mergedTopRows Optional merged cell ranges note
     *
     * @return array{
     *     header_row: int,
     *     data_start_row: int,
     *     data_end_row: int,
     *     leading_title_rows: list<int>,
     *     trailing_summary_rows: list<int>,
     *     empty_rows: list<int>,
     *     duplicate_headers: list<string>,
     *     headers: list<string>,
     *     confidence: int
     * }
     */
    public function detectStructure(array $rows, int $totalEstimatedRows, ?int $userId = null): array
    {
        $allAliases = [];
        foreach ($this->aliasService->getAliasesByField($userId) as $entries) {
            foreach ($entries as $e) {
                $allAliases[$e['normalized']] = true;
            }
        }

        $emptyRows     = [];
        $maxScan       = min(15, count($rows));
        $bestScore     = -1.0;
        $bestRowIndex  = 0;

        for ($i = 0; $i < $maxScan; $i++) {
            $row       = $rows[$i] ?? [];
            $nonEmpty  = [];
            foreach ($row as $cell) {
                $s = trim((string) ($cell ?? ''));
                if ($s !== '') {
                    $nonEmpty[] = $s;
                }
            }

            if ($nonEmpty === []) {
                $emptyRows[] = $i + 1;
                continue;
            }

            $colCount   = count($nonEmpty);
            $uniqueCnt  = count(array_unique(array_map('mb_strtolower', $nonEmpty)));
            $aliasHits  = 0;
            $numericCnt = 0;
            $emailPhone = 0;

            foreach ($nonEmpty as $val) {
                $norm = $this->aliasService->normalizeHeader($val);
                if (isset($allAliases[$norm])) {
                    $aliasHits++;
                }
                if (is_numeric(str_replace([',', ' '], '', $val))) {
                    $numericCnt++;
                }
                if (filter_var($val, FILTER_VALIDATE_EMAIL) !== false || preg_match('/^\+?[0-9\-\s]{8,16}$/', $val) === 1) {
                    $emailPhone++;
                }
            }

            // Title rows typically have 1 non-empty cell or look like "Report generated on..."
            $score = 0.0;
            if ($colCount >= 2) {
                $score += min(30.0, $colCount * 4.5);
                $score += ($uniqueCnt / $colCount) * 20.0;
                $score += $aliasHits * 18.0;
                $score -= ($numericCnt / $colCount) * 25.0;
                $score -= ($emailPhone / $colCount) * 35.0;

                // Bonus if subsequent row looks like actual data (has phone/email/numbers or >= 2 cells)
                $nextRow = $rows[$i + 1] ?? [];
                $nextNonEmpty = array_filter($nextRow, static fn ($v) => trim((string) ($v ?? '')) !== '');
                if (count($nextNonEmpty) >= 2) {
                    $score += 12.0;
                }
            } else {
                // Single cell row: very likely a report title/subtitle
                $score -= 15.0;
            }

            if ($score > $bestScore) {
                $bestScore    = $score;
                $bestRowIndex = $i;
            }
        }

        // Build clean headers list & detect duplicate headers
        $rawHeaders       = $rows[$bestRowIndex] ?? [];
        $lastNonEmptyCol  = -1;
        foreach ($rawHeaders as $idx => $val) {
            if (trim((string) ($val ?? '')) !== '') {
                $lastNonEmptyCol = $idx;
            }
        }

        $headers          = [];
        $seenCounts       = [];
        $duplicateHeaders = [];

        for ($c = 0; $c <= max(0, $lastNonEmptyCol); $c++) {
            $label = trim((string) ($rawHeaders[$c] ?? ''));
            if ($label === '') {
                $label = 'Column ' . ($c + 1);
            }
            $key = mb_strtolower($label, 'UTF-8');
            if (isset($seenCounts[$key])) {
                $seenCounts[$key]++;
                $duplicateHeaders[] = $label;
                $label .= ' (' . $seenCounts[$key] . ')';
            } else {
                $seenCounts[$key] = 1;
            }
            $headers[] = $label;
        }

        $headerRow1Based = $bestRowIndex + 1;
        $leadingTitles   = [];
        for ($r = 0; $r < $bestRowIndex; $r++) {
            $nonEmpty = array_filter($rows[$r] ?? [], static fn ($v) => trim((string) ($v ?? '')) !== '');
            if ($nonEmpty !== []) {
                $leadingTitles[] = $r + 1;
            }
        }

        // Detect trailing summary/footer rows in sampled tail
        $trailingSummary = [];
        $dataEndRow      = $totalEstimatedRows;
        for ($r = count($rows) - 1; $r > $bestRowIndex; $r--) {
            $nonEmpty = array_values(array_filter($rows[$r] ?? [], static fn ($v) => trim((string) ($v ?? '')) !== ''));
            if ($nonEmpty === []) {
                continue;
            }
            $firstCell = mb_strtolower((string) $nonEmpty[0], 'UTF-8');
            if (preg_match('/^(total|grand total|summary|generated|note:|end of report)/i', $firstCell) === 1
                || (count($nonEmpty) === 1 && $r >= $totalEstimatedRows - 2)) {
                $trailingSummary[] = $r + 1;
                if ($r + 1 === $dataEndRow) {
                    $dataEndRow--;
                }
            } else {
                break;
            }
        }

        return [
            'header_row'            => $headerRow1Based,
            'data_start_row'        => $headerRow1Based + 1,
            'data_end_row'          => max($headerRow1Based + 1, $dataEndRow),
            'leading_title_rows'    => $leadingTitles,
            'trailing_summary_rows' => $trailingSummary,
            'empty_rows'            => $emptyRows,
            'duplicate_headers'     => array_values(array_unique($duplicateHeaders)),
            'headers'               => $headers,
            'confidence'            => (int) max(40, min(99, round($bestScore))),
        ];
    }
}
