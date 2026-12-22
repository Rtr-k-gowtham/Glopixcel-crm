<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;

class UnlockUserLogin extends BaseCommand
{
    protected $group       = 'Auth';
    protected $name        = 'auth:unlock';
    protected $description = 'Clear failed login lockouts and IP throttler buckets for a user or all users.';
    protected $usage       = 'auth:unlock [identifier]';

    public function run(array $params): void
    {
        $identifier = trim((string) ($params[0] ?? ''));
        $db         = Database::connect();

        $q = $db->table('auth_logins')->where('success', 0);
        if ($identifier !== '') {
            $q->where('identifier', $identifier);
        }
        $q->delete();
        $deleted = $db->affectedRows();

        // Also clear cache throttler keys if present
        $cacheDir = WRITEPATH . 'cache/';
        $cleared  = 0;
        foreach (glob($cacheDir . 'throttler_login_rate_*') ?: [] as $f) {
            if (@unlink($f)) {
                $cleared++;
            }
        }

        CLI::write("Cleared {$deleted} failed login attempt row(s) and {$cleared} rate-limit cache file(s).", 'green');
    }
}
