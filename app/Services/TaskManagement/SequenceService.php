<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;

class SequenceService
{
    public function nextCode(string $prefix, int $tenantId = 1, int $pad = 5): string
    {
        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->transStart();
        $row = $db->table('tm_sequences')
            ->where('tenant_id', $tenantId)
            ->where('seq_key', $prefix)
            ->get()
            ->getRowArray();

        if (! $row) {
            $next = 1;
            $db->table('tm_sequences')->insert([
                'tenant_id'   => $tenantId,
                'seq_key'     => $prefix,
                'last_number' => $next,
                'updated_at'  => $now,
            ]);
        } else {
            $next = ((int) $row['last_number']) + 1;
            $db->table('tm_sequences')
                ->where('id', (int) $row['id'])
                ->update([
                    'last_number' => $next,
                    'updated_at'  => $now,
                ]);
        }
        $db->transComplete();

        return sprintf('%s-%0' . $pad . 'd', strtoupper($prefix), $next);
    }
}
