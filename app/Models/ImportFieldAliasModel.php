<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ImportFieldAliasModel extends Model
{
    protected $table         = 'import_field_aliases';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'source_alias',
        'normalized_alias',
        'destination_field',
        'language',
        'scope',
        'user_id',
        'approval_count',
        'rejection_count',
        'status',
        'last_approved_at',
    ];
}
