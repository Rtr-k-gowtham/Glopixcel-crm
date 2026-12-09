<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ImportColumnModel extends Model
{
    protected $table         = 'import_columns';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'import_session_id',
        'worksheet_name',
        'source_column_index',
        'source_header',
        'normalized_header',
        'detected_data_type',
        'type_consistency',
        'profile_stats',
        'sample_values',
        'destination_field',
        'matching_score',
        'mapping_status',
        'mapping_reason',
        'candidate_scores',
        'transformation_config',
        'default_value',
        'is_ignored',
    ];
}
