<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class DealAttachmentModel extends Model
{
    protected $table          = 'deal_attachments';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = false;
    protected $allowedFields  = [
        'deal_id',
        'file_name',
        'file_path',
        'file_size',
        'uploaded_by',
        'created_at',
    ];
}
