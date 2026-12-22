<?php

declare(strict_types=1);

namespace App\Controllers\Meetings;

use App\Services\Meetings\GoogleOAuthService;
use App\Services\Meetings\MeetingSyncService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class GoogleAuthController extends BaseMeetingsController
{
    public function __construct(
        private readonly GoogleOAuthService $oauth = new GoogleOAuthService(),
        private readonly MeetingSyncService $sync = new MeetingSyncService()
    ) {
    }

    public function connect(): ResponseInterface|RedirectResponse
    {
        try {
            $url = $this->oauth->getAuthorizationUrl($this->tenantId(), $this->userId(), '/integrations/google-meet');
            if ($this->wantsJson()) {
                return crm_json_success('Google OAuth URL ready.', ['auth_url' => $url]);
            }
            return redirect()->to($url);
        } catch (\Throwable $e) {
            if ($this->wantsJson()) {
                return crm_json_error($e->getMessage(), [], 422);
            }
            return redirect()->to('/integrations/google-meet')->with('error', $e->getMessage());
        }
    }

    public function callback(): RedirectResponse
    {
        $code  = (string) $this->request->getGet('code');
        $state = (string) $this->request->getGet('state');
        $err   = (string) ($this->request->getGet('error_description') ?: $this->request->getGet('error') ?: '');

        if ($err !== '' || $code === '') {
            return redirect()->to('/integrations/google-meet')->with('error', 'Google authorization failed: ' . ($err ?: 'Missing auth code.'));
        }

        try {
            $res = $this->oauth->handleCallback($code, $state);
            return redirect()->to($res['redirect_after'])->with('success', 'Connected Google Meet account: ' . $res['google_email']);
        } catch (\Throwable $e) {
            return redirect()->to('/integrations/google-meet')->with('error', 'Google OAuth error: ' . $e->getMessage());
        }
    }

    public function saveServiceAccount(): ResponseInterface
    {
        $payload = $this->getPayload();
        try {
            $res = $this->oauth->saveServiceAccountConnection(
                $this->tenantId(),
                $this->userId(),
                (string) ($payload['impersonated_email'] ?? ''),
                $payload['service_account_json'] ?? null,
                (string) ($payload['calendar_id'] ?? 'primary')
            );
            return $res['ok']
                ? crm_json_success('Google Workspace Service Account verified and connected.', $res)
                : crm_json_error('Service Account saved, but Calendar/Meet test failed: ' . ($res['message'] ?? 'Check Domain-Wide Delegation'), $res, 422);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function disconnect(?int $accountId = null): ResponseInterface
    {
        $payload = $this->getPayload();
        $id      = (int) ($accountId ?: ($payload['account_id'] ?? 0));
        if ($id <= 0) {
            return crm_json_error('Google account ID is required.', [], 422);
        }
        $ok = $this->oauth->disconnectAccount($id, $this->tenantId());
        return $ok ? crm_json_success('Google account disconnected and tokens cleared.') : crm_json_error('Account not found.', [], 404);
    }

    public function test(?int $accountId = null): ResponseInterface
    {
        $payload = $this->getPayload();
        $id      = (int) ($accountId ?: ($payload['account_id'] ?? 0));
        if ($id <= 0) {
            $acc = $this->oauth->resolveOrganizerAccount($this->tenantId(), $this->userId());
            if (! $acc) {
                return crm_json_error('No Google account connected yet.', [], 422);
            }
            $id = (int) $acc['id'];
        }

        $res = $this->oauth->testConnection($id, $this->tenantId());
        return $res['ok']
            ? crm_json_success('Google Calendar & Meet connection healthy (' . ($res['calendar_summary'] ?? 'primary') . ').', $res)
            : crm_json_error($res['message'] ?? 'Google Calendar connection test failed.', $res, 422);
    }

    public function triggerSync(): ResponseInterface
    {
        $stats = $this->sync->syncConnectedAccounts($this->tenantId());
        return crm_json_success("Synchronized {$stats['updated_meetings']} meeting(s) across {$stats['accounts']} account(s).", $stats);
    }

    public function watchWebhook(): ResponseInterface
    {
        $channelId = (string) $this->request->getHeaderLine('X-Goog-Channel-ID');
        $token     = (string) $this->request->getHeaderLine('X-Goog-Channel-Token');
        if ($channelId === '' || $token === '') {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'Missing Google push headers.']);
        }

        $res = $this->sync->handlePushWebhook($channelId, $token);
        return $this->response->setStatusCode($res['ok'] ? 200 : 403)->setJSON($res);
    }
}
