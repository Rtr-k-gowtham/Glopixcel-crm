<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class LeadNoteModel extends Model
{
    protected $table         = 'lead_notes';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['lead_id', 'note', 'created_by'];
}
