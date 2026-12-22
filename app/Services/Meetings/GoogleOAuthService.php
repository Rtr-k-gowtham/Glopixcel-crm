<?php

declare(strict_types=1);

namespace App\Services\Meetings;

use App\Models\Meetings\GoogleAccountModel;
use App\Services\Integrations\OAuthConnectionService;
use App\Services\Integrations\TokenEncryptionService;
use Config\Integrations as IntegrationsConfig;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendar;
use Google\Service\Oauth2 as GoogleOauth2;
use RuntimeException;

class GoogleOAuthService
{
    public const SCOPES = [
        'https://www.googleapis.com/auth/calendar.events',
        'https://www.googleapis.com/auth/calendar.readonly',
        'https://www.googleapis.com/auth/userinfo.email',
        'https://www.googleapis.com/auth/userinfo.profile',
    ];

    public function __construct(
        private readonly GoogleAccountModel $accounts = new GoogleAccountModel(),
        private readonly TokenEncryptionService $enc = new TokenEncryptionService(),
        private readonly OAuthConnectionService $oauthState = new OAuthConnectionService()
    ) {
    }

    public function isOAuthConfigured(): bool
    {
        $cfg = config(IntegrationsConfig::class);
        return $cfg->googleClientId !== '' && $cfg->googleClientSecret !== '';
    }

    public function getAuthorizationUrl(int $tenantId, int $userId, string $redirectAfter = '/integrations/google-meet'): string
    {
        $cfg = config(IntegrationsConfig::class);
        if (! $this->isOAuthConfigured()) {
            throw new RuntimeException('Google OAuth Client ID and Secret are not configured in .env (GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET).');
        }

        $client = $this->makeBaseClient($cfg->googleMeetRedirectUri);
        $state  = $this->oauthState->createState($tenantId, $userId, 'google_meet', $redirectAfter);
        $client->setState($state);

        return $client->createAuthUrl();
    }

    public function handleCallback(string $code, string $state): array
    {
        $stateRow = $this->oauthState->consumeState($state, 'google_meet');
        $tenantId = (int) $stateRow['tenant_id'];
        $userId   = (int) $stateRow['user_id'];
        $cfg      = config(IntegrationsConfig::class);

        $client = $this->makeBaseClient($cfg->googleMeetRedirectUri);
        $token  = $client->fetchAccessTokenWithAuthCode($code);

        if (isset($token['error']) || empty($token['access_token'])) {
            $err = (string) ($token['error_description'] ?? $token['error'] ?? 'Google OAuth authorization failed.');
            throw new RuntimeException($err);
        }

        $client->setAccessToken($token);
        $oauth2   = new GoogleOauth2($client);
        $userInfo = $oauth2->userinfo->get();
        $email    = strtolower(trim((string) ($userInfo->email ?? '')));
        if ($email === '') {
            throw new RuntimeException('Unable to read authorized Google account email address.');
        }

        $now       = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', time() + (int) ($token['expires_in'] ?? 3600));
        $refresh   = isset($token['refresh_token']) ? trim((string) $token['refresh_token']) : '';

        $existing = $this->accounts
            ->where('tenant_id', $tenantId)
            ->where('google_email', $email)
            ->where('authentication_type', 'oauth2')
            ->first();

        $hasAnyDefault = $this->accounts->where('tenant_id', $tenantId)->where('is_default', 1)->countAllResults() > 0;

        $saveData = [
            'tenant_id'              => $tenantId,
            'user_id'                => $userId,
            'google_email'           => $email,
            'authentication_type'    => 'oauth2',
            'encrypted_access_token' => $this->enc->encrypt((string) $token['access_token']),
            'token_expiry'           => $expiresAt,
            'calendar_id'            => $existing['calendar_id'] ?? 'primary',
            'scopes'                 => implode(' ', self::SCOPES),
            'meet_enabled'           => 1,
            'is_default'             => $existing ? (int) $existing['is_default'] : ($hasAnyDefault ? 0 : 1),
            'connection_status'      => 'connected',
            'last_error'             => null,
            'last_sync_at'           => $now,
        ];
        if ($refresh !== '') {
            $saveData['encrypted_refresh_token'] = $this->enc->encrypt($refresh);
        }

        if ($existing) {
            $accountId = (int) $existing['id'];
            $this->accounts->update($accountId, $saveData);
        } else {
            $this->accounts->insert($saveData);
            $accountId = (int) $this->accounts->getInsertID();
        }

        return [
            'account_id'     => $accountId,
            'google_email'   => $email,
            'redirect_after' => $stateRow['redirect_after'] ?: '/integrations/google-meet',
        ];
    }

