<?php

declare(strict_types=1);

namespace App\Services\TaskManagement;

use Config\Database;

class NotificationService
{
    public function notifyUser(
        int $userId,
        string $title,
        string $message,
        string $link = '/tasks',
        string $type = 'info',
        ?string $dedupeKey = null,
        int $tenantId = 1,
        ?int $taskId = null,
        string $reminderType = 'notification',
        int $escalationLevel = 0
    ): bool {
        if ($userId <= 0) {
            return false;
        }

        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');

        if ($dedupeKey !== null && $taskId !== null) {
            $exists = $db->table('tm_reminders')->where('dedupe_key', $dedupeKey)->get()->getRowArray();
            if ($exists) {
                return false;
            }
            $db->table('tm_reminders')->insert([
                'tenant_id'        => $tenantId,
                'task_id'          => $taskId,
                'user_id'          => $userId,
                'reminder_type'    => $reminderType,
                'escalation_level' => $escalationLevel,
                'dedupe_key'       => $dedupeKey,
                'scheduled_for'    => $now,
                'sent_at'          => $now,
                'created_at'       => $now,
            ]);
        }

        if ($db->tableExists('notifications')) {
            $db->table('notifications')->insert([
                'user_id'    => $userId,
                'title'      => mb_substr($title, 0, 180),
                'message'    => $message,
                'link'       => $link,
                'type'       => $type,
                'is_read'    => 0,
                'created_at' => $now,
            ]);
        }

        $this->sendOptionalEmail($userId, $title, $message);

        return true;
    }

    /**
     * Sends email only when SMTP host is configured via environment settings.
     */
    private function sendOptionalEmail(int $userId, string $subject, string $body): void
    {
        $smtpHost = (string) (getenv('email.SMTPHost') ?: '');
        if ($smtpHost === '') {
            return;
        }

        $db = Database::connect();
        $identity = $db->table('auth_identities')
            ->select('secret')
            ->where('user_id', $userId)
            ->where('type', 'email_password')
            ->get()
            ->getRowArray();

        $emailAddress = $identity['secret'] ?? '';
        if (! filter_var($emailAddress, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            $email = service('email');
            $email->setTo($emailAddress);
            $email->setSubject('[Glopixcel TM] ' . $subject);
            $email->setMessage(esc($body));
            $email->send(false);
        } catch (\Throwable) {
            // Email failure must never break transactional CRM operations
        }
    }
}
