<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class HolidayModel extends Model
{
    protected $table         = 'tm_holidays';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['tenant_id', 'company_id', 'branch_id', 'holiday_date', 'name', 'is_optional'];
}
