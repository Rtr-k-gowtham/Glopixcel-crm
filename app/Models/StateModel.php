<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class StateModel extends Model
{
    protected $table         = 'states';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['name', 'code', 'is_ut', 'is_active'];

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveList(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->findAll();
    }
}
