<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class InvoiceItemModel extends Model
{
    protected $table         = 'invoice_items';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'invoice_id', 'item_name', 'description', 'quantity',
        'unit_price', 'discount_percent', 'gst_percent', 'line_total', 'created_at',
    ];
}
