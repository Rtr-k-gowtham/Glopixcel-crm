<?php

declare(strict_types=1);

use App\Entities\User;
use CodeIgniter\HTTP\ResponseInterface;

if (! function_exists('crm_json_success')) {
    function crm_json_success(string $message, mixed $data = null, int $status = 200): ResponseInterface
    {
        return service('response')
            ->setStatusCode($status)
            ->setJSON([
                'success' => true,
                'message' => $message,
                'data'    => $data,
                'csrf'    => [
                    'name' => csrf_token(),
                    'hash' => csrf_hash(),
                ],
            ]);
    }
}

if (! function_exists('crm_json_error')) {
    function crm_json_error(string $message, array $errors = [], int $status = 422): ResponseInterface
    {
        return service('response')
            ->setStatusCode($status)
            ->setJSON([
                'success' => false,
                'message' => $message,
                'errors'  => $errors,
                'csrf'    => [
                    'name' => csrf_token(),
                    'hash' => csrf_hash(),
                ],
            ]);
    }
}

if (! function_exists('crm_safe_cell')) {
    /**
     * Neutralize spreadsheet formula injection characters (=, +, -, @, tab, CR).
     */
    function crm_safe_cell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }
}

if (! function_exists('crm_current_user')) {
    function crm_current_user(): ?User
    {
        /** @var User|null $user */
        $user = auth('session')->user();

        return $user;
    }
}

if (! function_exists('crm_format_date')) {
    function crm_format_date(?string $date, string $format = 'd M Y'): string
    {
        if ($date === null || trim($date) === '') {
            return '-';
        }
        $ts = strtotime($date);

        return $ts !== false ? date($format, $ts) : $date;
    }
}

if (! function_exists('crm_format_time')) {
    function crm_format_time(?string $time): string
    {
        if ($time === null || trim($time) === '') {
            return '-';
        }
        $ts = strtotime($time);

        return $ts !== false ? date('h:i A', $ts) : $time;
    }
}

if (! function_exists('crm_format_inr')) {
    /**
     * Format a numeric amount in Indian numbering system (e.g. ₹12,50,000).
     */
    function crm_format_inr(float|int|string|null $amount, bool $withSymbol = true): string
    {
        $val = (float) ($amount ?? 0);
        $neg = $val < 0;
        $val = abs($val);
        $intPart = (string) round($val);
        $len = strlen($intPart);
        if ($len > 3) {
            $lastThree = substr($intPart, -3);
            $rest = substr($intPart, 0, $len - 3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) ?? $rest;
            $formatted = $rest . ',' . $lastThree;
        } else {
            $formatted = $intPart;
        }

        return ($neg ? '-' : '') . ($withSymbol ? '₹' : '') . $formatted;
    }
}

if (! function_exists('crm_whatsapp_url')) {
    /**
     * Build a WhatsApp wa.me URL from a phone number (defaults 10-digit numbers to +91).
     */
    function crm_whatsapp_url(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) ($phone ?? '')) ?? '';
        if ($digits === '') {
            return '';
        }
        if (strlen($digits) === 10) {
            $digits = '91' . $digits;
        }

        return 'https://wa.me/' . $digits;
    }
}

if (! function_exists('crm_current_tenant_id')) {
    /**
     * Resolve authenticated tenant/company ID from the active user session.
     * Never trusts a tenant_id passed from frontend payloads.
     */
    function crm_current_tenant_id(): int
    {
        $user = crm_current_user();
        if ($user !== null && isset($user->tenant_id) && (int) $user->tenant_id > 0) {
            return (int) $user->tenant_id;
        }

        return 1;
    }
}
