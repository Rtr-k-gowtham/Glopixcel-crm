<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class BranchModel extends Model
{
    protected $table         = 'tm_branches';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['tenant_id', 'company_id', 'code', 'name', 'city', 'timezone', 'status'];
}
