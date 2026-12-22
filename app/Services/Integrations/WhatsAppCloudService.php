<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Models\IntegrationAccountModel;
use App\Models\IntegrationModel;
use App\Models\IntegrationSettingModel;
use App\Models\IntegrationTokenModel;
use App\Models\Meetings\MeetingNotificationLogModel;
use Config\Integrations as IntegrationsConfig;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use RuntimeException;

class WhatsAppCloudService
{
    public const DEFAULT_TEMPLATES = [
        'confirmation' => [
            'template_name' => 'meeting_confirmation',
            'language'      => 'en',
            'body'          => "Hello {{client_name}},\n\nYour meeting has been successfully scheduled with {{company_name}}.\n\nMeeting: {{meeting_title}}\nDate: {{meeting_date}}\nTime: {{meeting_time}}\nDuration: {{meeting_duration}}\nOrganizer: {{employee_name}}\n\nJoin Google Meet:\n{{meeting_link}}\n\nThank you,\n{{company_name}}",
        ],
        'reminder' => [
            'template_name' => 'meeting_reminder',
            'language'      => 'en',
            'body'          => "Hello {{client_name}},\n\nThis is a reminder about your upcoming meeting.\n\nMeeting: {{meeting_title}}\nDate: {{meeting_date}}\nTime: {{meeting_time}}\n\nJoin here:\n{{meeting_link}}",
        ],
        'rescheduled' => [
            'template_name' => 'meeting_rescheduled',
            'language'      => 'en',
            'body'          => "Hello {{client_name}},\n\nYour meeting has been rescheduled.\n\nNew Date: {{meeting_date}}\nNew Time: {{meeting_time}}\n\nGoogle Meet Link:\n{{meeting_link}}",
        ],
        'cancelled' => [
            'template_name' => 'meeting_cancelled',
            'language'      => 'en',
            'body'          => "Hello {{client_name}},\n\nYour scheduled meeting on {{meeting_date}} at {{meeting_time}} has been cancelled.\n\nPlease contact us to arrange another appointment.",
        ],
    ];

    public function __construct(
        private readonly TokenEncryptionService $enc = new TokenEncryptionService(),
        private readonly IntegrationRegistryService $registry = new IntegrationRegistryService(),
        private readonly MeetingNotificationLogModel $logs = new MeetingNotificationLogModel()
    ) {
    }

    public function getTenantConfig(int $tenantId): array
    {
        $cfg = config(IntegrationsConfig::class);
        $integration = model(IntegrationModel::class)->where('provider', 'whatsapp_cloud')->first();
        $acc = null;
        $tok = null;
        $set = null;

        if ($integration) {
            $acc = model(IntegrationAccountModel::class)
                ->where('tenant_id', $tenantId)
                ->where('integration_id', (int) $integration['id'])
                ->where('connection_status', 'connected')
                ->orderBy('id', 'DESC')
                ->first();
            if ($acc) {
                $tok = model(IntegrationTokenModel::class)->where('integration_account_id', (int) $acc['id'])->first();
                $set = model(IntegrationSettingModel::class)->where('integration_account_id', (int) $acc['id'])->first();
            }
        }

        $meta = $set && ! empty($set['settings_json']) ? (json_decode((string) $set['settings_json'], true) ?: []) : [];
        $phoneNumberId = (string) ($meta['phone_number_id'] ?? $acc['external_account_id'] ?? $cfg->whatsappPhoneNumberId);
        $wabaId        = (string) ($meta['business_account_id'] ?? $cfg->whatsappBusinessAccountId);
        $accessToken   = $tok ? (string) $this->enc->decrypt((string) $tok['encrypted_access_token']) : $cfg->whatsappAccessToken;

        return [
            'configured'          => $phoneNumberId !== '' && $accessToken !== '',
            'account_id'          => $acc ? (int) $acc['id'] : null,
            'account_name'        => $acc['account_name'] ?? 'WhatsApp Cloud API',
            'phone_number_id'     => $phoneNumberId,
            'business_account_id' => $wabaId,
            'has_access_token'    => $accessToken !== '',
            'access_token'        => $accessToken,
            'graph_version'       => $cfg->whatsappGraphVersion ?: 'v21.0',
            'templates'           => $meta['templates'] ?? self::DEFAULT_TEMPLATES,
        ];
    }

