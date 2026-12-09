<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ImportJobModel extends Model
{
    protected $table         = 'import_jobs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'import_session_id',
        'status',
        'progress',
        'total_rows',
        'processed_rows',
        'batch_size',
        'retry_count',
        'last_error',
        'started_at',
        'completed_at',
    ];
}
