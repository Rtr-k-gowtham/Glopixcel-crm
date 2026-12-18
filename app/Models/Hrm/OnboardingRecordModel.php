<?php

declare(strict_types=1);

namespace App\Models\Hrm;

use CodeIgniter\Model;

class OnboardingRecordModel extends Model
{
    protected $table         = 'hr_onboarding_records';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'employee_id', 'template_id', 'status', 'progress_percent',
        'started_at', 'completed_at', 'approved_by',
    ];
}