    public function saveTenantConfig(int $tenantId, int $userId, array $input): array
    {
        $phoneNumberId = trim((string) ($input['phone_number_id'] ?? ''));
        $wabaId        = trim((string) ($input['business_account_id'] ?? ''));
        $accessToken   = trim((string) ($input['access_token'] ?? ''));
        $accountName   = trim((string) ($input['account_name'] ?? 'WhatsApp Business'));

        $existingCfg = $this->getTenantConfig($tenantId);
        if ($accessToken === '' && ! empty($existingCfg['access_token'])) {
            $accessToken = (string) $existingCfg['access_token'];
        }
        if ($phoneNumberId === '' || $accessToken === '') {
            throw new RuntimeException('WhatsApp Phone Number ID and Permanent Access Token are required.');
        }

        $accountId = $this->registry->upsertOAuthConnection(
            $tenantId,
            $userId,
            'whatsapp_cloud',
            $phoneNumberId,
            $accountName,
            $accessToken,
            null,
            null,
            'whatsapp_business_messaging'
        );

        $templates = is_array($input['templates'] ?? null) ? $input['templates'] : $existingCfg['templates'];
        model(IntegrationSettingModel::class)
            ->where('integration_account_id', $accountId)
            ->where('tenant_id', $tenantId)
            ->set([
                'settings_json' => json_encode([
                    'phone_number_id'     => $phoneNumberId,
                    'business_account_id' => $wabaId,
                    'templates'           => $templates,
                ], JSON_UNESCAPED_UNICODE),
            ])
            ->update();

        return $this->getTenantConfig($tenantId);
    }

    public function normalizeWhatsAppNumber(string $rawMobile): ?string
    {
        $clean = trim($rawMobile);
        if ($clean === '') {
            return null;
        }
        try {
            $util   = PhoneNumberUtil::getInstance();
            $parsed = $util->parse($clean, 'IN');
            if ($util->isValidNumber($parsed)) {
                return ltrim($util->format($parsed, PhoneNumberFormat::E164), '+');
            }
        } catch (NumberParseException) {
        }
        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        if (strlen($digits) === 10) {
            return '91' . $digits;
        }
        return strlen($digits) >= 10 ? $digits : null;
    }

