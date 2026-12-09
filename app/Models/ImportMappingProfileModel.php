<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ImportMappingProfileModel extends Model
{
    protected $table         = 'import_mapping_profiles';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'profile_name',
        'source_system',
        'file_type',
        'structural_fingerprint',
        'worksheet_config',
        'mapping_config',
        'transformation_config',
        'duplicate_config',
        'master_aliases',
        'import_mode',
        'version',
        'created_by',
        'updated_by',
    ];
}
