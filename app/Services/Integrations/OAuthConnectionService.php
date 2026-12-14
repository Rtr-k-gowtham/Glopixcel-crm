<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class OAuthConnectionService
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    public function createState(int $tenantId, int $userId, string $provider, string $redirectAfter = '/integrations'): string
    {
        $token = bin2hex(random_bytes(24));
        $now   = date('Y-m-d H:i:s');
        $exp   = date('Y-m-d H:i:s', time() + 900); // 15 min expiry

        $this->db->table('integration_oauth_states')->insert([
            'state_token'    => $token,
            'tenant_id'      => $tenantId,
            'user_id'        => $userId,
            'provider'       => $provider,
            'redirect_after' => $redirectAfter,
            'expires_at'     => $exp,
            'created_at'     => $now,
        ]);

        return $token;
    }

    /**
     * Validate and consume OAuth state token (prevents CSRF & replay attacks).
     *
     * @return array<string, mixed>
     */
    public function consumeState(string $stateToken, string $expectedProvider): array
    {
        if ($stateToken === '') {
            throw new RuntimeException('Missing OAuth state token.');
        }

        $row = $this->db->table('integration_oauth_states')
            ->where('state_token', $stateToken)
            ->where('provider', $expectedProvider)
            ->get()
            ->getRowArray();

        if ($row === null) {
            throw new RuntimeException('Invalid or already used OAuth state token.');
        }

        $this->db->table('integration_oauth_states')->where('id', $row['id'])->delete();

        if (strtotime((string) $row['expires_at']) < time()) {
            throw new RuntimeException('OAuth authorization session expired. Please try connecting again.');
        }

        return $row;
    }
}