    /**
     * Send an approved WhatsApp Cloud API template notification for a CRM meeting.
     * Enforces opt-in check, duplicate suppression, and full delivery logging.
     *
     * @param array<string, string> $variables
     * @return array<string, mixed>
     */
    public function sendMeetingTemplate(
        int $tenantId,
        int $meetingId,
        string $templateKey,
        string $recipientMobile,
        array $variables,
        bool $whatsappOptIn = true,
        bool $forceResend = false
    ): array {
        $normalized = $this->normalizeWhatsAppNumber($recipientMobile);
        if ($normalized === null) {
            return $this->recordLog($tenantId, $meetingId, $recipientMobile, $templateKey, 'failed', null, 'Invalid or missing recipient mobile number.');
        }

        if (! $whatsappOptIn) {
            return $this->recordLog($tenantId, $meetingId, $normalized, $templateKey, 'skipped', null, 'Recipient has not opted in to WhatsApp notifications.');
        }

        $cfg = $this->getTenantConfig($tenantId);
        if (! $cfg['configured']) {
            return $this->recordLog($tenantId, $meetingId, $normalized, $templateKey, 'failed', null, 'WhatsApp Cloud API is not configured (missing Phone Number ID or Access Token).');
        }

        $tplCfg       = $cfg['templates'][$templateKey] ?? self::DEFAULT_TEMPLATES[$templateKey] ?? self::DEFAULT_TEMPLATES['confirmation'];
        $templateName = (string) ($tplCfg['template_name'] ?? ('meeting_' . $templateKey));
        $langCode     = (string) ($tplCfg['language'] ?? 'en');

        if (! $forceResend) {
            $dup = $this->logs
                ->where('meeting_id', $meetingId)
                ->where('channel', 'whatsapp')
                ->where('recipient', $normalized)
                ->where('template_name', $templateName)
                ->whereIn('delivery_status', ['sent', 'delivered', 'read'])
                ->first();
            if ($dup) {
                return ['ok' => true, 'status' => 'already_sent', 'external_message_id' => $dup['external_message_id']];
            }
        }

        $orderedParams = $this->mapTemplateParameters($templateKey, $variables);
        $components = [];
        if ($orderedParams !== []) {
            $components[] = [
                'type'       => 'body',
                'parameters' => array_map(static fn (string $v) => ['type' => 'text', 'text' => $v], $orderedParams),
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'to'                => $normalized,
            'type'              => 'template',
            'template'          => [
                'name'       => $templateName,
                'language'   => ['code' => $langCode],
                'components' => $components,
            ],
        ];

        $url    = sprintf('https://graph.facebook.com/%s/%s/messages', $cfg['graph_version'], $cfg['phone_number_id']);
        $client = service('curlrequest');
        $res    = $client->post($url, [
            'headers'     => [
                'Authorization' => 'Bearer ' . $cfg['access_token'],
                'Content-Type'  => 'application/json',
            ],
            'json'        => $payload,
            'http_errors' => false,
            'timeout'     => 20,
        ]);

        $body = json_decode((string) $res->getBody(), true) ?: [];
        if ($res->getStatusCode() >= 400 || empty($body['messages'][0]['id'])) {
            $err = (string) ($body['error']['message'] ?? ('WhatsApp Cloud API HTTP ' . $res->getStatusCode()));
            return $this->recordLog($tenantId, $meetingId, $normalized, $templateName, 'failed', null, $err, $payload);
        }

        $msgId = (string) $body['messages'][0]['id'];
        return $this->recordLog($tenantId, $meetingId, $normalized, $templateName, 'sent', $msgId, null, $payload);
    }

    public function handleStatusWebhook(array $payload): int
    {
        $updated = 0;
        foreach (($payload['entry'] ?? []) as $entry) {
            foreach (($entry['changes'] ?? []) as $change) {
                foreach (($change['value']['statuses'] ?? []) as $st) {
                    $msgId  = (string) ($st['id'] ?? '');
                    $status = (string) ($st['status'] ?? '');
                    if ($msgId === '' || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
                        continue;
                    }
                    $err = $status === 'failed' && ! empty($st['errors'][0]['message']) ? (string) $st['errors'][0]['message'] : null;
                    $this->logs->where('external_message_id', $msgId)->set([
                        'delivery_status' => $status,
                        'error_message'   => $err,
                    ])->update();
                    $updated++;
                }
            }
        }
        return $updated;
    }

    private function mapTemplateParameters(string $templateKey, array $v): array
    {
        return match ($templateKey) {
            'confirmation' => [
                $v['client_name'] ?? 'Customer',
                $v['company_name'] ?? 'Glopixcel',
                $v['meeting_title'] ?? 'Meeting',
                $v['meeting_date'] ?? '',
                $v['meeting_time'] ?? '',
                $v['meeting_duration'] ?? '30 mins',
                $v['employee_name'] ?? 'Team',
                $v['meeting_link'] ?? '',
                $v['company_name'] ?? 'Glopixcel',
            ],
            'reminder' => [
                $v['client_name'] ?? 'Customer',
                $v['meeting_title'] ?? 'Meeting',
                $v['meeting_date'] ?? '',
                $v['meeting_time'] ?? '',
                $v['meeting_link'] ?? '',
            ],
            'rescheduled' => [
                $v['client_name'] ?? 'Customer',
                $v['meeting_date'] ?? '',
                $v['meeting_time'] ?? '',
                $v['meeting_link'] ?? '',
            ],
            'cancelled' => [
                $v['client_name'] ?? 'Customer',
                $v['meeting_date'] ?? '',
                $v['meeting_time'] ?? '',
            ],
            default => [],
        };
    }

    private function recordLog(
        int $tenantId,
        int $meetingId,
        string $recipient,
        string $templateName,
        string $status,
        ?string $externalId,
        ?string $error,
        array $payload = []
    ): array {
        $now = date('Y-m-d H:i:s');
        $this->logs->insert([
            'tenant_id'           => $tenantId,
            'meeting_id'          => $meetingId,
            'channel'             => 'whatsapp',
            'recipient'           => mb_substr($recipient, 0, 190),
            'template_name'       => mb_substr($templateName, 0, 120),
            'external_message_id' => $externalId,
            'delivery_status'     => $status,
            'retry_count'         => 0,
            'error_message'       => $error ? mb_substr($error, 0, 480) : null,
            'payload_json'        => $payload !== [] ? json_encode($payload, JSON_UNESCAPED_UNICODE) : null,
            'sent_at'             => $status === 'sent' ? $now : null,
            'created_at'          => $now,
        ]);

        return [
            'ok'                  => in_array($status, ['sent', 'delivered', 'read'], true),
            'status'              => $status,
            'external_message_id' => $externalId,
            'message'             => $error ?? 'WhatsApp notification sent.',
        ];
    }
}
