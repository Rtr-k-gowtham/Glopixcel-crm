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
