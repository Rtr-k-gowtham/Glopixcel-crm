<?php

declare(strict_types=1);

namespace App\Services\Meetings;

use App\Models\Meetings\MeetingNotificationLogModel;
use App\Services\ActivityLogService;
use App\Services\Integrations\WhatsAppCloudService;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

class MeetingNotificationService
{
    public function __construct(
        private readonly WhatsAppCloudService $whatsapp = new WhatsAppCloudService(),
        private readonly ActivityLogService $activityLog = new ActivityLogService(),
        private readonly MeetingNotificationLogModel $logs = new MeetingNotificationLogModel()
    ) {
    }

    /**
     * Build sanitized template variables for client & internal notifications.
     * Private internal_notes are never included in external templates.
     *
     * @return array<string, string>
     */
    public function buildVariables(array $meeting, array $lead, array $organizer): array
    {
        $tz = new DateTimeZone((string) ($meeting['timezone'] ?: 'Asia/Kolkata'));
        $st = (new DateTimeImmutable((string) $meeting['start_datetime'], new DateTimeZone('UTC')))->setTimezone($tz);

        return [
            'client_name'      => (string) ($lead['contact_person'] ?: $lead['company_name'] ?: 'Customer'),
            'company_name'     => (string) (setting('Crm.companyName') ?: 'Glopixcel Infotech'),
            'lead_company'     => (string) ($lead['company_name'] ?? ''),
            'meeting_title'    => (string) ($meeting['meeting_title'] ?? 'Meeting'),
            'meeting_date'     => $st->format('d M Y'),
            'meeting_time'     => $st->format('h:i A') . ' ' . $tz->getName(),
            'meeting_duration' => ((int) ($meeting['duration_minutes'] ?? 30)) . ' Minutes',
            'meeting_link'     => (string) ($meeting['google_meet_link'] ?? $meeting['meeting_location'] ?? ''),
            'employee_name'    => (string) ($organizer['full_name'] ?: $organizer['username'] ?: 'CRM Team'),
            'employee_mobile'  => (string) ($organizer['phone_number'] ?? ''),
            'timezone'         => $tz->getName(),
        ];
    }

    public function sendWhatsAppNotification(array $meeting, array $lead, array $organizer, string $templateKey = 'confirmation', ?string $overrideMobile = null, bool $force = false): array
    {
        $tenantId = (int) ($meeting['tenant_id'] ?? 1);
        $mobile   = $overrideMobile ?: (string) ($lead['whatsapp_number'] ?? $lead['phone_number'] ?? '');
        $optIn    = (int) ($lead['whatsapp_opt_in'] ?? 1) === 1;
        $vars     = $this->buildVariables($meeting, $lead, $organizer);

        if (($meeting['meeting_mode'] ?? 'Google Meet') === 'Google Meet' && empty($vars['meeting_link']) && $templateKey !== 'cancelled') {
            return ['ok' => false, 'status' => 'blocked', 'message' => 'Valid Google Meet URL is not generated yet. Refusing to send incomplete link.'];
        }

        return $this->whatsapp->sendMeetingTemplate($tenantId, (int) $meeting['id'], $templateKey, $mobile, $vars, $optIn, $force);
    }

    public function sendEmailNotification(array $meeting, array $lead, array $organizer, string $eventType = 'confirmation', ?string $overrideEmail = null): array
    {
        $tenantId = (int) ($meeting['tenant_id'] ?? 1);
        $to       = trim((string) ($overrideEmail ?: ($lead['email'] ?? '')));
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return $this->logEmail($tenantId, (int) $meeting['id'], $to ?: '(empty)', $eventType, 'skipped', 'No valid recipient email address provided.');
        }

        $vars = $this->buildVariables($meeting, $lead, $organizer);
        if (($meeting['meeting_mode'] ?? 'Google Meet') === 'Google Meet' && empty($vars['meeting_link']) && $eventType !== 'cancelled') {
            return $this->logEmail($tenantId, (int) $meeting['id'], $to, $eventType, 'blocked', 'Google Meet link is not ready yet.');
        }

        $emailCfg = config('Email');
        if ($emailCfg->protocol === 'smtp' && $emailCfg->SMTPHost === '') {
            return $this->logEmail($tenantId, (int) $meeting['id'], $to, $eventType, 'failed', 'SMTP host is not configured in .env.');
        }

        $subject = match ($eventType) {
            'rescheduled' => 'Rescheduled: ' . $vars['meeting_title'],
            'cancelled'   => 'Cancelled: ' . $vars['meeting_title'],
            'reminder'    => 'Reminder: ' . $vars['meeting_title'],
            default       => 'Meeting Scheduled: ' . $vars['meeting_title'],
        };

