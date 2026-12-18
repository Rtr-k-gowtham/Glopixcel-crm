<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class EmploymentTypeModel extends Model
{
    protected $table         = 'hr_employment_types';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['tenant_id', 'code', 'name', 'description', 'status'];
}
