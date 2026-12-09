<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class VolumeModel extends Model
{
    protected $table         = 'volumes';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['name', 'description', 'sort_order', 'is_active'];

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveList(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('sort_order', 'ASC')
            ->orderBy('name', 'ASC')
            ->findAll();
    }

    public function isReferenced(int $id): bool
    {
        return $this->db->table('leads')->where('volume_id', $id)->countAllResults() > 0;
    }
}
