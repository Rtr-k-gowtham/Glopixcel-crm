<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(MasterSeeder::class);
        $this->call(StatesDistrictsSeeder::class);
        $this->call(UserSeeder::class);
        $this->call(DemoCrmSeeder::class);
        $this->call(SmartImportSeeder::class);
        $this->call(TaskManagementSeeder::class);
        $this->call(HrmSeeder::class);
    }
}
