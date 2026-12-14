<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class DepartmentModel extends Model
{
    protected $table         = 'tm_departments';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['tenant_id', 'company_id', 'branch_id', 'code', 'name', 'manager_id', 'status'];
}
