<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ImportHistoryModel extends Model
{
    protected $table         = 'import_history';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'batch_token',
        'file_name',
        'stored_path',
        'error_report_path',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'duplicate_rows',
        'imported_rows',
        'status',
        'uploaded_by',
    ];
}
