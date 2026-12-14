<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class InvoiceModel extends Model
{
    protected $table         = 'invoices';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'invoice_number', 'sales_order_id', 'deal_id', 'company_name',
        'contact_person', 'phone_number', 'email', 'billing_address', 'gstin',
        'po_number', 'invoice_date', 'due_date', 'subtotal', 'discount_total',
        'tax_total', 'grand_total', 'amount_paid', 'balance_due', 'status',
        'terms', 'notes', 'created_by',
    ];
}
