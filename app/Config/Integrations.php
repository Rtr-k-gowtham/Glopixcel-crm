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

    public string $googleClientId     = '';
    public string $googleClientSecret = '';
    public string $googleRedirectUri  = '';

    public function __construct()
    {
        parent::__construct();

        $this->metaAppId              = (string) (env('META_APP_ID') ?: '');
        $this->metaAppSecret          = (string) (env('META_APP_SECRET') ?: '');
        $this->metaRedirectUri        = (string) (env('META_REDIRECT_URI') ?: rtrim(base_url(), '/') . '/api/integrations/meta/callback');
        $this->metaWebhookVerifyToken = (string) (env('META_WEBHOOK_VERIFY_TOKEN') ?: '');
        $this->metaGraphVersion       = (string) (env('META_GRAPH_VERSION') ?: 'v21.0');

        $this->googleClientId     = (string) (env('GOOGLE_CLIENT_ID') ?: '');
        $this->googleClientSecret = (string) (env('GOOGLE_CLIENT_SECRET') ?: '');
        $this->googleRedirectUri  = (string) (env('GOOGLE_REDIRECT_URI') ?: rtrim(base_url(), '/') . '/api/integrations/google/callback');
    }
}
