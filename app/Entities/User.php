<?php

declare(strict_types=1);

namespace App\Entities;

use CodeIgniter\Shield\Entities\User as ShieldUser;

class User extends ShieldUser
{
    public function getDisplayName(): string
    {
        $fullName = trim((string) ($this->attributes['full_name'] ?? ''));

        if ($fullName !== '') {
            return $fullName;
        }

        return (string) ($this->attributes['username'] ?? $this->email ?? 'User');
    }

    public function getInitials(): string
    {
        $name  = $this->getDisplayName();
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        if (count($parts) >= 2) {
            return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
        }

        return strtoupper(substr($name, 0, 2));
    }

    public function getPrimaryRoleTitle(): string
    {
        $groups = $this->getGroups();
        if ($groups === []) {
            return 'Sales Executive';
        }

        $authGroups = config('AuthGroups');
        $first      = $groups[0];

        return $authGroups->groups[$first]['title'] ?? ucwords(str_replace('_', ' ', $first));
    }
}
