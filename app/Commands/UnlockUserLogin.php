<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\ActivityLogModel;
use App\Models\UserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class UnlockUserLogin extends BaseCommand
{
    protected $group       = 'Auth';
    protected $name        = 'auth:unlock';
    protected $description = 'Record a non-destructive unlock marker for a user (or specific identifier) without deleting auth_logins history.';
    protected $usage       = 'auth:unlock <email_or_username>';

    public function run(array $params): void
    {
        $identifier = trim((string) ($params[0] ?? ''));
        if ($identifier === '') {
            CLI::error('Please provide an email or username: php spark auth:unlock user@example.com');
            return;
        }

        $user = model(UserModel::class)->findByCredentials(
            filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false
                ? ['email' => strtolower($identifier)]
                : ['username' => $identifier]
        );

        model(ActivityLogModel::class)->insert([
            'lead_id'     => null,
            'user_id'     => $user ? (int) $user->id : null,
            'module'      => 'auth',
            'action'      => 'unlock_login',
            'description' => "Login lockout unlocked cleanly for {$identifier}",
            'created_at'  => date('Y-m-d H:i:s'),
        ]);

        CLI::write("Recorded unlock marker for {$identifier} (zero records deleted).", 'green');
    }
}
