<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class DealModel extends Model
{
    protected $table          = 'deals';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'deal_code',
        'lead_id',
        'converted_client_id',
        'title',
        'company_name',
        'contact_person',
        'phone_number',
        'email',
        'state_id',
        'district_id',
        'product_id',
        'volume_id',
        'meeting_type',
        'stage_id',
        'deal_value',
        'probability',
        'weighted_value',
        'expected_close_date',
        'actual_close_date',
        'status',
        'loss_reason',
        'loss_notes',
        'is_locked',
        'owner_id',
        'notes',
        'created_by',
    ];
}
