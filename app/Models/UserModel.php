<?php

declare(strict_types=1);

namespace App\Models;

use App\Entities\User;
use CodeIgniter\Shield\Models\UserModel as ShieldUserModel;

class UserModel extends ShieldUserModel
{
    protected $returnType = User::class;

    protected function initialize(): void
    {
        parent::initialize();

        $this->allowedFields = array_merge($this->allowedFields, [
            'full_name',
            'phone_number',
            'last_login_at',
            'tenant_id',
        ]);
    }

    /**
     * Return active CRM users for assignment dropdowns.
     *
     * @return list<array<string, mixed>>
     */
    public function getActiveAssignees(): array
    {
        return $this->db->table($this->table)
            ->select('id, username, full_name, phone_number')
            ->where('active', 1)
            ->where('deleted_at', null)
            ->orderBy('full_name', 'ASC')
            ->orderBy('username', 'ASC')
            ->get()
            ->getResultArray();
    }
}
