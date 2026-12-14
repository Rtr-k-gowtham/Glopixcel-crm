<?php

declare(strict_types=1);

namespace App\Models\TaskManagement;

use CodeIgniter\Model;

class TaskTemplateModel extends Model
{
    protected $table         = 'tm_task_templates';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['tenant_id', 'name', 'category', 'scope', 'description', 'is_active', 'created_by'];
}
