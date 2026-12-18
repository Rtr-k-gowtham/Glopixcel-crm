<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use Config\Database;

class AuditService
{
    public function log(
        int $tenantId,
        string $entityType,
        ?int $entityId,
        ?int $userId,
        string $action,
        string $description,
        array $metadata = []
    ): void {
        // Strip any sensitive keys before writing to audit log
        unset($metadata['password'], $metadata['account_number'], $metadata['account_number_enc']);

        Database::connect()->table('hr_audit_logs')->insert([
            'tenant_id'     => $tenantId,
            'entity_type'   => $entityType,
            'entity_id'     => $entityId,
            'user_id'       => $userId,
            'action'        => $action,
            'description'   => $description,
            'metadata_json' => $metadata !== [] ? json_encode($metadata) : null,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
    }

    public function recordEmployeeHistory(
        int $tenantId,
        int $employeeId,
        string $eventType,
        string $summary,
        array $oldData = [],
        array $newData = [],
        ?int $changedBy = null,
        ?string $effectiveOn = null
    ): void {
        Database::connect()->table('hr_employee_history')->insert([
            'tenant_id'     => $tenantId,
            'employee_id'   => $employeeId,
            'event_type'    => $eventType,
            'summary'       => mb_substr($summary, 0, 250),
            'old_data_json' => $oldData !== [] ? json_encode($oldData) : null,
            'new_data_json' => $newData !== [] ? json_encode($newData) : null,
            'changed_by'    => $changedBy,
            'effective_on'  => $effectiveOn ?: date('Y-m-d'),
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
    }
}