    /**
     * Configure Google Workspace Service Account with Domain-Wide Delegation (DWD).
     * Never stores raw service JSON in plaintext or inside public directories.
     */
    public function saveServiceAccountConnection(int $tenantId, int $userId, string $impersonatedEmail, ?string $rawJson = null, string $calendarId = 'primary'): array
    {
        $impersonatedEmail = strtolower(trim($impersonatedEmail));
        if (! filter_var($impersonatedEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('A valid Google Workspace organizer email address is required for impersonation.');
        }

        $cfg = config(IntegrationsConfig::class);
        if ($cfg->googleWorkspaceDomain !== '') {
            $domain = strtolower((string) substr(strrchr($impersonatedEmail, '@') ?: '', 1));
            if ($domain !== strtolower($cfg->googleWorkspaceDomain)) {
                throw new RuntimeException("Impersonated email must belong to approved Workspace domain ({$cfg->googleWorkspaceDomain}).");
            }
        }

        $jsonPayload = trim((string) ($rawJson ?? ''));
        $jsonPath    = $cfg->googleServiceAccountJson;

        if ($jsonPayload !== '') {
            $decoded = json_decode($jsonPayload, true);
            if (! is_array($decoded) || ($decoded['type'] ?? '') !== 'service_account' || empty($decoded['private_key']) || empty($decoded['client_email'])) {
                throw new RuntimeException('Invalid Google Service Account JSON. Ensure type=service_account with valid private_key and client_email.');
            }
            $serviceEmail = strtolower(trim((string) $decoded['client_email']));
        } elseif ($jsonPath !== '' && is_file($jsonPath)) {
            $decoded = json_decode((string) file_get_contents($jsonPath), true);
            if (! is_array($decoded) || ($decoded['type'] ?? '') !== 'service_account') {
                throw new RuntimeException('Configured GOOGLE_SERVICE_ACCOUNT_JSON file is not a valid service_account credential.');
            }
            $serviceEmail = strtolower(trim((string) $decoded['client_email']));
        } else {
            throw new RuntimeException('Provide a valid Service Account JSON credential or configure GOOGLE_SERVICE_ACCOUNT_JSON outside the public directory.');
        }

        $existing = $this->accounts
            ->where('tenant_id', $tenantId)
            ->where('authentication_type', 'service_account')
            ->where('impersonated_email', $impersonatedEmail)
            ->first();

        $hasAnyDefault = $this->accounts->where('tenant_id', $tenantId)->where('is_default', 1)->countAllResults() > 0;
        $data = [
            'tenant_id'                 => $tenantId,
            'user_id'                   => $userId,
            'google_email'              => $serviceEmail,
            'authentication_type'       => 'service_account',
            'impersonated_email'        => $impersonatedEmail,
            'encrypted_service_json'    => $jsonPayload !== '' ? $this->enc->encrypt($jsonPayload) : ($existing['encrypted_service_json'] ?? null),
            'service_account_json_path' => $jsonPayload === '' && $jsonPath !== '' ? $jsonPath : null,
            'calendar_id'               => trim($calendarId) ?: 'primary',
            'scopes'                    => 'https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.readonly',
            'meet_enabled'              => 1,
            'is_default'                => $existing ? (int) $existing['is_default'] : ($hasAnyDefault ? 0 : 1),
            'connection_status'         => 'connected',
            'last_error'                => null,
            'last_sync_at'              => date('Y-m-d H:i:s'),
        ];

        if ($existing) {
            $id = (int) $existing['id'];
            $this->accounts->update($id, $data);
        } else {
            $this->accounts->insert($data);
            $id = (int) $this->accounts->getInsertID();
        }

        return $this->testConnection($id, $tenantId);
    }

    public function getAuthenticatedClient(int $accountId, int $tenantId): GoogleClient
    {
        $acc = $this->accounts->where('id', $accountId)->where('tenant_id', $tenantId)->first();
        if (! $acc) {
            throw new RuntimeException('Google account configuration not found.');
        }

        if ($acc['connection_status'] === 'disconnected') {
            throw new RuntimeException('Google account is disconnected. Please reconnect in Settings -> Integrations -> Google Meet.');
        }

        if ($acc['authentication_type'] === 'service_account') {
            return $this->buildServiceAccountClient($acc);
        }

        return $this->buildOAuthClient($acc);
    }

    public function resolveOrganizerAccount(int $tenantId, ?int $organizerUserId = null, ?int $preferredAccountId = null): ?array
    {
        if ($preferredAccountId) {
            $acc = $this->accounts->where('id', $preferredAccountId)->where('tenant_id', $tenantId)->where('connection_status', 'connected')->first();
            if ($acc) {
                return $acc;
            }
        }

        if ($organizerUserId) {
            $userAcc = $this->accounts->where('tenant_id', $tenantId)->where('user_id', $organizerUserId)->where('connection_status', 'connected')->orderBy('is_default', 'DESC')->first();
            if ($userAcc) {
                return $userAcc;
            }
        }

        return $this->accounts->where('tenant_id', $tenantId)->where('connection_status', 'connected')->orderBy('is_default', 'DESC')->orderBy('id', 'ASC')->first() ?: null;
    }

    public function testConnection(int $accountId, int $tenantId): array
    {
        try {
            $acc      = $this->accounts->where('id', $accountId)->where('tenant_id', $tenantId)->first();
            $client   = $this->getAuthenticatedClient($accountId, $tenantId);
            $calendar = new GoogleCalendar($client);
            $calMeta  = $calendar->calendars->get($acc['calendar_id'] ?: 'primary');
            $calList  = $calendar->calendarList->get($acc['calendar_id'] ?: 'primary');
            $confProps = $calList->getConferenceProperties();
            $allowedTypes = $confProps ? (array) $confProps->getAllowedConferenceSolutionTypes() : [];
            $meetSupported = in_array('hangoutsMeet', $allowedTypes, true) || $allowedTypes === [];

            $this->accounts->update($accountId, [
                'connection_status' => 'connected',
                'meet_enabled'      => $meetSupported ? 1 : 0,
                'last_error'        => null,
                'last_sync_at'      => date('Y-m-d H:i:s'),
            ]);

            return [
                'ok'                 => true,
                'account_id'         => $accountId,
                'calendar_summary'   => $calMeta->getSummary(),
                'calendar_timezone'  => $calMeta->getTimeZone(),
                'meet_enabled'       => $meetSupported,
                'conference_types'   => $allowedTypes,
            ];
        } catch (\Throwable $e) {
            $this->accounts->update($accountId, [
                'connection_status' => str_contains(strtolower($e->getMessage()), 'revoked') || str_contains(strtolower($e->getMessage()), 'invalid_grant') ? 'revoked' : 'error',
                'last_error'        => mb_substr($e->getMessage(), 0, 480),
            ]);
            return ['ok' => false, 'account_id' => $accountId, 'message' => $e->getMessage()];
        }
    }

    public function disconnectAccount(int $accountId, int $tenantId): bool
    {
        $acc = $this->accounts->where('id', $accountId)->where('tenant_id', $tenantId)->first();
        if (! $acc) {
            return false;
        }

        if ($acc['authentication_type'] === 'oauth2') {
            $access = $this->enc->decrypt((string) ($acc['encrypted_access_token'] ?? ''));
            if ($access) {
                try {
                    $client = new GoogleClient();
                    $client->revokeToken($access);
                } catch (\Throwable) {
                }
            }
        }

        $this->accounts->update($accountId, [
            'encrypted_refresh_token' => null,
            'encrypted_access_token'  => null,
            'encrypted_service_json'  => null,
            'token_expiry'            => null,
            'connection_status'       => 'disconnected',
            'last_error'              => null,
        ]);

        return true;
    }

    public function listTenantAccounts(int $tenantId): array
    {
        $rows = $this->accounts
            ->select('id, tenant_id, user_id, google_email, authentication_type, impersonated_email, token_expiry, calendar_id, scopes, meet_enabled, is_default, connection_status, last_error, last_sync_at, created_at, updated_at')
            ->where('tenant_id', $tenantId)
            ->orderBy('is_default', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();

        return $rows;
    }

    private function buildOAuthClient(array $acc): GoogleClient
    {
        $cfg = config(IntegrationsConfig::class);
        if (! $this->isOAuthConfigured()) {
            throw new RuntimeException('GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET missing in .env.');
        }

        $client       = $this->makeBaseClient($cfg->googleMeetRedirectUri);
        $accessToken  = $this->enc->decrypt((string) ($acc['encrypted_access_token'] ?? ''));
        $refreshToken = $this->enc->decrypt((string) ($acc['encrypted_refresh_token'] ?? ''));
        $expiresAt    = ! empty($acc['token_expiry']) ? strtotime((string) $acc['token_expiry']) : 0;

        if ($accessToken) {
            $client->setAccessToken([
                'access_token'  => $accessToken,
                'refresh_token' => $refreshToken ?: null,
                'expires_in'    => max(60, $expiresAt - time()),
            ]);
        }

        if ($expiresAt <= time() + 90 || ! $accessToken) {
            if (! $refreshToken) {
                $this->accounts->update((int) $acc['id'], [
                    'connection_status' => 'expired',
                    'last_error'        => 'Access token expired and no refresh token found. Reconnect Google Account.',
                ]);
                throw new RuntimeException('Google OAuth authorization expired. Please reconnect your Google Account.');
            }

            $refreshed = $client->fetchAccessTokenWithRefreshToken($refreshToken);
            if (isset($refreshed['error']) || empty($refreshed['access_token'])) {
                $errMsg = (string) ($refreshed['error_description'] ?? $refreshed['error'] ?? 'Failed to refresh Google token.');
                $isRevoked = str_contains(strtolower($errMsg), 'invalid_grant') || str_contains(strtolower($errMsg), 'revoked');
                $this->accounts->update((int) $acc['id'], [
                    'connection_status' => $isRevoked ? 'revoked' : 'expired',
                    'last_error'        => mb_substr($errMsg, 0, 480),
                ]);
                throw new RuntimeException('Google authorization error: ' . $errMsg);
            }

            $update = [
                'encrypted_access_token' => $this->enc->encrypt((string) $refreshed['access_token']),
                'token_expiry'           => date('Y-m-d H:i:s', time() + (int) ($refreshed['expires_in'] ?? 3600)),
                'connection_status'      => 'connected',
                'last_error'             => null,
            ];
            if (! empty($refreshed['refresh_token'])) {
                $update['encrypted_refresh_token'] = $this->enc->encrypt((string) $refreshed['refresh_token']);
            }
            $this->accounts->update((int) $acc['id'], $update);
        }

        return $client;
    }

    private function buildServiceAccountClient(array $acc): GoogleClient
    {
        $impersonated = trim((string) ($acc['impersonated_email'] ?? ''));
        if ($impersonated === '') {
            throw new RuntimeException('Service Account requires an approved Workspace organizer email (Domain-Wide Delegation).');
        }

        $client = new GoogleClient();
        $client->setApplicationName('Glopixcel CRM Google Meet');
        $client->setScopes([
            'https://www.googleapis.com/auth/calendar.events',
            'https://www.googleapis.com/auth/calendar.readonly',
        ]);

        $rawJson = $this->enc->decrypt((string) ($acc['encrypted_service_json'] ?? ''));
        if ($rawJson) {
            $decoded = json_decode($rawJson, true);
            if (! is_array($decoded)) {
                throw new RuntimeException('Stored encrypted Service Account credential could not be parsed.');
            }
            $client->setAuthConfig($decoded);
        } elseif (! empty($acc['service_account_json_path']) && is_file((string) $acc['service_account_json_path'])) {
            $client->setAuthConfig((string) $acc['service_account_json_path']);
        } else {
            throw new RuntimeException('Google Service Account JSON file not found.');
        }

        $client->setSubject($impersonated);

        return $client;
    }

    private function makeBaseClient(string $redirectUri): GoogleClient
    {
        $cfg    = config(IntegrationsConfig::class);
        $client = new GoogleClient();
        $client->setApplicationName('Glopixcel CRM Google Meet');
        $client->setClientId($cfg->googleClientId);
        $client->setClientSecret($cfg->googleClientSecret);
        $client->setRedirectUri($redirectUri);
        $client->setScopes(self::SCOPES);
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        return $client;
    }
}
