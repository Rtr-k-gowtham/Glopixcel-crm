<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ClientModel extends Model
{
    protected $table          = 'clients';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'tenant_id',
        'client_code',
        'company_name',
        'contact_person',
        'phone_number',
        'email',
        'gstin',
        'billing_address',
        'state_id',
        'district_id',
        'industry',
        'source_lead_id',
        'source_deal_id',
        'owner_id',
        'status',
        'notes',
        'created_by',
    ];
}
