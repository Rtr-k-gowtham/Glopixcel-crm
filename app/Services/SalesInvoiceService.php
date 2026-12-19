<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DealItemModel;
use App\Models\InvoiceItemModel;
use App\Models\InvoiceModel;
use App\Models\SalesOrderModel;
use App\Models\SalesPaymentModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class SalesInvoiceService
{
    private BaseConnection $db;
    private DealService $dealService;

    public function __construct()
    {
        $this->db          = db_connect();
        $this->dealService = new DealService();
    }

    /**
     * @return array{orders: list<array<string, mixed>>, kpis: array<string, mixed>}
     */
    public function getSalesDashboard(array $filters = []): array
    {
        $builder = $this->db->table('sales_orders so')
            ->select('so.*, d.deal_code, u.full_name AS owner_name, (SELECT inv.id FROM invoices inv WHERE inv.sales_order_id = so.id ORDER BY inv.id DESC LIMIT 1) AS invoice_id, (SELECT inv.invoice_number FROM invoices inv WHERE inv.sales_order_id = so.id ORDER BY inv.id DESC LIMIT 1) AS invoice_number', false)
            ->join('deals d', 'd.id = so.deal_id', 'left')
            ->join('users u', 'u.id = so.owner_id', 'left');

        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $builder->groupStart()
                ->like('so.order_code', $s)
                ->orLike('so.company_name', $s)
                ->orLike('so.po_number', $s)
                ->groupEnd();
        }
        if (! empty($filters['status'])) {
            $builder->where('so.status', (string) $filters['status']);
        }

        $orders = $builder->orderBy('so.id', 'DESC')->get()->getResultArray();

        $totalValue = 0.0;
        $totalPaid  = 0.0;
        $totalDue   = 0.0;
        $completed  = 0;
        foreach ($orders as $o) {
            $totalValue += (float) $o['final_deal_value'];
            $totalPaid  += (float) $o['advance_amount'];
            $totalDue   += (float) $o['balance_due'];
            if ($o['status'] === 'completed') {
                $completed++;
            }
        }

        return [
            'orders' => $orders,
            'kpis'   => [
                'total_orders' => count($orders),
                'total_value'  => round($totalValue, 2),
                'total_paid'   => round($totalPaid, 2),
                'total_due'    => round($totalDue, 2),
                'completed'    => $completed,
            ],
        ];
    }

    public function getSalesOrderDetail(int $orderId): ?array
    {
        $order = $this->db->table('sales_orders so')
            ->select('so.*, d.deal_code, d.title AS deal_title, u.full_name AS owner_name')
            ->join('deals d', 'd.id = so.deal_id', 'left')
            ->join('users u', 'u.id = so.owner_id', 'left')
            ->where('so.id', $orderId)
            ->get()
            ->getRowArray();

        if (! $order) {
            return null;
        }

        $payments = $this->db->table('sales_payments sp')
            ->select('sp.*, u.full_name AS recorded_by_name')
            ->join('users u', 'u.id = sp.recorded_by', 'left')
            ->where('sp.sales_order_id', $orderId)
            ->orderBy('sp.id', 'DESC')
            ->get()
            ->getResultArray();

        $invoices = model(InvoiceModel::class)->where('sales_order_id', $orderId)->orderBy('id', 'DESC')->findAll();

        return [
            'order'    => $order,
            'payments' => $payments,
            'invoices' => $invoices,
        ];
    }

    public function recordPayment(int $orderId, array $input, int $actorId): array
    {
        $orderModel = model(SalesOrderModel::class);
        $order      = $orderModel->find($orderId);
        if ($order === null) {
            throw new RuntimeException('Sales Order not found.');
        }

        $amount = round(max(0.01, (float) ($input['amount'] ?? 0)), 2);
        $date   = ! empty($input['payment_date']) ? (string) $input['payment_date'] : date('Y-m-d');
        $mode   = trim((string) ($input['payment_mode'] ?? 'Bank Transfer')) ?: 'Bank Transfer';

        $this->db->transBegin();
        try {
            model(SalesPaymentModel::class)->insert([
                'sales_order_id' => $orderId,
                'amount'         => $amount,
                'payment_date'   => $date,
                'payment_mode'   => $mode,
                'reference_no'   => trim((string) ($input['reference_no'] ?? '')) ?: null,
                'notes'          => trim((string) ($input['notes'] ?? '')) ?: null,
                'recorded_by'    => $actorId,
                'created_at'     => date('Y-m-d H:i:s'),
            ]);

            $newPaid   = round(((float) $order['advance_amount']) + $amount, 2);
            $finalVal  = (float) $order['final_deal_value'];
            $newDue    = max(0.0, round($finalVal - $newPaid, 2));
            $newStatus = $newDue <= 0.0 ? 'completed' : 'partially_paid';

            $orderModel->update($orderId, [
                'advance_amount' => $newPaid,
                'balance_due'    => $newDue,
                'status'         => $newStatus,
            ]);

            // Sync any linked invoices
            $invModel = model(InvoiceModel::class);
            $invoices = $invModel->where('sales_order_id', $orderId)->findAll();
            foreach ($invoices as $inv) {
                $invPaid = min((float) $inv['grand_total'], $newPaid);
                $invDue  = max(0.0, round(((float) $inv['grand_total']) - $invPaid, 2));
                $invSt   = $invDue <= 0.0 ? 'Paid' : ($invPaid > 0 ? 'Partially Paid' : $inv['status']);
                $invModel->update((int) $inv['id'], [
                    'amount_paid' => $invPaid,
                    'balance_due' => $invDue,
                    'status'      => $invSt,
                ]);
            }

            $this->db->transCommit();

            return $this->getSalesOrderDetail($orderId) ?? [];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function updateOrderStatus(int $orderId, string $status): void
    {
        if (! in_array($status, ['pending_billing', 'in_progress', 'partially_paid', 'completed', 'cancelled'], true)) {
            throw new RuntimeException('Invalid sales order status.');
        }
        model(SalesOrderModel::class)->update($orderId, ['status' => $status]);
    }

    /**
     * Generate an Invoice from an existing Sales Order (copies deal_items if available).
     */
    public function createInvoiceFromOrder(int $orderId, array $input, int $actorId): array
    {
        $order = model(SalesOrderModel::class)->find($orderId);
        if ($order === null) {
            throw new RuntimeException('Sales Order not found.');
        }

        $dealItems = ! empty($order['deal_id'])
            ? model(DealItemModel::class)->where('deal_id', (int) $order['deal_id'])->findAll()
            : [];

        $itemsPayload = [];
        if ($dealItems !== []) {
            foreach ($dealItems as $di) {
                $itemsPayload[] = [
                    'item_name'        => $di['item_name'],
                    'quantity'         => (float) $di['quantity'],
                    'unit_price'       => (float) $di['unit_price'],
                    'discount_percent' => (float) $di['discount_percent'],
                    'gst_percent'      => (float) $di['gst_percent'],
                ];
            }
        } else {
            $itemsPayload[] = [
                'item_name'        => $order['product_name'] ?: ('Order ' . $order['order_code']),
                'quantity'         => 1,
                'unit_price'       => (float) $order['final_deal_value'],
                'discount_percent' => 0,
                'gst_percent'      => 0,
            ];
        }

        return $this->createInvoice([
            'sales_order_id'  => $orderId,
            'deal_id'         => $order['deal_id'],
            'company_name'    => $order['company_name'],
            'contact_person'  => $order['contact_person'],
            'phone_number'    => $order['phone_number'],
            'email'           => $order['email'],
            'po_number'       => $order['po_number'],
            'billing_address' => $input['billing_address'] ?? null,
            'gstin'           => $input['gstin'] ?? null,
            'invoice_date'    => $input['invoice_date'] ?? date('Y-m-d'),
            'due_date'        => $input['due_date'] ?? date('Y-m-d', strtotime('+15 days')),
            'amount_paid'     => (float) $order['advance_amount'],
            'terms'           => $input['terms'] ?? 'Payment due within 15 days from invoice date.',
            'notes'           => $input['notes'] ?? null,
            'items'           => $itemsPayload,
        ], $actorId);
    }

    /**
     * Create standalone or order-linked Invoice with automatic tax & totals calculation.
     */
    public function createInvoice(array $input, int $actorId): array
    {
        $items = is_array($input['items'] ?? null) ? $input['items'] : [];
        if ($items === []) {
            throw new RuntimeException('At least one invoice line item is required.');
        }

        $this->db->transBegin();
        try {
            $year      = date('Y');
            $invNumber = $this->dealService->generateNextCode("inv_code_{$year}", "INV-{$year}-", 'invoices', 'invoice_number');

            $subtotal      = 0.0;
            $discountTotal = 0.0;
            $taxTotal      = 0.0;
            $computedItems = [];

            foreach ($items as $it) {
                $name  = trim((string) ($it['item_name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $qty   = max(0.01, (float) ($it['quantity'] ?? 1));
                $price = max(0.0, (float) ($it['unit_price'] ?? 0));
                $discP = min(100.0, max(0.0, (float) ($it['discount_percent'] ?? 0)));
                $gstP  = min(100.0, max(0.0, (float) ($it['gst_percent'] ?? 18)));

                $gross   = $qty * $price;
                $discAmt = $gross * ($discP / 100);
                $taxable = $gross - $discAmt;
                $taxAmt  = $taxable * ($gstP / 100);
                $total   = round($taxable + $taxAmt, 2);

                $subtotal      += $gross;
                $discountTotal += $discAmt;
                $taxTotal      += $taxAmt;

                $computedItems[] = [
                    'item_name'        => $name,
                    'description'      => trim((string) ($it['description'] ?? '')) ?: null,
                    'quantity'         => $qty,
                    'unit_price'       => $price,
                    'discount_percent' => $discP,
                    'gst_percent'      => $gstP,
                    'line_total'       => $total,
                    'created_at'       => date('Y-m-d H:i:s'),
                ];
            }

            if ($computedItems === []) {
                throw new RuntimeException('No valid line items provided.');
            }

            $grandTotal = round(($subtotal - $discountTotal) + $taxTotal, 2);
            $paid       = min($grandTotal, max(0.0, (float) ($input['amount_paid'] ?? 0)));
            $balance    = max(0.0, round($grandTotal - $paid, 2));
            $status     = $balance <= 0.0 ? 'Paid' : ($paid > 0 ? 'Partially Paid' : 'Sent');

            $invId = (int) model(InvoiceModel::class)->insert([
                'invoice_number'  => $invNumber,
                'sales_order_id'  => ! empty($input['sales_order_id']) ? (int) $input['sales_order_id'] : null,
                'deal_id'         => ! empty($input['deal_id']) ? (int) $input['deal_id'] : null,
                'company_name'    => trim((string) $input['company_name']),
                'contact_person'  => trim((string) ($input['contact_person'] ?? '')) ?: null,
                'phone_number'    => trim((string) ($input['phone_number'] ?? '')),
                'email'           => trim((string) ($input['email'] ?? '')) ?: null,
                'billing_address' => trim((string) ($input['billing_address'] ?? '')) ?: null,
                'gstin'           => trim((string) ($input['gstin'] ?? '')) ?: null,
                'po_number'       => trim((string) ($input['po_number'] ?? '')) ?: null,
                'invoice_date'    => ! empty($input['invoice_date']) ? (string) $input['invoice_date'] : date('Y-m-d'),
                'due_date'        => ! empty($input['due_date']) ? (string) $input['due_date'] : null,
                'subtotal'        => round($subtotal, 2),
                'discount_total'  => round($discountTotal, 2),
                'tax_total'       => round($taxTotal, 2),
                'grand_total'     => $grandTotal,
                'amount_paid'     => round($paid, 2),
                'balance_due'     => $balance,
                'status'          => $status,
                'terms'           => trim((string) ($input['terms'] ?? '')) ?: null,
                'notes'           => trim((string) ($input['notes'] ?? '')) ?: null,
                'created_by'      => $actorId,
            ], true);

            $itemMdl = model(InvoiceItemModel::class);
            foreach ($computedItems as $ci) {
                $ci['invoice_id'] = $invId;
                $itemMdl->insert($ci);
            }

            $this->db->transCommit();

            return $this->getInvoiceDetail($invId) ?? [];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function getInvoiceDetail(int $invoiceId): ?array
    {
        $inv = $this->db->table('invoices inv')
            ->select('inv.*, so.order_code, d.deal_code')
            ->join('sales_orders so', 'so.id = inv.sales_order_id', 'left')
            ->join('deals d', 'd.id = inv.deal_id', 'left')
            ->where('inv.id', $invoiceId)
            ->get()
            ->getRowArray();

        if (! $inv) {
            return null;
        }

        $items = model(InvoiceItemModel::class)->where('invoice_id', $invoiceId)->orderBy('id', 'ASC')->findAll();

        return ['invoice' => $inv, 'items' => $items];
    }

    public function listInvoices(array $filters = []): array
    {
        $builder = $this->db->table('invoices inv')
            ->select('inv.*, so.order_code')
            ->join('sales_orders so', 'so.id = inv.sales_order_id', 'left');

        if (! empty($filters['search'])) {
            $s = trim((string) $filters['search']);
            $builder->groupStart()
                ->like('inv.invoice_number', $s)
                ->orLike('inv.company_name', $s)
                ->orLike('inv.po_number', $s)
                ->groupEnd();
        }
        if (! empty($filters['status'])) {
            $builder->where('inv.status', (string) $filters['status']);
        }

        return $builder->orderBy('inv.id', 'DESC')->get()->getResultArray();
    }

    /**
     * Create a standalone Sales Order directly (without requiring a Deal).
     */
    public function createSalesOrder(array $input, int $actorId): array
    {
        $leadId = ! empty($input['lead_id']) ? (int) $input['lead_id'] : null;
        $lead   = null;
        if ($leadId !== null) {
            $lead = $this->db->table('leads')->where('id', $leadId)->where('deleted_at', null)->get()->getRowArray();
            if (! $lead) {
                $leadId = null;
            }
        }

        $companyName = trim((string) ($input['company_name'] ?? ($lead['company_name'] ?? '')));
        if ($companyName === '') {
            throw new RuntimeException('Company name is required.');
        }

        $finalValue = round((float) ($input['final_deal_value'] ?? 0), 2);
        if ($finalValue <= 0) {
            throw new RuntimeException('Order value must be greater than zero.');
        }

        $advance = max(0.0, round((float) ($input['advance_amount'] ?? 0), 2));
        if ($advance > $finalValue) {
            $advance = $finalValue;
        }
        $balanceDue = max(0.0, round($finalValue - $advance, 2));

        $status = 'pending_billing';
        if ($balanceDue <= 0.009) {
            $status = 'completed';
            $balanceDue = 0.0;
        } elseif ($advance > 0) {
            $status = 'partially_paid';
        }

        $productId   = ! empty($input['product_id']) ? (int) $input['product_id'] : ($lead['product_id'] ?? null);
        $productName = trim((string) ($input['product_name'] ?? ''));
        if ($productId !== null && $productName === '') {
            $pRow = $this->db->table('products')->select('name')->where('id', (int) $productId)->get()->getRowArray();
            $productName = (string) ($pRow['name'] ?? '');
        }

        $ownerId   = ! empty($input['owner_id']) ? (int) $input['owner_id'] : ($actorId > 0 ? $actorId : 1);
        $closeDate = ! empty($input['actual_close_date']) ? (string) $input['actual_close_date'] : date('Y-m-d');
        $poNumber  = trim((string) ($input['po_number'] ?? ''));

        $this->db->transBegin();
        try {
            $orderCode = $this->nextOrderCode();
            $soModel   = model(SalesOrderModel::class);
            $soModel->insert([
                'order_code'        => $orderCode,
                'deal_id'           => null,
                'lead_id'           => $leadId,
                'company_name'      => $companyName,
                'contact_person'    => trim((string) ($input['contact_person'] ?? ($lead['contact_person'] ?? ''))) ?: null,
                'phone_number'      => trim((string) ($input['phone_number'] ?? ($lead['phone_number'] ?? ''))) ?: null,
                'email'             => trim((string) ($input['email'] ?? ($lead['email'] ?? ''))) ?: null,
                'product_id'        => $productId ? (int) $productId : null,
                'product_name'      => $productName !== '' ? $productName : null,
                'final_deal_value'  => $finalValue,
                'advance_amount'    => $advance,
                'balance_due'       => $balanceDue,
                'po_number'         => $poNumber !== '' ? $poNumber : null,
                'actual_close_date' => $closeDate,
                'status'            => $status,
                'owner_id'          => $ownerId,
                'created_by'        => $actorId > 0 ? $actorId : $ownerId,
            ]);
            $orderId = (int) $soModel->getInsertID();

            if ($advance > 0) {
                model(SalesPaymentModel::class)->insert([
                    'sales_order_id' => $orderId,
                    'amount'         => $advance,
                    'payment_date'   => $closeDate,
                    'payment_mode'   => trim((string) ($input['payment_mode'] ?? 'Bank Transfer')) ?: 'Bank Transfer',
                    'reference_no'   => $poNumber !== '' ? $poNumber : null,
                    'notes'          => 'Initial advance on order creation',
                    'recorded_by'    => $actorId > 0 ? $actorId : $ownerId,
                ]);
            }

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Failed to create Sales Order.');
            }
            $this->db->transCommit();

            return $this->getSalesOrderDetail($orderId) ?? [];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function nextOrderCode(): string
    {
        $year   = date('Y');
        $seqKey = 'order_code_' . $year;
        $now    = date('Y-m-d H:i:s');
        $row    = $this->db->table('lead_sequences')->where('seq_key', $seqKey)->get()->getRowArray();
        if (! $row) {
            $this->db->table('lead_sequences')->insert([
                'seq_key'     => $seqKey,
                'last_number' => 1,
                'updated_at'  => $now,
            ]);
            $next = 1;
        } else {
            $next = (int) $row['last_number'] + 1;
            $this->db->table('lead_sequences')->where('seq_key', $seqKey)->update([
                'last_number' => $next,
                'updated_at'  => $now,
            ]);
        }

        return 'SO-' . $year . '-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function deleteSalesOrder(int $orderId): void
    {
        $so = model(SalesOrderModel::class)->find($orderId);
        if (! $so) {
            throw new RuntimeException('Sales Order not found.');
        }

        $this->db->transBegin();
        try {
            $this->db->table('sales_payments')->where('sales_order_id', $orderId)->delete();
            $this->db->table('invoices')->where('sales_order_id', $orderId)->update(['sales_order_id' => null]);
            if ($this->db->tableExists('quotations')) {
                $this->db->table('quotations')->where('sales_order_id', $orderId)->update(['sales_order_id' => null]);
            }
            model(SalesOrderModel::class)->delete($orderId);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Failed to delete Sales Order.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function deleteInvoice(int $invoiceId): void
    {
        $inv = model(InvoiceModel::class)->find($invoiceId);
        if (! $inv) {
            throw new RuntimeException('Invoice not found.');
        }

        $this->db->transBegin();
        try {
            model(InvoiceItemModel::class)->where('invoice_id', $invoiceId)->delete();
            if ($this->db->tableExists('quotations')) {
                $this->db->table('quotations')->where('converted_invoice_id', $invoiceId)->update(['converted_invoice_id' => null]);
            }
            model(InvoiceModel::class)->delete($invoiceId);

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Failed to delete Invoice.');
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}
