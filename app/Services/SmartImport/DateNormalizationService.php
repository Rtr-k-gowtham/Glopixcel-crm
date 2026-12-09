<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class DateNormalizationService
{
    /**
     * Normalize dates from multiple formats, Excel serials, and ISO timestamps.
     * Flags ambiguous DD/MM vs MM/DD dates unless $formatHint is specified.
     *
     * @return array{
     *     valid: bool,
     *     normalized: ?string,
     *     ambiguous: bool,
     *     warnings: list<string>,
     *     errors: list<string>
     * }
     */
    public function normalizeDate(?string $raw, ?string $formatHint = null, int $excelDateBase = 1900): array
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return ['valid' => true, 'normalized' => null, 'ambiguous' => false, 'warnings' => [], 'errors' => []];
        }

        // Excel serial date
        if (is_numeric($val) && (float) $val > 25569 && (float) $val < 70000) {
            try {
                if ($excelDateBase === 1904) {
                    ExcelDate::setExcelCalendar(ExcelDate::CALENDAR_MAC_1904);
                } else {
                    ExcelDate::setExcelCalendar(ExcelDate::CALENDAR_WINDOWS_1900);
                }
                $dt = ExcelDate::excelToDateTimeObject((float) $val);

                return ['valid' => true, 'normalized' => $dt->format('Y-m-d'), 'ambiguous' => false, 'warnings' => [], 'errors' => []];
            } catch (\Throwable) {
                return ['valid' => false, 'normalized' => null, 'ambiguous' => false, 'warnings' => [], 'errors' => ["Invalid Excel serial date '{$raw}'."]];
            }
        }

        // ISO date or ISO datetime (unambiguous YYYY-MM-DD...)
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})([T\s].*)?$/', $val, $m) === 1) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return ['valid' => true, 'normalized' => "{$m[1]}-{$m[2]}-{$m[3]}", 'ambiguous' => false, 'warnings' => [], 'errors' => []];
            }

            return ['valid' => false, 'normalized' => null, 'ambiguous' => false, 'warnings' => [], 'errors' => ["Invalid calendar date '{$raw}'."]];
        }

        // DD MMM YYYY (e.g. 09 Dec 2026)
        $dtNamed = DateTimeImmutable::createFromFormat('!d M Y', $val) ?: DateTimeImmutable::createFromFormat('!d-M-Y', $val);
        if ($dtNamed instanceof DateTimeImmutable) {
            return ['valid' => true, 'normalized' => $dtNamed->format('Y-m-d'), 'ambiguous' => false, 'warnings' => [], 'errors' => []];
        }

        // Numeric slash/dash dates: DD/MM/YYYY or MM/DD/YYYY
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/', $val, $m) === 1) {
            $p1   = (int) $m[1];
            $p2   = (int) $m[2];
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }

            // Ambiguous when both parts <= 12 and p1 != p2 and no explicit formatHint confirmed
            if ($p1 <= 12 && $p2 <= 12 && $p1 !== $p2 && ($formatHint === null || $formatHint === '')) {
                return [
                    'valid'      => true,
                    'normalized' => null,
                    'ambiguous'  => true,
                    'warnings'   => ["Ambiguous date '{$val}' (could be DD/MM/YYYY or MM/DD/YYYY). Please confirm source date format."],
                    'errors'     => [],
                ];
            }

            $preferMdy = $formatHint === 'MM/DD/YYYY' || $formatHint === 'm/d/Y';
            if ($p1 > 12) {
                $day = $p1; $month = $p2;
            } elseif ($p2 > 12) {
                $month = $p1; $day = $p2;
            } elseif ($preferMdy) {
                $month = $p1; $day = $p2;
            } else {
                $day = $p1; $month = $p2;
            }

            if (checkdate($month, $day, $year)) {
                return ['valid' => true, 'normalized' => sprintf('%04d-%02d-%02d', $year, $month, $day), 'ambiguous' => false, 'warnings' => [], 'errors' => []];
            }

            return ['valid' => false, 'normalized' => null, 'ambiguous' => false, 'warnings' => [], 'errors' => ["Invalid date '{$raw}'."]];
        }

        return ['valid' => false, 'normalized' => null, 'ambiguous' => false, 'warnings' => [], 'errors' => ["Unrecognized date format '{$raw}'."]];
    }

    /**
     * Normalize 12h or 24h time string to HH:MM:SS.
     *
     * @return array{valid: bool, normalized: ?string, errors: list<string>}
     */
    public function normalizeTime(?string $raw): array
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return ['valid' => true, 'normalized' => null, 'errors' => []];
        }

        $ts = strtotime($val);
        if ($ts === false) {
            return ['valid' => false, 'normalized' => null, 'errors' => ["Unrecognized time format '{$raw}'."]];
        }

        return ['valid' => true, 'normalized' => date('H:i:s', $ts), 'errors' => []];
    }
}
