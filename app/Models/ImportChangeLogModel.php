<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ImportChangeLogModel extends Model
{
    protected $table         = 'import_change_logs';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'import_session_id',
        'staging_row_id',
        'entity_type',
        'record_id',
        'operation',
        'before_data',
        'after_data',
        'rolled_back',
        'created_at',
    ];
}
