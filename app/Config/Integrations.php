<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Integrations extends BaseConfig
{
    public string $metaAppId              = '';
    public string $metaAppSecret          = '';
    public string $metaRedirectUri        = '';
    public string $metaWebhookVerifyToken = '';
    public string $metaGraphVersion       = 'v21.0';

    public string $googleClientId           = '';
    public string $googleClientSecret       = '';
    public string $googleRedirectUri        = '';
    public string $googleMeetRedirectUri    = '';
    public string $googleServiceAccountJson = '';
    public string $googleWorkspaceDomain    = '';
    public string $googleCalendarWebhookUrl = '';

    public string $whatsappPhoneNumberId     = '';
    public string $whatsappBusinessAccountId = '';
    public string $whatsappAccessToken       = '';
    public string $whatsappVerifyToken       = '';
    public string $whatsappAppSecret         = '';
    public string $whatsappGraphVersion      = 'v21.0';

    public function __construct()
    {
        parent::__construct();

        $this->metaAppId              = (string) (env('META_APP_ID') ?: '');
        $this->metaAppSecret          = (string) (env('META_APP_SECRET') ?: '');
        $this->metaRedirectUri        = (string) (env('META_REDIRECT_URI') ?: rtrim(base_url(), '/') . '/api/integrations/meta/callback');
        $this->metaWebhookVerifyToken = (string) (env('META_WEBHOOK_VERIFY_TOKEN') ?: '');
        $this->metaGraphVersion       = (string) (env('META_GRAPH_VERSION') ?: 'v21.0');

        $this->googleClientId           = (string) (env('GOOGLE_CLIENT_ID') ?: '');
        $this->googleClientSecret       = (string) (env('GOOGLE_CLIENT_SECRET') ?: '');
        $this->googleRedirectUri        = (string) (env('GOOGLE_REDIRECT_URI') ?: rtrim(base_url(), '/') . '/api/integrations/google/callback');
        $this->googleMeetRedirectUri    = (string) (env('GOOGLE_MEET_REDIRECT_URI') ?: rtrim(base_url(), '/') . '/api/integrations/google/callback');
        $this->googleServiceAccountJson = (string) (env('GOOGLE_SERVICE_ACCOUNT_JSON') ?: '');
        $this->googleWorkspaceDomain    = (string) (env('GOOGLE_WORKSPACE_DOMAIN') ?: '');
        $this->googleCalendarWebhookUrl = (string) (env('GOOGLE_CALENDAR_WEBHOOK_URL') ?: rtrim(base_url(), '/') . '/api/webhooks/google-calendar');

        $this->whatsappPhoneNumberId     = (string) (env('WHATSAPP_PHONE_NUMBER_ID') ?: '');
        $this->whatsappBusinessAccountId = (string) (env('WHATSAPP_BUSINESS_ACCOUNT_ID') ?: '');
        $this->whatsappAccessToken       = (string) (env('WHATSAPP_ACCESS_TOKEN') ?: '');
        $this->whatsappVerifyToken       = (string) (env('WHATSAPP_VERIFY_TOKEN') ?: '');
        $this->whatsappAppSecret         = (string) (env('WHATSAPP_APP_SECRET') ?: '');
        $this->whatsappGraphVersion      = (string) (env('WHATSAPP_GRAPH_VERSION') ?: 'v21.0');
    }
}
