<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ImportStagingRowModel extends Model
{
    protected $table         = 'import_staging_rows';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'import_session_id',
        'worksheet_name',
        'source_row_number',
        'raw_data',
        'mapped_data',
        'normalized_data',
        'validation_status',
        'validation_errors',
        'warnings',
        'duplicate_status',
        'duplicate_score',
        'matched_record_id',
        'matched_fields',
        'conflicting_fields',
        'selected_action',
        'processing_status',
        'idempotency_key',
    ];
}
