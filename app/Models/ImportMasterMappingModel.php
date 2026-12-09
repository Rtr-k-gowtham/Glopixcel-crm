<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ImportMasterMappingModel extends Model
{
    protected $table         = 'import_master_mappings';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'master_type',
        'source_value',
        'normalized_value',
        'destination_master_id',
        'destination_label',
        'profile_id',
        'approved_by',
        'status',
    ];
}
