<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class DistrictModel extends Model
{
    protected $table         = 'districts';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['state_id', 'name', 'is_active'];

    /**
     * @return list<array<string, mixed>>
     */
    public function getByState(int $stateId): array
    {
        return $this->where('state_id', $stateId)
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->findAll();
    }

    public function belongsToState(int $districtId, int $stateId): bool
    {
        return $this->where('id', $districtId)
            ->where('state_id', $stateId)
            ->countAllResults() > 0;
    }
}
