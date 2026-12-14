<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use CodeIgniter\Database\BaseConnection;

class LocationMatchingService
{
    private BaseConnection $db;
    private FuzzyMatchingService $fuzzy;

    private array $statesById = [];
    private array $statesByNorm = [];
    private array $districtsById = [];
    private array $districtsByNameNorm = [];
    private array $stateAliases = [];
    private array $districtAliases = [];

    public function __construct()
    {
        $this->db    = db_connect();
        $this->fuzzy = new FuzzyMatchingService();
        $this->loadCatalog();
    }

    private function loadCatalog(): void
    {
        foreach ($this->db->table('states')->where('is_active', 1)->get()->getResultArray() as $s) {
            $id = (int) $s['id'];
            $this->statesById[$id] = $s;
            $this->statesByNorm[mb_strtolower(trim($s['name']), 'UTF-8')] = $id;
            $this->statesByNorm[mb_strtolower(trim($s['code']), 'UTF-8')] = $id;
        }

        foreach ($this->db->table('districts')->where('is_active', 1)->get()->getResultArray() as $d) {
            $id  = (int) $d['id'];
            $sid = (int) $d['state_id'];
            $this->districtsById[$id] = $d;
            $norm = mb_strtolower(trim($d['name']), 'UTF-8');
            $this->districtsByNameNorm[$norm][] = ['id' => $id, 'state_id' => $sid, 'name' => $d['name']];
        }

        foreach ($this->db->table('import_master_mappings')->where('status', 'approved')->get()->getResultArray() as $m) {
            if ($m['master_type'] === 'states' && $m['destination_master_id']) {
                $this->stateAliases[$m['normalized_value']] = (int) $m['destination_master_id'];
            } elseif ($m['master_type'] === 'districts' && $m['destination_master_id']) {
                $this->districtAliases[$m['normalized_value']] = (int) $m['destination_master_id'];
            }
        }
    }

