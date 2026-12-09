<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use CodeIgniter\Database\BaseConnection;

class MasterMatchingService
{
    private BaseConnection $db;
    private FuzzyMatchingService $fuzzy;

    private array $leadTypes = [];
    private array $volumes = [];
    private array $products = [];
    private array $users = [];
    private array $aliases = [];

    public function __construct()
    {
        $this->db    = db_connect();
        $this->fuzzy = new FuzzyMatchingService();
        $this->loadCatalog();
    }

    public function reload(): void
    {
        $this->leadTypes = [];
        $this->volumes   = [];
        $this->products  = [];
        $this->users     = [];
        $this->aliases   = [];
        $this->loadCatalog();
    }

    private function loadCatalog(): void
    {
        foreach ($this->db->table('lead_types')->where('is_active', 1)->get()->getResultArray() as $r) {
            $this->leadTypes[mb_strtolower(trim($r['name']), 'UTF-8')] = $r;
        }
        foreach ($this->db->table('volumes')->where('is_active', 1)->get()->getResultArray() as $r) {
            $this->volumes[mb_strtolower(trim($r['name']), 'UTF-8')] = $r;
        }
        foreach ($this->db->table('products')->where('is_active', 1)->get()->getResultArray() as $r) {
            $this->products[mb_strtolower(trim($r['name']), 'UTF-8')]         = $r;
            $this->products[mb_strtolower(trim($r['product_code']), 'UTF-8')] = $r;
        }
        foreach ($this->db->table('users')->select('id, username, full_name')->where('active', 1)->where('deleted_at', null)->get()->getResultArray() as $u) {
            $this->users[mb_strtolower(trim($u['username']), 'UTF-8')] = $u;
            if (! empty($u['full_name'])) {
                $this->users[mb_strtolower(trim($u['full_name']), 'UTF-8')] = $u;
            }
        }
        foreach ($this->db->table('import_master_mappings')->where('status', 'approved')->get()->getResultArray() as $m) {
            $this->aliases[$m['master_type']][$m['normalized_value']] = $m;
        }
    }

    /**
     * Match a value against an active CRM master or configurable alias table.
     *
     * @return array{matched: bool, id: ?int, label: ?string, via: string, suggestion: ?string, error: ?string}
     */
    public function matchMaster(string $masterType, ?string $rawVal): array
    {
        $val = trim((string) ($rawVal ?? ''));
        if ($val === '') {
            return ['matched' => true, 'id' => null, 'label' => null, 'via' => 'empty', 'suggestion' => null, 'error' => null];
        }

        $norm = mb_strtolower($val, 'UTF-8');

        if ($masterType === 'meeting_type') {
            if (in_array($norm, ['online', 'offline'], true)) {
                return ['matched' => true, 'id' => null, 'label' => ucfirst($norm), 'via' => 'exact', 'suggestion' => null, 'error' => null];
            }
            if (isset($this->aliases['meeting_type'][$norm])) {
                return ['matched' => true, 'id' => null, 'label' => $this->aliases['meeting_type'][$norm]['destination_label'], 'via' => 'alias', 'suggestion' => null, 'error' => null];
            }

            return ['matched' => false, 'id' => null, 'label' => null, 'via' => 'none', 'suggestion' => null, 'error' => "Unknown Meeting Type '{$val}' (expected Online or Offline)."];
        }

        if ($masterType === 'follow_up_status') {
            if (in_array($norm, ['pending', 'completed', 'cancelled'], true)) {
                return ['matched' => true, 'id' => null, 'label' => ucfirst($norm), 'via' => 'exact', 'suggestion' => null, 'error' => null];
            }

            return ['matched' => false, 'id' => null, 'label' => null, 'via' => 'none', 'suggestion' => null, 'error' => "Invalid Follow-up Status '{$val}'."];
        }

        $pool = match ($masterType) {
            'lead_types' => $this->leadTypes,
            'volumes'    => $this->volumes,
            'products'   => $this->products,
            'users'      => $this->users,
            default      => [],
        };

        if (isset($pool[$norm])) {
            $row = $pool[$norm];

            return [
                'matched'    => true,
                'id'         => (int) $row['id'],
                'label'      => (string) ($row['name'] ?? $row['full_name'] ?? $row['username']),
                'via'        => 'exact',
                'suggestion' => null,
                'error'      => null,
            ];
        }

        if (isset($this->aliases[$masterType][$norm])) {
            $alias = $this->aliases[$masterType][$norm];
            if ($alias['destination_master_id'] !== null) {
                return [
                    'matched'    => true,
                    'id'         => (int) $alias['destination_master_id'],
                    'label'      => (string) $alias['destination_label'],
                    'via'        => 'alias',
                    'suggestion' => null,
                    'error'      => null,
                ];
            }
        }

        // Fuzzy suggestion only (never auto-applied without user resolution)
        $bestSim   = 0.0;
        $bestLabel = null;
        foreach ($pool as $key => $row) {
            $sim = $this->fuzzy->similarity($norm, $key);
            if ($sim > $bestSim) {
                $bestSim   = $sim;
                $bestLabel = (string) ($row['name'] ?? $row['full_name'] ?? $row['username']);
            }
        }

        return [
            'matched'    => false,
            'id'         => null,
            'label'      => null,
            'via'        => 'none',
            'suggestion' => $bestSim >= 0.78 ? $bestLabel : null,
            'error'      => "Unmatched {$masterType} value '{$val}'" . ($bestSim >= 0.78 && $bestLabel ? " (did you mean '{$bestLabel}'?)" : '.'),
        ];
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function getLookupSets(): array
    {
        $categories = [];
        foreach (array_merge(array_keys($this->leadTypes), array_keys($this->volumes), array_keys($this->products)) as $k) {
            $categories[$k] = 1;
        }

        return [
            'lead_types' => array_map(static fn ($r) => (int) $r['id'], $this->leadTypes),
            'volumes'    => array_map(static fn ($r) => (int) $r['id'], $this->volumes),
            'products'   => array_map(static fn ($r) => (int) $r['id'], $this->products),
            'categories' => $categories,
        ];
    }

    /**
     * Active catalog list for UI resolution dropdowns.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function getActiveCatalog(): array
    {
        return [
            'lead_types' => array_values($this->leadTypes),
            'volumes'    => array_values($this->volumes),
            'products'   => array_values(array_reduce($this->products, static function (array $acc, array $p): array {
                $acc[$p['id']] = $p;

                return $acc;
            }, [])),
            'users' => array_values(array_reduce($this->users, static function (array $acc, array $u): array {
                $acc[$u['id']] = $u;

                return $acc;
            }, [])),
        ];
    }
}
