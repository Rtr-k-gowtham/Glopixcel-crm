<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ProductModel extends Model
{
    protected $table         = 'products';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['product_code', 'name', 'description', 'is_active'];

    /**
     * @return list<array<string, mixed>>
     */
    public function getActiveList(): array
    {
        return $this->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->findAll();
    }

    public function isReferenced(int $id): bool
    {
        return $this->db->table('leads')->where('product_id', $id)->countAllResults() > 0;
    }
}
