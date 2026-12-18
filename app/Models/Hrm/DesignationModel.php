<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class DesignationModel extends Model
{
    protected $table         = 'hr_designations';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['tenant_id', 'department_id', 'code', 'name', 'level_grade', 'status'];
}
