<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class CompanyModel extends Model
{
    protected $table         = 'tm_companies';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'code', 'name', 'timezone', 'work_start', 'work_end',
        'daily_capacity_hours', 'weekend_days_json', 'status',
    ];
}
