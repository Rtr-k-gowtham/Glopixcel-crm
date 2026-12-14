<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class SalesOrderModel extends Model
{
    protected $table          = 'sales_orders';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'order_code',
        'deal_id',
        'lead_id',
        'company_name',
        'contact_person',
        'phone_number',
        'email',
        'product_id',
        'product_name',
        'final_deal_value',
        'advance_amount',
        'balance_due',
        'po_number',
        'actual_close_date',
        'status',
        'owner_id',
        'created_by',
    ];
}
