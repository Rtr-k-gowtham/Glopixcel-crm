<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

class TransformationService
{
    public const ALLOWED_OPERATIONS = [
        'trim',
        'collapse_spaces',
        'uppercase',
        'lowercase',
        'titlecase',
        'remove_chars',
        'find_replace',
        'prefix',
        'suffix',
        'split_delimiter',
        'merge_columns',
        'extract_substring',
        'default_value',
        'replace_empty',
        'normalize_phone',
        'normalize_email',
        'convert_date',
        'convert_time',
        'lookup_master',
        'conditional_map',
    ];

    private PhoneNormalizationService $phoneSvc;
    private EmailValidationService $emailSvc;
    private DateNormalizationService $dateSvc;

    public function __construct()
    {
        $this->phoneSvc = new PhoneNormalizationService();
        $this->emailSvc = new EmailValidationService();
        $this->dateSvc  = new DateNormalizationService();
    }

    /**
     * Apply a whitelisted sequence of transformations to a cell value.
     * Never executes arbitrary PHP, JS, or SQL.
     */
    public function applySequence(mixed $value, array $transforms, array $rowContext = []): string
    {
        $str = trim((string) ($value ?? ''));

        foreach ($transforms as $step) {
            $op = (string) ($step['op'] ?? '');
            if (! in_array($op, self::ALLOWED_OPERATIONS, true)) {
                continue;
            }
            $params = (array) ($step['params'] ?? []);

            switch ($op) {
                case 'trim':
                    $str = trim($str);
                    break;
                case 'collapse_spaces':
                    $str = trim(preg_replace('/\s+/u', ' ', $str) ?? $str);
                    break;
                case 'uppercase':
                    $str = mb_strtoupper($str, 'UTF-8');
                    break;
                case 'lowercase':
                    $str = mb_strtolower($str, 'UTF-8');
                    break;
                case 'titlecase':
                    $str = mb_convert_case($str, MB_CASE_TITLE, 'UTF-8');
                    break;
                case 'remove_chars':
                    $chars = (string) ($params['chars'] ?? '');
                    if ($chars !== '') {
                        $str = str_replace(mb_str_split($chars), '', $str);
                    }
                    break;
                case 'find_replace':
                    $find = (string) ($params['find'] ?? '');
                    $rep  = (string) ($params['replace'] ?? '');
                    if ($find !== '') {
                        $str = str_replace($find, $rep, $str);
                    }
                    break;
                case 'prefix':
                    if ($str !== '') {
                        $str = (string) ($params['value'] ?? '') . $str;
                    }
                    break;
                case 'suffix':
                    if ($str !== '') {
                        $str .= (string) ($params['value'] ?? '');
                    }
                    break;
                case 'split_delimiter':
                    $delim = (string) ($params['delimiter'] ?? ',');
                    $idx   = (int) ($params['index'] ?? 0);
                    $parts = $delim !== '' ? explode($delim, $str) : [$str];
                    $str   = trim((string) ($parts[$idx] ?? ''));
                    break;
                case 'merge_columns':
                    $sep   = (string) ($params['separator'] ?? ' ');
                    $cols  = (array) ($params['columns'] ?? []);
                    $parts = [];
                    if ($str !== '') {
                        $parts[] = $str;
                    }
                    foreach ($cols as $colHeader) {
                        $extra = trim((string) ($rowContext[$colHeader] ?? ''));
                        if ($extra !== '') {
                            $parts[] = $extra;
                        }
                    }
                    $str = implode($sep, $parts);
                    break;
                case 'extract_substring':
                    $start = max(0, (int) ($params['start'] ?? 0));
                    $len   = isset($params['length']) && $params['length'] !== '' ? (int) $params['length'] : null;
                    $str   = $len !== null ? mb_substr($str, $start, $len, 'UTF-8') : mb_substr($str, $start, null, 'UTF-8');
                    break;
                case 'default_value':
                case 'replace_empty':
                    if ($str === '') {
                        $str = (string) ($params['value'] ?? '');
                    }
                    break;
                case 'normalize_phone':
                    if ($str !== '') {
                        $res = $this->phoneSvc->normalize($str, $params['region'] ?? null);
                        if ($res['valid'] && $res['canonical'] !== null) {
                            $str = $res['canonical'];
                        }
                    }
                    break;
                case 'normalize_email':
                    if ($str !== '') {
                        $res = $this->emailSvc->validate($str);
                        if ($res['normalized'] !== null) {
                            $str = $res['normalized'];
                        }
                    }
                    break;
                case 'convert_date':
                    if ($str !== '') {
                        $res = $this->dateSvc->normalizeDate($str, $params['format_hint'] ?? null);
                        if ($res['valid'] && $res['normalized'] !== null) {
                            $str = $res['normalized'];
                        }
                    }
                    break;
                case 'convert_time':
                    if ($str !== '') {
                        $res = $this->dateSvc->normalizeTime($str);
                        if ($res['valid'] && $res['normalized'] !== null) {
                            $str = $res['normalized'];
                        }
                    }
                    break;
                case 'conditional_map':
                case 'lookup_master':
                    $rules = (array) ($params['map'] ?? []);
                    $lower = mb_strtolower($str, 'UTF-8');
                    foreach ($rules as $rule) {
                        $when = mb_strtolower(trim((string) ($rule['when'] ?? '')), 'UTF-8');
                        if ($when !== '' && $lower === $when) {
                            $str = (string) ($rule['then'] ?? $str);
                            break;
                        }
                    }
                    break;
            }
        }

        return $str;
    }

    /**
     * Generate side-by-side preview of sample values before and after transformations.
     *
     * @return list<array{original: string, transformed: string}>
     */
    public function previewSamples(array $sampleRows, string $sourceHeader, array $transforms): array
    {
        $out = [];
        foreach (array_slice($sampleRows, 0, 8) as $row) {
            $orig = (string) ($row[$sourceHeader] ?? '');
            $out[] = [
                'original'    => $orig,
                'transformed' => $this->applySequence($orig, $transforms, $row),
            ];
        }

        return $out;
    }
}
