<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use Config\SmartImport;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

class PhoneNormalizationService
{
    private PhoneNumberUtil $phoneUtil;
    private string $defaultRegion;

    public function __construct()
    {
        $this->phoneUtil     = PhoneNumberUtil::getInstance();
        $this->defaultRegion = config(SmartImport::class)->defaultPhoneRegion ?: 'IN';
    }

    /**
     * Normalize a phone cell using libphonenumber without inventing missing digits.
     *
     * @return array{
     *     valid: bool,
     *     canonical: ?string,
     *     national: ?string,
     *     candidates: list<string>,
     *     warnings: list<string>,
     *     errors: list<string>
     * }
     */
    public function normalize(?string $raw, ?string $region = null): array
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return ['valid' => false, 'canonical' => null, 'national' => null, 'candidates' => [], 'warnings' => [], 'errors' => ['Phone number is empty.']];
        }

        // Detect spreadsheet scientific notation / precision loss (e.g. 9.87654E+09)
        if (preg_match('/^\d+(\.\d+)?[eE]\+?\d+$/', $val) === 1) {
            // Check if exact integer representation exists without precision loss or if decimal digits were truncated
            return [
                'valid'      => false,
                'canonical'  => null,
                'national'   => null,
                'candidates' => [],
                'warnings'   => [],
                'errors'     => ["Scientific notation detected ('{$val}'); spreadsheet numeric formatting may have lost digits. Please verify and enter the full digits."],
            ];
        }

        // Detect multiple phone numbers separated by comma, slash, semicolon, or newline
        $parts = preg_split('/[\/,;|\n]+/', $val) ?: [$val];
        $parts = array_values(array_filter(array_map('trim', $parts), static fn ($p) => $p !== ''));

        $warnings   = [];
        $candidates = [];
        if (count($parts) > 1) {
            $candidates = $parts;
            $warnings[] = 'Multiple phone numbers detected in cell; please confirm primary phone number.';
            $val        = $parts[0];
        }

        $targetRegion = $region ?: $this->defaultRegion;
        $cleaned      = preg_replace('/[^\d+]/', '', $val) ?? $val;

        if ($cleaned === '' || strlen(preg_replace('/\D+/', '', $cleaned) ?? '') < 7) {
            return [
                'valid'      => false,
                'canonical'  => null,
                'national'   => null,
                'candidates' => $candidates,
                'warnings'   => $warnings,
                'errors'     => ["Phone number '{$raw}' is missing digits or too short."],
            ];
        }

        try {
            $parsed = $this->phoneUtil->parse($val, $targetRegion);
            if (! $this->phoneUtil->isPossibleNumber($parsed) || ! $this->phoneUtil->isValidNumber($parsed)) {
                return [
                    'valid'      => false,
                    'canonical'  => null,
                    'national'   => null,
                    'candidates' => $candidates,
                    'warnings'   => $warnings,
                    'errors'     => ["Invalid phone number format or country code ('{$raw}')."],
                ];
            }

            $e164     = $this->phoneUtil->format($parsed, PhoneNumberFormat::E164);
            $national = $this->phoneUtil->getNationalSignificantNumber($parsed);

            return [
                'valid'      => true,
                'canonical'  => $e164,
                'national'   => $national,
                'candidates' => $candidates,
                'warnings'   => $warnings,
                'errors'     => [],
            ];
        } catch (NumberParseException $e) {
            return [
                'valid'      => false,
                'canonical'  => null,
                'national'   => null,
                'candidates' => $candidates,
                'warnings'   => $warnings,
                'errors'     => ["Unable to parse phone number '{$raw}': " . $e->getMessage()],
            ];
        }
    }
}
