<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;

class AuditService
{
    public function logTaskActivity(
        int $tenantId,
        ?int $taskId,
        ?int $projectId,
        ?int $milestoneId,
        ?int $userId,
        string $action,
        string $description,
        array $metadata = [],
        ?string $crmEntityType = null,
        ?int $crmEntityId = null
    ): void {
        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');

        $db->table('tm_task_activity_logs')->insert([
            'tenant_id'     => $tenantId,
            'task_id'       => $taskId,
            'project_id'    => $projectId,
            'milestone_id'  => $milestoneId,
            'user_id'       => $userId,
            'action'        => $action,
            'description'   => $description,
            'metadata_json' => $metadata !== [] ? json_encode($metadata) : null,
            'created_at'    => $now,
        ]);

        // Synchronize CRM entity timelines (Leads / Deals) into existing CRM activity_logs
        if ($crmEntityType !== null && $crmEntityId !== null && $crmEntityId > 0) {
            $leadId = null;
            if ($crmEntityType === 'lead') {
                $leadId = $crmEntityId;
            } elseif ($crmEntityType === 'deal') {
                $deal = $db->table('deals')->select('lead_id')->where('id', $crmEntityId)->get()->getRowArray();
                $leadId = ! empty($deal['lead_id']) ? (int) $deal['lead_id'] : null;
            }

            if ($db->tableExists('activity_logs')) {
                $db->table('activity_logs')->insert([
                    'lead_id'     => $leadId,
                    'user_id'     => $userId,
                    'module'      => 'task_management',
                    'action'      => $action,
                    'description' => $description,
                    'metadata'    => json_encode(array_merge($metadata, [
                        'crm_entity_type' => $crmEntityType,
                        'crm_entity_id'   => $crmEntityId,
                        'task_id'         => $taskId,
                    ])),
                    'ip_address'  => php_sapi_name() === 'cli' ? '127.0.0.1' : (service('request')->getIPAddress() ?: '127.0.0.1'),
                    'created_at'  => $now,
                ]);
            }

            if ($crmEntityType === 'deal' && $db->tableExists('deal_activities')) {
                $db->table('deal_activities')->insert([
                    'deal_id'       => $crmEntityId,
                    'user_id'       => $userId,
                    'activity_type' => 'task_' . $action,
                    'description'   => $description,
                    'metadata'      => json_encode(array_merge($metadata, ['task_id' => $taskId])),
                    'created_at'    => $now,
                ]);
            }
        }
    }

    public function logStatusTransition(
        int $tenantId,
        int $taskId,
        ?string $fromStatus,
        string $toStatus,
        ?int $userId,
        ?string $reason = null,
        ?string $comments = null
    ): void {
        Database::connect()->table('tm_task_status_history')->insert([
            'tenant_id'   => $tenantId,
            'task_id'     => $taskId,
            'from_status' => $fromStatus,
            'to_status'   => $toStatus,
            'changed_by'  => $userId,
            'reason'      => $reason,
            'comments'    => $comments,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    public function logAssignment(
        int $tenantId,
        int $taskId,
        ?int $fromUserId,
        ?int $toUserId,
        ?int $changedBy,
        string $action,
        ?string $reason = null
    ): void {
        Database::connect()->table('tm_task_assignment_history')->insert([
            'tenant_id'    => $tenantId,
            'task_id'      => $taskId,
            'from_user_id' => $fromUserId,
            'to_user_id'   => $toUserId,
            'changed_by'   => $changedBy,
            'action'       => $action,
            'reason'       => $reason,
            'created_at'   => date('Y-m-d H:i:s'),
        ]);
    }
}
