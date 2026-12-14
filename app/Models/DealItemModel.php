<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class DealItemModel extends Model
{
    protected $table          = 'deal_items';
    protected $primaryKey     = 'id';
    protected $returnType     = 'array';
    protected $useTimestamps  = true;
    protected $allowedFields  = [
        'deal_id',
        'product_id',
        'item_name',
        'quantity',
        'unit_price',
        'discount_percent',
        'gst_percent',
        'line_total',
    ];
}
