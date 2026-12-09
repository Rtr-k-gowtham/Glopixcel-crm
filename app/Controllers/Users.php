<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Entities\User;
use App\Models\UserModel;
use App\Services\ActivityLogService;
use CodeIgniter\HTTP\ResponseInterface;

class Users extends BaseController
{
    public function index(): string
    {
        $authGroups = config('AuthGroups');

        return view('users/index', [
            'title'       => 'User Management',
            'breadcrumbs' => [['label' => 'User Management']],
            'roles'       => $authGroups->groups,
            'permissions' => $authGroups->permissions,
            'matrix'      => $authGroups->matrix,
        ]);
    }

    public function listApi(): ResponseInterface
    {
        $usersModel = model(UserModel::class);
        $users      = $usersModel->withIdentities()->withGroups()->orderBy('id', 'ASC')->findAll();
        $groupsCfg  = config('AuthGroups')->groups;

        $rows = [];
        foreach ($users as $u) {
            $uGroups = $u->getGroups();
            $roleKey = $uGroups[0] ?? 'sales_executive';
            $rows[]  = [
                'id'            => (int) $u->id,
                'username'      => $u->username,
                'full_name'     => $u->getDisplayName(),
                'email'         => $u->email,
                'phone_number'  => $u->phone_number ?? '',
                'role'          => $roleKey,
                'role_title'    => $groupsCfg[$roleKey]['title'] ?? $roleKey,
                'active'        => (int) $u->active,
                'last_login_at' => $u->last_login_at ? crm_format_date($u->last_login_at, 'd M Y, h:i A') : 'Never',
            ];
        }

        return crm_json_success('Users loaded.', $rows);
    }

    public function createApi(): ResponseInterface
    {
        $input      = $this->getPayload();
        $authGroups = array_keys(config('AuthGroups')->groups);

        $rules = [
            'full_name'    => 'required|min_length[2]|max_length[120]',
            'username'     => 'required|min_length[3]|max_length[30]|regex_match[/\A[a-zA-Z0-9\.]+\z/]|is_unique[users.username]',
            'email'        => 'required|valid_email|max_length[254]',
            'phone_number' => 'permit_empty|max_length[25]',
            'role'         => 'required|in_list[' . implode(',', $authGroups) . ']',
            'password'     => 'required|min_length[8]|strong_password',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        $usersModel = model(UserModel::class);
        if ($usersModel->findByCredentials(['email' => $input['email']]) !== null) {
            return crm_json_error('Email address is already registered.', ['email' => 'Email already exists.'], 422);
        }

        $user = new User([
            'username'     => trim((string) $input['username']),
            'full_name'    => trim((string) $input['full_name']),
            'email'        => strtolower(trim((string) $input['email'])),
            'phone_number' => trim((string) ($input['phone_number'] ?? '')) ?: null,
            'password'     => (string) $input['password'],
            'active'       => isset($input['active']) ? (int) $input['active'] : 1,
        ]);

        $usersModel->save($user);
        $saved = $usersModel->findById($usersModel->getInsertID());
        if ($saved !== null) {
            if ((int) ($input['active'] ?? 1) === 1) {
                $saved->activate();
            }
            $saved->syncGroups((string) $input['role']);
        }

        (new ActivityLogService())->log('users', 'created', "Created user {$input['username']} ({$input['role']})");

        return crm_json_success('User account created successfully.', ['id' => $saved?->id], 201);
    }

    public function updateApi(int $id): ResponseInterface
    {
        $usersModel = model(UserModel::class);
        $user       = $usersModel->findById($id);
        if ($user === null) {
            return crm_json_error('User not found.', [], 404);
        }

        $input      = $this->getPayload();
        $authGroups = array_keys(config('AuthGroups')->groups);

        $rules = [
            'full_name'    => 'required|min_length[2]|max_length[120]',
            'phone_number' => 'permit_empty|max_length[25]',
            'role'         => 'required|in_list[' . implode(',', $authGroups) . ']',
            'password'     => 'permit_empty|min_length[8]|strong_password',
        ];

        $validation = service('validation');
        $validation->setRules($rules);
        if (! $validation->run($input)) {
            return crm_json_error('Please check the highlighted fields.', $validation->getErrors(), 422);
        }

        $user->full_name    = trim((string) $input['full_name']);
        $user->phone_number = trim((string) ($input['phone_number'] ?? '')) ?: null;

        if (! empty($input['password'])) {
            $user->password = (string) $input['password'];
        }

        $usersModel->save($user);

        if (isset($input['active'])) {
            if ((int) $input['active'] === 1) {
                $user->activate();
            } else {
                if ((int) auth('session')->id() === $id) {
                    return crm_json_error('You cannot deactivate your own active session account.', [], 422);
                }
                $user->deactivate();
            }
        }

        $user->syncGroups((string) $input['role']);
        (new ActivityLogService())->log('users', 'updated', "Updated user #{$id} ({$input['role']})");

        return crm_json_success('User updated successfully.');
    }

    public function toggleApi(int $id): ResponseInterface
    {
        if ((int) auth('session')->id() === $id) {
            return crm_json_error('You cannot deactivate your own account.', [], 422);
        }

        $usersModel = model(UserModel::class);
        $user       = $usersModel->findById($id);
        if ($user === null) {
            return crm_json_error('User not found.', [], 404);
        }

        if ($user->isActivated()) {
            $user->deactivate();
            $msg = 'User deactivated.';
        } else {
            $user->activate();
            $msg = 'User activated.';
        }

        (new ActivityLogService())->log('users', 'toggled_status', "Toggled user #{$id} status");

        return crm_json_success($msg, ['active' => $user->isActivated() ? 1 : 0]);
    }

    private function getPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }
        $raw = $this->request->getRawInput();

        return is_array($raw) && $raw !== [] ? $raw : (array) $this->request->getPost();
    }
}
