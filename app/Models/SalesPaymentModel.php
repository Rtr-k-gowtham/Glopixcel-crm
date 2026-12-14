<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class SalesPaymentModel extends Model
{
    protected $table         = 'sales_payments';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'sales_order_id', 'amount', 'payment_date', 'payment_mode',
        'reference_no', 'notes', 'recorded_by', 'created_at',
    ];
}
