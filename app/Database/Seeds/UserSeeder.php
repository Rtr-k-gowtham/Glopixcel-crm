<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Entities\User;
use App\Models\UserModel;
use CodeIgniter\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = model(UserModel::class);
        $demoPassword = env('SEED_DEMO_PASSWORD') ?: 'Glopixcel@2026';

        $seedAccounts = [
            [
                'username'     => 'arjun.mehta',
                'full_name'    => 'Arjun Mehta',
                'email'        => 'superadmin@glopixcel.local',
                'phone_number' => '+91 98201 11001',
                'group'        => 'superadmin',
            ],
            [
                'username'     => 'priya.nair',
                'full_name'    => 'Priya Nair',
                'email'        => 'admin@glopixcel.local',
                'phone_number' => '+91 98201 11002',
                'group'        => 'admin',
            ],
            [
                'username'     => 'rohan.kapoor',
                'full_name'    => 'Rohan Kapoor',
                'email'        => 'manager@glopixcel.local',
                'phone_number' => '+91 98201 11003',
                'group'        => 'sales_manager',
            ],
            [
                'username'     => 'ananya.iyer',
                'full_name'    => 'Ananya Iyer',
                'email'        => 'executive@glopixcel.local',
                'phone_number' => '+91 98201 11004',
                'group'        => 'sales_executive',
            ],
            [
                'username'     => 'vikram.sharma',
                'full_name'    => 'Vikram Sharma',
                'email'        => 'vikram@glopixcel.local',
                'phone_number' => '+91 98201 11005',
                'group'        => 'sales_executive',
            ],
        ];

        foreach ($seedAccounts as $account) {
            $existing = $users->findByCredentials(['email' => $account['email']]);
            if ($existing !== null) {
                continue;
            }

            $user = new User([
                'username'     => $account['username'],
                'full_name'    => $account['full_name'],
                'email'        => $account['email'],
                'phone_number' => $account['phone_number'],
                'password'     => $demoPassword,
                'active'       => 1,
            ]);

            $users->save($user);
            $saved = $users->findById($users->getInsertID());
            if ($saved !== null) {
                $saved->activate();
                $saved->syncGroups($account['group']);
            }
        }
    }
}
