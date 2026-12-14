<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class DealStageModel extends Model
{
    protected $table          = 'deal_stages';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'name',
        'slug',
        'probability',
        'color',
        'sort_order',
        'is_won',
        'is_lost',
        'is_active',
    ];
}
