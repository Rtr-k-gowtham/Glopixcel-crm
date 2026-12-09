<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLogModel;
use App\Models\NotificationModel;

class ActivityLogService
{
    public function log(
        string $module,
        string $action,
        string $description,
        ?int $leadId = null,
        ?int $userId = null,
        array $metadata = []
    ): void {
        $request = service('request');
        $uid     = $userId ?? auth('session')->id();

        model(ActivityLogModel::class)->insert([
            'lead_id'     => $leadId,
            'user_id'     => $uid ?: null,
            'module'      => $module,
            'action'      => $action,
            'description' => $description,
            'metadata'    => $metadata !== [] ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null,
            'ip_address'  => $request ? (string) $request->getIPAddress() : null,
            'created_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    public function notify(int $userId, string $title, string $message, ?string $link = null, string $type = 'info'): void
    {
        model(NotificationModel::class)->insert([
            'user_id'    => $userId,
            'title'      => $title,
            'message'    => $message,
            'link'       => $link,
            'type'       => $type,
            'is_read'    => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
