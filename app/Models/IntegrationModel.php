<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class IntegrationModel extends Model
{
    protected $table         = 'integrations';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['provider', 'name', 'category', 'description', 'icon_name', 'status'];
}
