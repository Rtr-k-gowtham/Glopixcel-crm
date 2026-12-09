<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use RuntimeException;

/**
 * Seeds Indian States, Union Territories, and Districts.
 *
 * Dataset source: sab99r/Indian-States-And-Districts augmented with
 * Government of India LGD 2020 UT Reorganization (28 States, 8 UTs, 725 Districts).
 * Updated: 2026-12-09.
 */
class StatesDistrictsSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = APPPATH . 'Database/Data/india_states_districts.json';
        if (! is_file($jsonPath)) {
            throw new RuntimeException('Indian states and districts dataset missing: ' . $jsonPath);
        }

        $payload = json_decode((string) file_get_contents($jsonPath), true);
        if (! is_array($payload) || empty($payload['states'])) {
            throw new RuntimeException('Invalid Indian states and districts dataset.');
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();

        try {
            foreach ($payload['states'] as $stateRow) {
                $existingState = $this->db->table('states')
                    ->where('name', $stateRow['name'])
                    ->get()
                    ->getRowArray();

                if ($existingState !== null) {
                    $stateId = (int) $existingState['id'];
                } else {
                    $this->db->table('states')->insert([
                        'name'       => $stateRow['name'],
                        'code'       => $stateRow['code'],
                        'is_ut'      => (int) ($stateRow['is_ut'] ?? 0),
                        'is_active'  => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $stateId = (int) $this->db->insertID();
                }

                $existingDistricts = $this->db->table('districts')
                    ->select('name')
                    ->where('state_id', $stateId)
                    ->get()
                    ->getResultArray();
                $existingSet = array_flip(array_column($existingDistricts, 'name'));

                $batch = [];
                foreach ($stateRow['districts'] as $districtName) {
                    if (! isset($existingSet[$districtName])) {
                        $batch[] = [
                            'state_id'   => $stateId,
                            'name'       => $districtName,
                            'is_active'  => 1,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                if ($batch !== []) {
                    $this->db->table('districts')->insertBatch($batch);
                }
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}
