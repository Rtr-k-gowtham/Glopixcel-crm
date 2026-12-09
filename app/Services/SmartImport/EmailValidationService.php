<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

class EmailValidationService
{
    private const COMMON_DOMAIN_TYPOS = [
        'gmail.con'    => 'gmail.com',
        'gamil.com'    => 'gmail.com',
        'gmial.com'    => 'gmail.com',
        'gnail.com'    => 'gmail.com',
        'gmail.co'     => 'gmail.com',
        'yahoo.con'    => 'yahoo.com',
        'yaho.com'     => 'yahoo.com',
        'hotnail.com'  => 'hotmail.com',
        'hotmail.con'  => 'hotmail.com',
        'outlok.com'   => 'outlook.com',
        'outlook.con'  => 'outlook.com',
    ];

    /**
     * Validate and normalize email without silently mutating typo domains.
     *
     * @return array{
     *     valid: bool,
     *     normalized: ?string,
     *     suggestion: ?string,
     *     warnings: list<string>,
     *     errors: list<string>
     * }
     */
    public function validate(?string $raw): array
    {
        $val = trim((string) ($raw ?? ''));
        if ($val === '') {
            return ['valid' => true, 'normalized' => null, 'suggestion' => null, 'warnings' => [], 'errors' => []];
        }

        // Remove internal whitespace accidentally copied around @
        $cleaned = preg_replace('/\s+/', '', $val) ?? $val;

        // Detect multiple email addresses in one cell
        $parts = preg_split('/[,;|]+/', $cleaned) ?: [$cleaned];
        $parts = array_values(array_filter(array_map('trim', $parts), static fn ($p) => $p !== ''));

        $warnings = [];
        if (count($parts) > 1) {
            $warnings[] = 'Multiple email addresses found in cell; verify primary email.';
            $cleaned    = $parts[0];
        }

        if (str_contains($cleaned, '@')) {
            [$local, $domain] = explode('@', $cleaned, 2);
            $domain = mb_strtolower($domain, 'UTF-8');
            $cleaned = $local . '@' . $domain;

            if (isset(self::COMMON_DOMAIN_TYPOS[$domain])) {
                $suggestedEmail = $local . '@' . self::COMMON_DOMAIN_TYPOS[$domain];

                return [
                    'valid'      => true,
                    'normalized' => $cleaned,
                    'suggestion' => $suggestedEmail,
                    'warnings'   => array_merge($warnings, ["Possible domain typo '{$domain}'. Did you mean '{$suggestedEmail}'?"]),
                    'errors'     => [],
                ];
            }
        }

        if (filter_var($cleaned, FILTER_VALIDATE_EMAIL) === false) {
            return [
                'valid'      => false,
                'normalized' => null,
                'suggestion' => null,
                'warnings'   => $warnings,
                'errors'     => ["Invalid email syntax ('{$raw}')."],
            ];
        }

        return [
            'valid'      => true,
            'normalized' => $cleaned,
            'suggestion' => null,
            'warnings'   => $warnings,
            'errors'     => [],
        ];
    }
}
