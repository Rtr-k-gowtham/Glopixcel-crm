<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\UserModel;
use App\Services\ActivityLogService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Entities\UserIdentity;
use CodeIgniter\Shield\Models\UserIdentityModel;

class AuthController extends BaseController
{
    private ActivityLogService $activityLog;

    public function __construct()
    {
        $this->activityLog = new ActivityLogService();
    }

    public function loginView(): string|RedirectResponse
    {
        if (auth('session')->loggedIn()) {
            return redirect()->to('/dashboard');
        }

        return view('auth/login', [
            'title' => 'Sign In — Glopixcel CRM',
        ]);
    }

    public function attemptLogin(): RedirectResponse
    {
        $rules = [
            'login'    => 'required|min_length[3]|max_length[254]',
            'password' => 'required|min_length[6]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $login      = trim((string) $this->request->getPost('login'));
        $password   = (string) $this->request->getPost('password');
        $rememberMe = (bool) $this->request->getPost('remember');

        // Account-level login rate limiting (max 5 failed attempts in 15 minutes since last login/reset/unlock; non-destructive)
        $db          = db_connect();
        $windowStart = \CodeIgniter\I18n\Time::now()->subMinutes(15)->toDateTimeString();

        $lastSuccess = $db->table('auth_logins')
            ->selectMax('date')
            ->where('identifier', $login)
            ->where('success', 1)
            ->where('date >=', $windowStart)
            ->get()
            ->getRowArray();
        if (! empty($lastSuccess['date']) && $lastSuccess['date'] > $windowStart) {
            $windowStart = (string) $lastSuccess['date'];
        }

        $targetUser = model(UserModel::class)->findByCredentials(
            filter_var($login, FILTER_VALIDATE_EMAIL) !== false
                ? ['email' => strtolower($login)]
                : ['username' => $login]
        );
        $resetQ = $db->table('activity_logs')
            ->selectMax('created_at')
            ->where('module', 'auth')
            ->whereIn('action', ['password_reset', 'unlock_login'])
            ->where('created_at >=', $windowStart);
        if ($targetUser !== null) {
            $resetQ->where('user_id', (int) $targetUser->id);
        } else {
            $resetQ->like('description', $login);
        }
        $lastReset = $resetQ->get()->getRowArray();
        if (! empty($lastReset['created_at']) && $lastReset['created_at'] > $windowStart) {
            $windowStart = (string) $lastReset['created_at'];
        }

        $recentFailed = $db->table('auth_logins')
            ->where('identifier', $login)
            ->where('success', 0)
            ->where('date >', $windowStart)
            ->countAllResults();

        if ($recentFailed >= 5) {
            return redirect()->back()->withInput()->with(
                'error',
                'Too many failed login attempts for this account. Please wait 15 minutes or reset your password.'
            );
        }

        $credentials = filter_var($login, FILTER_VALIDATE_EMAIL) !== false
            ? ['email' => $login, 'password' => $password]
            : ['username' => $login, 'password' => $password];

        /** @var Session $authenticator */
        $authenticator = auth('session');
        $result        = $authenticator->remember($rememberMe)->attempt($credentials);

        if (! $result->isOK()) {
            return redirect()->back()->withInput()->with('error', $result->reason() ?: 'Invalid credentials.');
        }

        $user = $authenticator->user();
        if ($user === null || ! $user->isActivated() || $user->isBanned()) {
            $authenticator->logout();

            return redirect()->back()->withInput()->with(
                'error',
                'Your account is inactive or suspended. Please contact your CRM administrator.'
            );
        }

        // Regenerate session ID on login & track last_login_at
        session()->regenerate(true);
        model(UserModel::class)->update($user->id, [
            'last_login_at' => date('Y-m-d H:i:s'),
        ]);

        $this->activityLog->log('auth', 'login', 'User signed in to Glopixcel CRM', null, (int) $user->id);

        $redirectTo = session()->getTempdata('beforeLoginUrl') ?: '/dashboard';
        session()->removeTempdata('beforeLoginUrl');

        return redirect()->to($redirectTo);
    }

    public function forgotPasswordView(): string|RedirectResponse
    {
        if (auth('session')->loggedIn()) {
            return redirect()->to('/dashboard');
        }

        return view('auth/forgot_password', [
            'title' => 'Forgot Password — Glopixcel CRM',
        ]);
    }

    public function sendResetLink(): RedirectResponse
    {
        if (! $this->validate(['email' => 'required|valid_email'])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $email = strtolower(trim((string) $this->request->getPost('email')));
        $users = model(UserModel::class);
        $user  = $users->findByCredentials(['email' => $email]);

        if ($user !== null && $user->isActivated()) {
            $rawToken    = bin2hex(random_bytes(32));
            $hashedToken = hash('sha256', $rawToken);
            $identityMdl = model(UserIdentityModel::class);

            // Remove prior reset tokens for this user
            $identityMdl->where('user_id', $user->id)
                ->where('type', 'reset-password')
                ->delete();

            $identity = new UserIdentity([
                'user_id' => $user->id,
                'type'    => 'reset-password',
                'name'    => 'password_reset',
                'secret'  => $email,
                'secret2' => $hashedToken,
                'expires' => date('Y-m-d H:i:s', time() + 3600),
            ]);
            $identityMdl->save($identity);

            $resetUrl = site_url('reset-password?token=' . urlencode($rawToken) . '&email=' . urlencode($email));

            $emailService = service('email');
            $emailService->setTo($email);
            $emailService->setSubject('Glopixcel CRM — Password Reset Request');
            $emailService->setMessage(view('auth/email_reset', [
                'name'     => $user->getDisplayName(),
                'resetUrl' => $resetUrl,
            ]));

            // Attempt mail delivery; never expose error details or credentials
            @$emailService->send();
            $this->activityLog->log('auth', 'password_reset_requested', 'Password reset token generated', null, (int) $user->id);
        }

        return redirect()->to('/forgot-password')->with(
            'success',
            'If an active account matches that email, a password reset link has been sent. Please check your inbox (requires configured SMTP).'
        );
    }

    public function resetPasswordView(): string|RedirectResponse
    {
        $token = (string) $this->request->getGet('token');
        $email = (string) $this->request->getGet('email');

        if ($token === '' || $email === '') {
            return redirect()->to('/forgot-password')->with('error', 'Invalid or incomplete password reset link.');
        }

        return view('auth/reset_password', [
            'title' => 'Reset Password — Glopixcel CRM',
            'token' => $token,
            'email' => $email,
        ]);
    }

    public function performPasswordReset(): RedirectResponse
    {
        $rules = [
            'email'            => 'required|valid_email',
            'token'            => 'required|min_length[32]',
            'password'         => 'required|min_length[8]|strong_password',
            'password_confirm' => 'required|matches[password]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $email       = strtolower(trim((string) $this->request->getPost('email')));
        $rawToken    = (string) $this->request->getPost('token');
        $hashedToken = hash('sha256', $rawToken);

        $identityMdl = model(UserIdentityModel::class);
        $identity    = $identityMdl->where('type', 'reset-password')
            ->where('secret', $email)
            ->where('secret2', $hashedToken)
            ->first();

        if ($identity === null || strtotime((string) $identity->expires) < time()) {
            return redirect()->to('/forgot-password')->with('error', 'This password reset link is invalid or has expired.');
        }

        $users = model(UserModel::class);
        $user  = $users->findById((int) $identity->user_id);
        if ($user === null) {
            return redirect()->to('/forgot-password')->with('error', 'User account could not be found.');
        }

        $user->password = (string) $this->request->getPost('password');
        $users->save($user);

        $identityMdl->delete($identity->id);

        // Log password_reset event (automatically resets the 15-minute lockout window without deleting auth_logins audit history)
        $this->activityLog->log('auth', 'password_reset', 'Password reset completed', null, (int) $user->id);

        return redirect()->to('/login')->with('success', 'Your password has been updated. You may now sign in.');
    }

    public function logout(): RedirectResponse
    {
        $uid = auth('session')->id();
        if ($uid) {
            $this->activityLog->log('auth', 'logout', 'User signed out', null, (int) $uid);
        }

        auth('session')->logout();
        session()->destroy();

        return redirect()->to('/login')->with('success', 'You have been signed out.');
    }

    public function profileView(): string
    {
        return view('auth/profile', [
            'title'       => 'My Profile',
            'breadcrumbs' => [['label' => 'Profile']],
            'user'        => crm_current_user(),
        ]);
    }

    public function updateProfile()
    {
        $user = crm_current_user();
        if ($user === null) {
            return crm_json_error('Unauthorized', [], 401);
        }

        $rules = [
            'full_name'    => 'required|min_length[2]|max_length[120]',
            'phone_number' => 'permit_empty|max_length[25]|regex_match[/^[0-9+\-\s()]{7,25}$/]',
        ];

        if (! $this->validate($rules)) {
            if ($this->request->isAJAX()) {
                return crm_json_error('Validation failed', $this->validator->getErrors(), 422);
            }

            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        model(UserModel::class)->update($user->id, [
            'full_name'    => trim((string) $this->request->getPost('full_name')),
            'phone_number' => trim((string) $this->request->getPost('phone_number')) ?: null,
        ]);

        $this->activityLog->log('profile', 'updated', 'Updated personal profile details', null, (int) $user->id);

        if ($this->request->isAJAX()) {
            return crm_json_success('Profile updated successfully.');
        }

        return redirect()->to('/profile')->with('success', 'Profile updated successfully.');
    }

    public function changePassword()
    {
        $user = crm_current_user();
        if ($user === null) {
            return crm_json_error('Unauthorized', [], 401);
        }

        $rules = [
            'current_password' => 'required',
            'new_password'     => 'required|min_length[8]|strong_password',
            'confirm_password' => 'required|matches[new_password]',
        ];

        if (! $this->validate($rules)) {
            if ($this->request->isAJAX()) {
                return crm_json_error('Validation failed', $this->validator->getErrors(), 422);
            }

            return redirect()->back()->with('errors', $this->validator->getErrors());
        }

        $current = (string) $this->request->getPost('current_password');
        $check   = auth('session')->check([
            'email'    => $user->email,
            'password' => $current,
        ]);

        if (! $check->isOK()) {
            $err = ['current_password' => 'Current password is incorrect.'];
            if ($this->request->isAJAX()) {
                return crm_json_error('Current password is incorrect.', $err, 422);
            }

            return redirect()->back()->with('errors', $err);
        }

        $user->password = (string) $this->request->getPost('new_password');
        model(UserModel::class)->save($user);

        $this->activityLog->log('profile', 'password_changed', 'Changed account password', null, (int) $user->id);

        if ($this->request->isAJAX()) {
            return crm_json_success('Password changed successfully.');
        }

        return redirect()->to('/profile')->with('success', 'Password changed successfully.');
    }
}
