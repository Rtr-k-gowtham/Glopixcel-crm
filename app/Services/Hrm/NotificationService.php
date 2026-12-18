<?php

declare(strict_types=1);

namespace App\Services\Hrm;

use App\Services\TaskManagement\NotificationService as TmNotificationService;
use Config\Database;

class NotificationService
{
    public function __construct(
        private readonly TmNotificationService $notifier = new TmNotificationService()
    ) {
    }

    public function notifyUser(int $userId, string $title, string $message, string $link = '/hr/ess', string $type = 'info'): bool
    {
        return $this->notifier->notifyUser($userId, $title, $message, $link, $type);
    }

    public function notifyEmployee(int $employeeId, string $title, string $message, string $link = '/hr/ess', string $type = 'info'): bool
    {
        $emp = Database::connect()->table('hr_employees')->select('user_id')->where('id', $employeeId)->get()->getRowArray();
        if (! $emp || empty($emp['user_id'])) {
            return false;
        }
        return $this->notifier->notifyUser((int) $emp['user_id'], $title, $message, $link, $type);
    }
}