    /**
     * Resolve State and District values with alias, fuzzy, and parent-child validation.
     * Never silently creates unknown districts or guesses ambiguous multi-state districts.
     *
     * @return array{
     *     state_id: ?int,
     *     state_name: ?string,
     *     district_id: ?int,
     *     district_name: ?string,
     *     score: int,
     *     warnings: list<string>,
     *     errors: list<string>,
     *     suggested_state_id: ?int,
     *     suggested_district_id: ?int
     * }
     */
    public function resolve(?string $rawState, ?string $rawDistrict): array
    {
        $stateVal    = trim((string) ($rawState ?? ''));
        $districtVal = trim((string) ($rawDistrict ?? ''));

        $warnings = [];
        $errors   = [];
        $stateId  = null;
        $distId   = null;
        $score    = 100;
        $suggState = null;
        $suggDist  = null;

        // 1. Resolve State
        if ($stateVal !== '') {
            $normState = mb_strtolower($stateVal, 'UTF-8');
            if (isset($this->statesByNorm[$normState])) {
                $stateId = $this->statesByNorm[$normState];
            } elseif (isset($this->stateAliases[$normState])) {
                $stateId = $this->stateAliases[$normState];
            } else {
                // Fuzzy match against states
                $bestScore = 0.0;
                $bestId    = null;
                foreach ($this->statesById as $id => $sRow) {
                    $sim = $this->fuzzy->similarity($normState, mb_strtolower($sRow['name'], 'UTF-8'));
                    if ($sim > $bestScore) {
                        $bestScore = $sim;
                        $bestId    = $id;
                    }
                }
                if ($bestScore >= 0.88 && $bestId !== null) {
                    $stateId    = $bestId;
                    $score      = (int) round($bestScore * 100);
                    $warnings[] = "Matched State '{$stateVal}' to '{$this->statesById[$bestId]['name']}'.";
                } else {
                    $stateId = $this->createState($stateVal);
                    $warnings[] = "Added new State '{$stateVal}'.";
                }
            }
        }

        // 2. Resolve District
        if ($districtVal !== '') {
            $normDist = mb_strtolower($districtVal, 'UTF-8');
            $matches  = $this->districtsByNameNorm[$normDist] ?? [];

            if ($matches === [] && isset($this->districtAliases[$normDist])) {
                $aliasedId = $this->districtAliases[$normDist];
                if (isset($this->districtsById[$aliasedId])) {
                    $dRow    = $this->districtsById[$aliasedId];
                    $matches = [['id' => $aliasedId, 'state_id' => (int) $dRow['state_id'], 'name' => $dRow['name']]];
                }
            }

            if ($stateId !== null) {
                // Filter candidates belonging to resolved state
                $inState = array_values(array_filter($matches, static fn ($m) => (int) $m['state_id'] === $stateId));
                if (count($inState) === 1) {
                    $distId = (int) $inState[0]['id'];
                } elseif ($matches !== []) {
                    $errors[] = "District '{$districtVal}' does not belong to State '{$this->statesById[$stateId]['name']}'.";
                    $score    = 40;
                } else {
                    // Fuzzy search within resolved state
                    $bestSim = 0.0;
                    $bestDid = null;
                    foreach ($this->districtsById as $did => $dRow) {
                        if ((int) $dRow['state_id'] !== $stateId) {
                            continue;
                        }
                        $sim = $this->fuzzy->similarity($normDist, mb_strtolower($dRow['name'], 'UTF-8'));
                        if ($sim > $bestSim) {
                            $bestSim = $sim;
                            $bestDid = $did;
                        }
                    }
                    if ($bestSim >= 0.88 && $bestDid !== null) {
                        $distId     = $bestDid;
                        $warnings[] = "Matched District '{$districtVal}' to '{$this->districtsById[$bestDid]['name']}'.";
                        $score      = (int) round($bestSim * 100);
                    } else {
                        $distId     = $this->createDistrict($stateId, $districtVal);
                        $warnings[] = "Added new District '{$districtVal}' in '{$this->statesById[$stateId]['name']}'.";
                    }
                }
            } else {
                // No State provided: check if district uniquely identifies a single State
                if (count($matches) === 1) {
                    $distId    = (int) $matches[0]['id'];
                    $suggState = (int) $matches[0]['state_id'];
                    $stateId   = $suggState;
                    $warnings[] = "Auto-suggested State '{$this->statesById[$stateId]['name']}' from District '{$matches[0]['name']}'.";
                } elseif (count($matches) > 1) {
                    $stateNames = array_map(fn ($m) => $this->statesById[$m['state_id']]['name'] ?? '', $matches);
                    $errors[]   = "District '{$districtVal}' exists in multiple states (" . implode(', ', $stateNames) . '). Please specify State.';
                    $score      = 50;
                } else {
                    $warnings[] = "District '{$districtVal}' skipped because no State was provided.";
                }
            }
        }

        return [
            'state_id'              => $stateId,
            'state_name'            => $stateId !== null ? ($this->statesById[$stateId]['name'] ?? null) : null,
            'district_id'           => $distId,
            'district_name'         => $distId !== null ? ($this->districtsById[$distId]['name'] ?? null) : null,
            'score'                 => $score,
            'warnings'              => $warnings,
            'errors'                => $errors,
            'suggested_state_id'    => $suggState,
            'suggested_district_id' => $suggDist,
        ];
    }

    private function createState(string $name): int
    {
        $now  = date('Y-m-d H:i:s');
        $code = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name) ?: 'ST', 0, 3));
        $this->db->table('states')->insert([
            'name'       => $name,
            'code'       => $code,
            'is_ut'      => 0,
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $this->db->insertID();
        $row = ['id' => $id, 'name' => $name, 'code' => $code];
        $this->statesById[$id] = $row;
        $this->statesByNorm[mb_strtolower($name, 'UTF-8')] = $id;
        return $id;
    }

    private function createDistrict(int $stateId, string $name): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('districts')->insert([
            'state_id'   => $stateId,
            'name'       => $name,
            'is_active'  => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $this->db->insertID();
        $row = ['id' => $id, 'state_id' => $stateId, 'name' => $name];
        $this->districtsById[$id] = $row;
        $this->districtsByNameNorm[mb_strtolower($name, 'UTF-8')][] = $row;
        return $id;
    }

    /**
     * Quick normalized set for DataProfiling & ColumnMapping.
     *
     * @return array{states: array<string, int>, districts: array<string, int>}
     */
    public function getLookupSets(): array
    {
        $states = $this->statesByNorm;
        foreach ($this->stateAliases as $k => $id) {
            $states[$k] = $id;
        }
        $districts = array_map(static fn ($arr) => (int) $arr[0]['id'], $this->districtsByNameNorm);
        foreach ($this->districtAliases as $k => $id) {
            $districts[$k] = $id;
        }

        return [
            'states'    => $states,
            'districts' => $districts,
        ];
    }
}
