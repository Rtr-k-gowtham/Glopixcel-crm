<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

class DataProfilingService
{
    /**
     * Profile each column from sampled worksheet rows.
     *
     * @param list<string>       $headers
     * @param list<list<string>> $sampleRows
     *
     * @return list<array<string, mixed>>
     */
    public function profileColumns(array $headers, array $sampleRows, array $masterSets = []): array
    {
        $profiles = [];

        foreach ($headers as $colIdx => $header) {
            $values    = [];
            $nonEmpty  = [];
            $lengths   = [];
            $typeVotes = [];

            foreach ($sampleRows as $row) {
                $val = trim((string) ($row[$colIdx] ?? ''));
                $values[] = $val;
                if ($val !== '') {
                    $nonEmpty[] = $val;
                    $lengths[]  = mb_strlen($val, 'UTF-8');
                    $type       = $this->classifyCell($val, $masterSets);
                    $typeVotes[$type] = ($typeVotes[$type] ?? 0) + 1;
                }
            }

            $totalCount   = count($values);
            $nonEmptyCnt  = count($nonEmpty);
            $emptyCount   = $totalCount - $nonEmptyCnt;
            $uniqueValues = array_unique($nonEmpty);
            $uniqueCount  = count($uniqueValues);
            $dupCount     = max(0, $nonEmptyCnt - $uniqueCount);

            $freq = array_count_values($nonEmpty);
            arsort($freq);
            $mostCommon = array_slice(array_keys($freq), 0, 5);

            $detectedType = 'empty';
            $consistency  = 0.0;

            if ($nonEmptyCnt > 0) {
                arsort($typeVotes);
                $topType    = (string) array_key_first($typeVotes);
                $topVotes   = (int) ($typeVotes[$topType] ?? 0);
                $consistency = round(($topVotes / $nonEmptyCnt) * 100, 2);

                if ($consistency < 45.0 && count($typeVotes) >= 3) {
                    $detectedType = 'mixed';
                } else {
                    $detectedType = $topType;
                }
            }

            $profiles[] = [
                'source_column_index' => $colIdx,
                'source_header'       => $header,
                'detected_data_type'  => $detectedType,
                'type_consistency'    => $consistency,
                'sample_values'       => array_slice(array_values($uniqueValues), 0, 5),
                'stats'               => [
                    'total_values'     => $totalCount,
                    'empty_values'     => $emptyCount,
                    'unique_values'    => $uniqueCount,
                    'duplicate_values' => $dupCount,
                    'min_length'       => $lengths !== [] ? min($lengths) : 0,
                    'max_length'       => $lengths !== [] ? max($lengths) : 0,
                    'most_common'      => $mostCommon,
                    'type_breakdown'   => $typeVotes,
                ],
            ];
        }

        return $profiles;
    }

    public function classifyCell(string $val, array $masterSets = []): string
    {
        $lower = mb_strtolower($val, 'UTF-8');

        if (filter_var($val, FILTER_VALIDATE_EMAIL) !== false) {
            return 'email';
        }
        if (preg_match('/^https?:\/\//i', $val) === 1) {
            return 'url';
        }
        if (in_array($lower, ['yes', 'no', 'true', 'false', '0', '1', 'active', 'inactive'], true)) {
            return 'boolean';
        }
        // Scientific notation phone or clean phone pattern
        if (preg_match('/^\+?[0-9][0-9\-\s()]{7,18}$/', $val) === 1 || preg_match('/^[6-9]\.\d{2,}E\+\d+$/i', $val) === 1) {
            $digits = preg_replace('/\D+/', '', $val) ?? '';
            if (strlen($digits) >= 8 || stripos($val, 'e+') !== false) {
                return 'phone';
            }
        }
        if (preg_match('/^[\x{20B9}$€£]\s*[0-9,.]+$/u', $val) === 1) {
            return 'currency';
        }
        if (preg_match('/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?(\s*(AM|PM))?$/i', $val) === 1) {
            return 'time';
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2}|\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}|\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4})$/', $val) === 1) {
            return 'date';
        }
        if (is_numeric(str_replace(',', '', $val))) {
            return 'number';
        }

        // Master dataset hints
        if (! empty($masterSets['states'][$lower])) {
            return 'state';
        }
        if (! empty($masterSets['districts'][$lower])) {
            return 'district';
        }
        if (! empty($masterSets['categories'][$lower])) {
            return 'category';
        }

        // Company vs person vs free text heuristics
        if (preg_match('/\b(pvt|ltd|llp|inc|corp|technologies|solutions|enterprises|industries|systems|services|traders|exports|group|motors|pharma|builders|constructions|construction|associates|developers|infra|infrastructures|projects|works|cloud|digital|studio|labs|ventures|logistics|textiles|steels|alloys|estates|fintech)\b/i', $val) === 1) {
            return 'company_name';
        }
        if (mb_strlen($val, 'UTF-8') > 60) {
            return 'free_text';
        }
        if (preg_match('/^[\p{L}.\s]{2,40}$/u', $val) === 1 && str_word_count($val) <= 3) {
            return 'person_name';
        }

        return 'free_text';
    }
}