        $meetRow = $vars['meeting_link'] !== '' && $eventType !== 'cancelled'
            ? '<p><strong>Join Link / Location:</strong> <a href="' . esc($vars['meeting_link']) . '">' . esc($vars['meeting_link']) . '</a></p>'
            : '';

        $body = '<div style="font-family:Inter,Arial,sans-serif;font-size:13px;color:#25252D;">'
            . '<p>Hello ' . esc($vars['client_name']) . ',</p>'
            . '<p><strong>' . esc($subject) . '</strong></p>'
            . '<p><strong>Date:</strong> ' . esc($vars['meeting_date']) . '<br>'
            . '<strong>Time:</strong> ' . esc($vars['meeting_time']) . '<br>'
            . '<strong>Duration:</strong> ' . esc($vars['meeting_duration']) . '<br>'
            . '<strong>Organizer:</strong> ' . esc($vars['employee_name']) . '</p>'
            . $meetRow
            . (! empty($meeting['meeting_description']) ? '<p>' . nl2br(esc((string) $meeting['meeting_description'])) . '</p>' : '')
            . '<p>Thank you,<br>' . esc($vars['company_name']) . '</p></div>';

        try {
            $email = service('email');
            $email->setTo($to);
            $email->setSubject($subject);
            $email->setMessage($body);
            if ($email->send(false)) {
                return $this->logEmail($tenantId, (int) $meeting['id'], $to, $eventType, 'sent', null);
            }
            return $this->logEmail($tenantId, (int) $meeting['id'], $to, $eventType, 'failed', 'SMTP delivery failed.');
        } catch (\Throwable $e) {
            return $this->logEmail($tenantId, (int) $meeting['id'], $to, $eventType, 'failed', $e->getMessage());
        }
    }

    public function notifyAssignedEmployee(int $userId, array $meeting, array $lead, string $title, string $message): void
    {
        if ($userId <= 0) {
            return;
        }
        $this->activityLog->notify($userId, $title, $message, '/meetings/' . (int) $meeting['id'], 'info');
    }

    public function retryNotificationLog(int $tenantId, int $logId): array
    {
        $log = $this->logs->where('id', $logId)->where('tenant_id', $tenantId)->first();
        if (! $log) {
            return ['ok' => false, 'message' => 'Notification log entry not found.'];
        }

        $db      = Database::connect();
        $meeting = $db->table('crm_meetings')->where('id', (int) $log['meeting_id'])->get()->getRowArray();
        if (! $meeting) {
            return ['ok' => false, 'message' => 'Linked meeting not found.'];
        }
        $lead      = $db->table('leads')->where('id', (int) $meeting['lead_id'])->get()->getRowArray() ?: [];
        $organizer = $db->table('users')->where('id', (int) ($meeting['organizer_id'] ?? $meeting['assigned_user_id']))->get()->getRowArray() ?: [];

        $this->logs->update($logId, ['retry_count' => (int) $log['retry_count'] + 1]);

        if ($log['channel'] === 'whatsapp') {
            $tplKey = str_contains((string) $log['template_name'], 'resched') ? 'rescheduled'
                : (str_contains((string) $log['template_name'], 'cancel') ? 'cancelled'
                : (str_contains((string) $log['template_name'], 'remind') ? 'reminder' : 'confirmation'));
            return $this->sendWhatsAppNotification($meeting, $lead, $organizer, $tplKey, (string) $log['recipient'], true);
        }

        return $this->sendEmailNotification($meeting, $lead, $organizer, (string) ($log['template_name'] ?: 'confirmation'), (string) $log['recipient']);
    }

    private function logEmail(int $tenantId, int $meetingId, string $recipient, string $tpl, string $status, ?string $error): array
    {
        $now = date('Y-m-d H:i:s');
        $this->logs->insert([
            'tenant_id'       => $tenantId,
            'meeting_id'      => $meetingId,
            'channel'         => 'email',
            'recipient'       => mb_substr($recipient, 0, 190),
            'template_name'   => $tpl,
            'delivery_status' => $status,
            'retry_count'     => 0,
            'error_message'   => $error ? mb_substr($error, 0, 480) : null,
            'sent_at'         => $status === 'sent' ? $now : null,
            'created_at'      => $now,
        ]);

        return ['ok' => $status === 'sent', 'status' => $status, 'message' => $error ?? 'Email sent.'];
    }
}
