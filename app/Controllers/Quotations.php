<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\QuotationService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Dompdf\Dompdf;
use Dompdf\Options;

class Quotations extends BaseController
{
    private QuotationService $svc;

    public function __construct()
    {
        $this->svc = new QuotationService();
    }

    public function index(): string
    {
        $tenantId = crm_current_tenant_id();
        $filters  = [
            'search' => (string) ($this->request->getGet('search') ?? ''),
            'status' => (string) ($this->request->getGet('status') ?? ''),
        ];
        $quotations = $this->svc->listQuotations($tenantId, $filters);

        $db       = db_connect();
        $clients  = $db->table('clients')->select('id, client_code, company_name, contact_person, phone_number, email, billing_address, gstin')->where('tenant_id', $tenantId)->where('deleted_at', null)->orderBy('company_name', 'ASC')->get()->getResultArray();
        $leads    = $db->table('leads')->select('id, lead_code, company_name, contact_person, phone_number, email')->where('deleted_at', null)->orderBy('id', 'DESC')->limit(300)->get()->getResultArray();
        $deals    = $db->table('deals')->select('id, deal_code, title, company_name, contact_person, phone_number, email, deal_value')->where('deleted_at', null)->orderBy('id', 'DESC')->limit(100)->get()->getResultArray();
        $products = $db->table('products')->where('is_active', 1)->orderBy('name', 'ASC')->get()->getResultArray();
        $users    = $db->table('users')->select('id, full_name, username')->where('deleted_at', null)->orderBy('full_name', 'ASC')->get()->getResultArray();

        $totalVal = array_sum(array_map(static fn ($q) => (float) $q['grand_total'], $quotations));
        $accepted = count(array_filter($quotations, static fn ($q) => in_array($q['status'], ['Accepted', 'Converted'], true)));

        return view('quotations/index', [
            'title'      => 'Quotations',
            'breadcrumbs'=> [['label' => 'Quotations']],
            'quotations' => $quotations,
            'filters'    => $filters,
            'clients'    => $clients,
            'leads'      => $leads,
            'deals'      => $deals,
            'products'   => $products,
            'users'      => $users,
            'kpis'       => [
                'total'       => count($quotations),
                'total_value' => round($totalVal, 2),
                'accepted'    => $accepted,
            ],
        ]);
    }

    public function view(int $id): string|RedirectResponse
    {
        $detail = $this->svc->getQuotationDetail(crm_current_tenant_id(), $id);
        if ($detail === null) {
            return redirect()->to('/quotations')->with('error', 'Quotation not found.');
        }

        $products = db_connect()->table('products')->where('is_active', 1)->orderBy('name', 'ASC')->get()->getResultArray();

        return view('quotations/view', [
            'title'       => $detail['quotation']['quotation_number'] . ' — Quotation',
            'breadcrumbs' => [['label' => 'Quotations', 'url' => '/quotations'], ['label' => $detail['quotation']['quotation_number']]],
            'quotation'   => $detail['quotation'],
            'items'       => $detail['items'],
            'products'    => $products,
            'companyName' => (string) (setting('Crm.companyName') ?: 'Glopixcel Technologies Pvt Ltd'),
        ]);
    }

    public function downloadPdf(int $id): ResponseInterface|RedirectResponse
    {
        $detail = $this->svc->getQuotationDetail(crm_current_tenant_id(), $id);
        if ($detail === null) {
            return redirect()->to('/quotations')->with('error', 'Quotation not found.');
        }

        $html = view('quotations/template_pdf', [
            'quotation'   => $detail['quotation'],
            'items'       => $detail['items'],
            'companyName' => (string) (setting('Crm.companyName') ?: 'Glopixcel Technologies Pvt Ltd'),
        ]);

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $detail['quotation']['quotation_number'] . '.pdf"')
            ->setBody($dompdf->output());
    }

    public function createApi(): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $detail = $this->svc->createQuotation(crm_current_tenant_id(), $input, (int) auth('session')->id());
            return crm_json_success('Quotation created.', $detail, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function updateStatusApi(int $id): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $detail = $this->svc->updateStatus(crm_current_tenant_id(), $id, (string) ($input['status'] ?? ''));
            return crm_json_success('Quotation status updated.', $detail);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function updateApi(int $id): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $detail = $this->svc->updateQuotation(crm_current_tenant_id(), $id, $input);
            return crm_json_success('Quotation updated.', $detail);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function convertToOrderApi(int $id): ResponseInterface
    {
        try {
            $res = $this->svc->convertToSalesOrder(crm_current_tenant_id(), $id, (int) auth('session')->id());
            return crm_json_success('Quotation converted to Sales Order.', $res, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function convertToInvoiceApi(int $id): ResponseInterface
    {
        try {
            $res = $this->svc->convertToInvoice(crm_current_tenant_id(), $id, (int) auth('session')->id());
            return crm_json_success('Quotation converted to Invoice.', $res, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    private function getPayload(): array
    {
        $contentType = strtolower($this->request->getHeaderLine('Content-Type'));
        if (str_contains($contentType, 'application/json')) {
            try {
                $json = $this->request->getJSON(true);
                if (is_array($json)) {
                    return $json;
                }
            } catch (\Throwable) {
            }
        }
        $post = $this->request->getPost();
        if (is_array($post) && $post !== []) {
            return $post;
        }
        $raw = $this->request->getRawInput();
        return is_array($raw) ? $raw : [];
    }
}
