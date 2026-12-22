<?php

declare(strict_types=1);

namespace App\Controllers\Meetings;

use App\Models\Meetings\MeetingSettingModel;
use App\Models\UserModel;
use App\Services\Integrations\WhatsAppCloudService;
use App\Services\Meetings\GoogleOAuthService;
use App\Services\Meetings\MeetingAvailabilityService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Integrations as IntegrationsConfig;

class GoogleMeetSettingsController extends BaseMeetingsController
{
    public function __construct(
        private readonly GoogleOAuthService $oauth = new GoogleOAuthService(),
        private readonly MeetingAvailabilityService $availability = new MeetingAvailabilityService(),
        private readonly WhatsAppCloudService $whatsapp = new WhatsAppCloudService()
    ) {
    }

    public function index(): string
    {
        $tid = $this->tenantId();
        $cfg = config(IntegrationsConfig::class);

        return view('meetings/google_meet_settings', [
            'title'          => 'Google Meet & Calendar Settings',
            'breadcrumbs'    => [
                ['label' => 'Settings', 'url' => '/settings'],
                ['label' => 'Integrations', 'url' => '/integrations'],
                ['label' => 'Google Meet'],
            ],
            'settings'       => $this->availability->getTenantSettings($tid),
            'googleAccounts' => $this->oauth->listTenantAccounts($tid),
            'oauthConfigured'=> $this->oauth->isOAuthConfigured(),
            'redirectUri'    => $cfg->googleMeetRedirectUri,
            'webhookUrl'     => $cfg->googleCalendarWebhookUrl,
            'whatsappCfg'    => $this->whatsapp->getTenantConfig($tid),
            'users'          => model(UserModel::class)->getActiveAssignees(),
        ]);
    }

    public function getSettingsApi(): ResponseInterface
    {
        $tid = $this->tenantId();
        return crm_json_success('Meeting settings loaded.', [
            'settings'        => $this->availability->getTenantSettings($tid),
            'google_accounts' => $this->oauth->listTenantAccounts($tid),
        ]);
    }

    public function saveSettingsApi(): ResponseInterface
    {
        $tid     = $this->tenantId();
        $payload = $this->getPayload();
        $current = $this->availability->getTenantSettings($tid);

        $workDays = $payload['working_days'] ?? json_decode((string) ($current['working_days_json'] ?? '[1,2,3,4,5,6]'), true);
        if (is_array($workDays)) {
            $workDays = array_values(array_map('intval', $workDays));
        } else {
            $workDays = [1, 2, 3, 4, 5, 6];
        }

        $remMins = $payload['default_reminder_minutes'] ?? json_decode((string) ($current['default_reminder_minutes_json'] ?? '[1440,60,15]'), true);
        if (is_array($remMins)) {
            $remMins = array_values(array_unique(array_filter(array_map('intval', $remMins))));
        } else {
            $remMins = [1440, 60, 15];
        }

        $update = [
            'enabled'                       => ! empty($payload['enabled']) ? 1 : 0,
            'auto_create_enabled'           => ! empty($payload['auto_create_enabled']) ? 1 : 0,
            'default_duration_minutes'      => max(5, (int) ($payload['default_duration_minutes'] ?? 30)),
            'default_meeting_type'          => trim((string) ($payload['default_meeting_type'] ?? 'Product Demo')),
            'default_title_template'        => trim((string) ($payload['default_title_template'] ?? '{{meeting_type}} - {{company_name}}')),
            'default_description'           => trim((string) ($payload['default_description'] ?? '')),
            'default_timezone'              => trim((string) ($payload['default_timezone'] ?? 'Asia/Kolkata')),
            'default_organizer_id'          => ! empty($payload['default_organizer_id']) ? (int) $payload['default_organizer_id'] : null,
            'default_google_account_id'     => ! empty($payload['default_google_account_id']) ? (int) $payload['default_google_account_id'] : null,
            'working_days_json'             => json_encode($workDays),
            'work_start_time'               => substr(trim((string) ($payload['work_start_time'] ?? '09:30')), 0, 5),
            'work_end_time'                 => substr(trim((string) ($payload['work_end_time'] ?? '18:30')), 0, 5),
            'break_start_time'              => trim((string) ($payload['break_start_time'] ?? '')) ?: null,
            'break_end_time'                => trim((string) ($payload['break_end_time'] ?? '')) ?: null,
            'buffer_minutes'                => max(0, (int) ($payload['buffer_minutes'] ?? 15)),
            'min_notice_minutes'            => max(0, (int) ($payload['min_notice_minutes'] ?? 30)),
            'max_advance_days'              => max(1, (int) ($payload['max_advance_days'] ?? 30)),
            'enable_email_invitations'      => ! empty($payload['enable_email_invitations']) ? 1 : 0,
            'enable_whatsapp_notifications' => ! empty($payload['enable_whatsapp_notifications']) ? 1 : 0,
            'enable_reminders'              => ! empty($payload['enable_reminders']) ? 1 : 0,
            'default_reminder_minutes_json' => json_encode($remMins),
            'enable_conflict_detection'     => ! empty($payload['enable_conflict_detection']) ? 1 : 0,
            'enable_auto_followup'          => ! empty($payload['enable_auto_followup']) ? 1 : 0,
            'enable_calendar_sync'          => ! empty($payload['enable_calendar_sync']) ? 1 : 0,
        ];

        model(MeetingSettingModel::class)->where('tenant_id', $tid)->set($update)->update();
        return crm_json_success('Google Meet & Meeting settings saved.', $this->availability->getTenantSettings($tid));
    }

    public function saveWhatsAppApi(): ResponseInterface
    {
        try {
            $cfg = $this->whatsapp->saveTenantConfig($this->tenantId(), $this->userId(), $this->getPayload());
            unset($cfg['access_token']); // Never leak token to frontend
            return crm_json_success('WhatsApp Cloud API settings saved.', $cfg);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function whatsappWebhookVerify(): ResponseInterface
    {
        $mode      = trim((string) ($this->request->getGet('hub_mode') ?? ($_GET['hub_mode'] ?? '')));
        $token     = trim((string) ($this->request->getGet('hub_verify_token') ?? ($_GET['hub_verify_token'] ?? '')));
        $challenge = (string) ($this->request->getGet('hub_challenge') ?? ($_GET['hub_challenge'] ?? ''));
        $expected  = trim((string) config(IntegrationsConfig::class)->whatsappVerifyToken);

        if ($mode === 'subscribe' && $expected !== '' && hash_equals($expected, $token)) {
            return $this->response->setStatusCode(200)->setContentType('text/plain')->setBody($challenge);
        }
        return $this->response->setStatusCode(403)->setContentType('text/plain')->setBody('Verification failed.');
    }

    public function whatsappWebhookReceive(): ResponseInterface
    {
        $payload = json_decode((string) $this->request->getBody(), true);
        if (! is_array($payload)) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'Invalid JSON.']);
        }
        $updated = $this->whatsapp->handleStatusWebhook($payload);
        return $this->response->setStatusCode(200)->setJSON(['status' => 'ok', 'updated' => $updated]);
    }
}
