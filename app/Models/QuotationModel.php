<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class QuotationModel extends Model
{
    protected $table          = 'quotations';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useSoftDeletes = true;
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'tenant_id',
        'quotation_number',
        'lead_id',
        'deal_id',
        'client_id',
        'sales_order_id',
        'converted_invoice_id',
        'company_name',
        'contact_person',
        'phone_number',
        'email',
        'billing_address',
        'gstin',
        'quote_date',
        'valid_until',
        'subtotal',
        'discount_total',
        'tax_total',
        'grand_total',
        'status',
        'terms',
        'scope_of_work',
        'features',
        'notes',
        'owner_id',
        'created_by',
    ];
}
