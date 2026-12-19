<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class QuotationItemModel extends Model
{
    protected $table         = 'quotation_items';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'quotation_id',
        'item_name',
        'description',
        'quantity',
        'unit_price',
        'discount_percent',
        'gst_percent',
        'line_total',
        'created_at',
    ];
}
