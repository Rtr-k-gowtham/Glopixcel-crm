<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ImportSessionModel extends Model
{
    protected $table         = 'import_sessions';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'import_code',
        'user_id',
        'original_file_name',
        'stored_file_path',
        'file_type',
        'file_size',
        'file_checksum',
        'detected_encoding',
        'detected_delimiter',
        'worksheet_metadata',
        'selected_sheets',
        'header_overrides',
        'import_mode',
        'matching_key',
        'duplicate_strategy',
        'date_format_hint',
        'status',
        'total_rows',
        'valid_rows',
        'warning_rows',
        'invalid_rows',
        'duplicate_rows',
        'inserted_rows',
        'updated_rows',
        'skipped_rows',
        'failed_rows',
        'mapping_profile_id',
        'started_at',
        'completed_at',
    ];
}
