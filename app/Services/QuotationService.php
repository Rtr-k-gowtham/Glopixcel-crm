<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\QuotationItemModel;
use App\Models\QuotationModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class QuotationService
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    public function listQuotations(int $tenantId, array $filters = []): array
    {
        $b = $this->db->table('quotations q')
            ->select('q.*, u.full_name AS owner_name, cl.client_code, dl.deal_code, so.order_code, inv.invoice_number')
            ->join('users u', 'u.id = q.owner_id', 'left')
            ->join('clients cl', 'cl.id = q.client_id', 'left')
            ->join('deals dl', 'dl.id = q.deal_id', 'left')
            ->join('sales_orders so', 'so.id = q.sales_order_id', 'left')
            ->join('invoices inv', 'inv.id = q.converted_invoice_id', 'left')
            ->where('q.tenant_id', $tenantId)
            ->where('q.deleted_at', null);

        if (! empty($filters['search'])) {
            $q = trim((string) $filters['search']);
            $b->groupStart()
                ->like('q.quotation_number', $q)
                ->orLike('q.company_name', $q)
                ->orLike('q.contact_person', $q)
                ->orLike('q.phone_number', $q)
                ->groupEnd();
        }
        if (! empty($filters['status'])) {
            $b->where('q.status', (string) $filters['status']);
        }

        return $b->orderBy('q.id', 'DESC')->get()->getResultArray();
    }

    public function getQuotationDetail(int $tenantId, int $id): ?array
    {
        $q = $this->db->table('quotations q')
            ->select('q.*, u.full_name AS owner_name, cl.client_code, dl.deal_code, l.lead_code, so.order_code, inv.invoice_number')
            ->join('users u', 'u.id = q.owner_id', 'left')
            ->join('clients cl', 'cl.id = q.client_id', 'left')
            ->join('deals dl', 'dl.id = q.deal_id', 'left')
            ->join('leads l', 'l.id = q.lead_id', 'left')
            ->join('sales_orders so', 'so.id = q.sales_order_id', 'left')
            ->join('invoices inv', 'inv.id = q.converted_invoice_id', 'left')
            ->where('q.id', $id)
            ->where('q.tenant_id', $tenantId)
            ->where('q.deleted_at', null)
            ->get()
            ->getRowArray();

        if (! $q) {
            return null;
        }

        $items = model(QuotationItemModel::class)
            ->where('quotation_id', $id)
            ->orderBy('id', 'ASC')
            ->findAll();

        return ['quotation' => $q, 'items' => $items];
    }

    public function createQuotation(int $tenantId, array $input, int $actorId): array
    {
        $companyName = trim((string) ($input['company_name'] ?? ''));
        if ($companyName === '') {
            throw new RuntimeException('Company / Customer name is required.');
        }

        $rawItems = $input['items'] ?? [];
        if (! is_array($rawItems) || $rawItems === []) {
            throw new RuntimeException('Please add at least one line item to the quotation.');
        }

        $subtotal      = 0.0;
        $discountTotal = 0.0;
        $taxTotal      = 0.0;
        $cleanItems    = [];

        foreach ($rawItems as $it) {
            $name = trim((string) ($it['item_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $qty   = max(0.01, (float) ($it['quantity'] ?? 1));
            $price = max(0.0, (float) ($it['unit_price'] ?? 0));
            $discP = max(0.0, min(100.0, (float) ($it['discount_percent'] ?? 0)));
            $gstP  = max(0.0, min(100.0, (float) ($it['gst_percent'] ?? 18)));

            $base     = round($qty * $price, 2);
            $discAmt  = round($base * ($discP / 100), 2);
            $taxable  = max(0.0, $base - $discAmt);
            $gstAmt   = round($taxable * ($gstP / 100), 2);
            $lineTot  = round($taxable + $gstAmt, 2);

            $subtotal      += $base;
            $discountTotal += $discAmt;
            $taxTotal      += $gstAmt;

            $cleanItems[] = [
                'item_name'        => $name,
                'description'      => trim((string) ($it['description'] ?? '')) ?: null,
                'quantity'         => $qty,
                'unit_price'       => $price,
                'discount_percent' => $discP,
                'gst_percent'      => $gstP,
                'line_total'       => $lineTot,
            ];
        }

        if ($cleanItems === []) {
            throw new RuntimeException('Please enter at least one valid line item.');
        }

        $grandTotal = round($subtotal - $discountTotal + $taxTotal, 2);
        $now        = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $qNum   = $this->nextQuotationNumber();
            $qModel = model(QuotationModel::class);
            $qModel->insert([
                'tenant_id'       => $tenantId,
                'quotation_number'=> $qNum,
                'lead_id'         => ! empty($input['lead_id']) ? (int) $input['lead_id'] : null,
                'deal_id'         => ! empty($input['deal_id']) ? (int) $input['deal_id'] : null,
                'client_id'       => ! empty($input['client_id']) ? (int) $input['client_id'] : null,
                'sales_order_id'  => ! empty($input['sales_order_id']) ? (int) $input['sales_order_id'] : null,
                'company_name'    => $companyName,
                'contact_person'  => trim((string) ($input['contact_person'] ?? '')) ?: null,
                'phone_number'    => trim((string) ($input['phone_number'] ?? '')) ?: null,
                'email'           => trim((string) ($input['email'] ?? '')) ?: null,
                'billing_address' => trim((string) ($input['billing_address'] ?? '')) ?: null,
                'gstin'           => strtoupper(trim((string) ($input['gstin'] ?? ''))) ?: null,
                'quote_date'      => ! empty($input['quote_date']) ? (string) $input['quote_date'] : date('Y-m-d'),
                'valid_until'     => ! empty($input['valid_until']) ? (string) $input['valid_until'] : date('Y-m-d', strtotime('+15 days')),
                'subtotal'        => round($subtotal, 2),
                'discount_total'  => round($discountTotal, 2),
                'tax_total'       => round($taxTotal, 2),
                'grand_total'     => $grandTotal,
                'status'          => in_array(($input['status'] ?? 'Draft'), ['Draft', 'Sent', 'Accepted', 'Rejected'], true) ? ($input['status'] ?? 'Draft') : 'Draft',
                'terms'           => trim((string) ($input['terms'] ?? '1. Quotation valid for 15 days. 2. Taxes (GST) applicable as shown.')) ?: null,
                'scope_of_work'   => trim((string) ($input['scope_of_work'] ?? '')) ?: null,
                'features'        => trim((string) ($input['features'] ?? '')) ?: null,
                'notes'           => trim((string) ($input['notes'] ?? '')) ?: null,
                'owner_id'        => ! empty($input['owner_id']) ? (int) $input['owner_id'] : ($actorId > 0 ? $actorId : 1),
                'created_by'      => $actorId > 0 ? $actorId : 1,
            ]);
            $qId = (int) $qModel->getInsertID();

            $itemModel = model(QuotationItemModel::class);
            foreach ($cleanItems as $ci) {
                $itemModel->insert(array_merge($ci, [
                    'quotation_id' => $qId,
                    'created_at'   => $now,
                ]));
            }

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Database error saving quotation.');
            }
            $this->db->transCommit();

            return $this->getQuotationDetail($tenantId, $qId) ?? [];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function updateStatus(int $tenantId, int $id, string $status): array
    {
        $allowed = ['Draft', 'Sent', 'Accepted', 'Rejected', 'Converted'];
        if (! in_array($status, $allowed, true)) {
            throw new RuntimeException('Invalid quotation status.');
        }

        $q = model(QuotationModel::class)->where('tenant_id', $tenantId)->find($id);
        if (! $q) {
            throw new RuntimeException('Quotation not found.');
        }

        model(QuotationModel::class)->update($id, ['status' => $status]);
        return $this->getQuotationDetail($tenantId, $id) ?? [];
    }

    public function updateQuotation(int $tenantId, int $id, array $input): array
    {
        $existing = model(QuotationModel::class)->where('tenant_id', $tenantId)->find($id);
        if (! $existing) {
            throw new RuntimeException('Quotation not found.');
        }

        $companyName = trim((string) ($input['company_name'] ?? $existing['company_name']));
        if ($companyName === '') {
            throw new RuntimeException('Company / Customer name is required.');
        }

        $rawItems = $input['items'] ?? [];
        if (! is_array($rawItems) || $rawItems === []) {
            throw new RuntimeException('Please keep at least one line item.');
        }

        $subtotal      = 0.0;
        $discountTotal = 0.0;
        $taxTotal      = 0.0;
        $cleanItems    = [];

        foreach ($rawItems as $it) {
            $name = trim((string) ($it['item_name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $qty   = max(0.01, (float) ($it['quantity'] ?? 1));
            $price = max(0.0, (float) ($it['unit_price'] ?? 0));
            $discP = max(0.0, min(100.0, (float) ($it['discount_percent'] ?? 0)));
            $gstP  = max(0.0, min(100.0, (float) ($it['gst_percent'] ?? 18)));

            $base     = round($qty * $price, 2);
            $discAmt  = round($base * ($discP / 100), 2);
            $taxable  = max(0.0, $base - $discAmt);
            $gstAmt   = round($taxable * ($gstP / 100), 2);
            $lineTot  = round($taxable + $gstAmt, 2);

            $subtotal      += $base;
            $discountTotal += $discAmt;
            $taxTotal      += $gstAmt;

            $cleanItems[] = [
                'item_name'        => $name,
                'description'      => trim((string) ($it['description'] ?? '')) ?: null,
                'quantity'         => $qty,
                'unit_price'       => $price,
                'discount_percent' => $discP,
                'gst_percent'      => $gstP,
                'line_total'       => $lineTot,
            ];
        }

        if ($cleanItems === []) {
            throw new RuntimeException('Please enter at least one valid line item.');
        }

        $grandTotal = round($subtotal - $discountTotal + $taxTotal, 2);
        $now        = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            model(QuotationModel::class)->update($id, [
                'company_name'    => $companyName,
                'contact_person'  => trim((string) ($input['contact_person'] ?? '')) ?: null,
                'phone_number'    => trim((string) ($input['phone_number'] ?? '')) ?: null,
                'email'           => trim((string) ($input['email'] ?? '')) ?: null,
                'billing_address' => trim((string) ($input['billing_address'] ?? '')) ?: null,
                'gstin'           => strtoupper(trim((string) ($input['gstin'] ?? ''))) ?: null,
                'quote_date'      => ! empty($input['quote_date']) ? (string) $input['quote_date'] : $existing['quote_date'],
                'valid_until'     => ! empty($input['valid_until']) ? (string) $input['valid_until'] : $existing['valid_until'],
                'subtotal'        => round($subtotal, 2),
                'discount_total'  => round($discountTotal, 2),
                'tax_total'       => round($taxTotal, 2),
                'grand_total'     => $grandTotal,
                'status'          => in_array(($input['status'] ?? $existing['status']), ['Draft', 'Sent', 'Accepted', 'Rejected', 'Converted'], true) ? ($input['status'] ?? $existing['status']) : $existing['status'],
                'terms'           => trim((string) ($input['terms'] ?? '')) ?: null,
                'scope_of_work'   => trim((string) ($input['scope_of_work'] ?? '')) ?: null,
                'features'        => trim((string) ($input['features'] ?? '')) ?: null,
                'notes'           => trim((string) ($input['notes'] ?? '')) ?: null,
            ]);

            $itemModel = model(QuotationItemModel::class);
            $itemModel->where('quotation_id', $id)->delete();
            foreach ($cleanItems as $ci) {
                $itemModel->insert(array_merge($ci, [
                    'quotation_id' => $id,
                    'created_at'   => $now,
                ]));
            }

            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Database error updating quotation.');
            }
            $this->db->transCommit();

            return $this->getQuotationDetail($tenantId, $id) ?? [];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function convertToSalesOrder(int $tenantId, int $id, int $actorId): array
    {
        $detail = $this->getQuotationDetail($tenantId, $id);
        if ($detail === null) {
            throw new RuntimeException('Quotation not found.');
        }

        $q = $detail['quotation'];
        if (! empty($q['sales_order_id'])) {
            return ['sales_order_id' => (int) $q['sales_order_id']];
        }

        $salesSvc = new SalesInvoiceService();
        $res = $salesSvc->createSalesOrder([
            'lead_id'          => $q['lead_id'],
            'company_name'     => $q['company_name'],
            'contact_person'   => $q['contact_person'],
            'phone_number'     => $q['phone_number'],
            'email'            => $q['email'],
            'final_deal_value' => $q['grand_total'],
            'advance_amount'   => 0,
            'po_number'        => $q['quotation_number'],
            'actual_close_date'=> date('Y-m-d'),
            'owner_id'         => $q['owner_id'],
        ], $actorId);

        $orderId = (int) ($res['order']['id'] ?? 0);
        if ($orderId > 0) {
            model(QuotationModel::class)->update($id, [
                'sales_order_id' => $orderId,
                'status'         => 'Converted',
            ]);
        }

        return ['sales_order_id' => $orderId];
    }

    public function convertToInvoice(int $tenantId, int $id, int $actorId): array
    {
        $detail = $this->getQuotationDetail($tenantId, $id);
        if ($detail === null) {
            throw new RuntimeException('Quotation not found.');
        }

        $q = $detail['quotation'];
        if (! empty($q['converted_invoice_id'])) {
            return ['invoice_id' => (int) $q['converted_invoice_id']];
        }

        $salesSvc = new SalesInvoiceService();
        $inv = $salesSvc->createInvoice([
            'sales_order_id'  => $q['sales_order_id'],
            'deal_id'         => $q['deal_id'],
            'company_name'    => $q['company_name'],
            'contact_person'  => $q['contact_person'],
            'phone_number'    => $q['phone_number'],
            'email'           => $q['email'],
            'billing_address' => $q['billing_address'],
            'gstin'           => $q['gstin'],
            'po_number'       => $q['quotation_number'],
            'invoice_date'    => date('Y-m-d'),
            'due_date'        => date('Y-m-d', strtotime('+15 days')),
            'terms'           => $q['terms'],
            'notes'           => $q['notes'],
            'items'           => $detail['items'],
        ], $actorId);

        $invId = (int) ($inv['invoice']['id'] ?? 0);
        if ($invId > 0) {
            model(QuotationModel::class)->update($id, [
                'converted_invoice_id' => $invId,
                'status'               => 'Converted',
            ]);
        }

        return ['invoice_id' => $invId];
    }

    private function nextQuotationNumber(): string
    {
        $year   = date('Y');
        $seqKey = 'quote_code_' . $year;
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

        return 'QT-' . $year . '-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
