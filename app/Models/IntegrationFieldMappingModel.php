<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class IntegrationFieldMappingModel extends Model
{
    protected $table         = 'integration_field_mappings';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'tenant_id', 'integration_source_id', 'external_field',
        'crm_field', 'default_value', 'is_required',
    ];
}
