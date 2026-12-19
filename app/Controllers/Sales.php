<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\SalesInvoiceService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Dompdf\Dompdf;
use Dompdf\Options;

class Sales extends BaseController
{
    private SalesInvoiceService $svc;

    public function __construct()
    {
        $this->svc = new SalesInvoiceService();
    }

    public function index(): string
    {
        $data     = $this->svc->getSalesDashboard();
        $db       = db_connect();
        $products = $db->table('products')->where('is_active', 1)->orderBy('name', 'ASC')->get()->getResultArray();
        $users    = $db->table('users')->select('id, full_name, username')->where('deleted_at', null)->orderBy('full_name', 'ASC')->get()->getResultArray();
        $leads    = $db->table('leads')->select('id, lead_code, company_name, contact_person, phone_number, email, product_id')->where('deleted_at', null)->orderBy('id', 'DESC')->limit(200)->get()->getResultArray();
        $clients  = $db->table('clients')->select('id, client_code, company_name, contact_person, phone_number, email, source_lead_id')->where('tenant_id', crm_current_tenant_id())->where('deleted_at', null)->where('status', 'Active')->orderBy('company_name', 'ASC')->get()->getResultArray();

        return view('sales/index', [
            'title'       => 'Sales Orders & Billing',
            'breadcrumbs' => [['label' => 'Sales Orders']],
            'orders'      => $data['orders'],
            'kpis'        => $data['kpis'],
            'products'    => $products,
            'users'       => $users,
            'leads'       => $leads,
            'clients'     => $clients,
        ]);
    }

    public function createOrderApi(): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $detail = $this->svc->createSalesOrder($input, (int) auth('session')->id());
            return crm_json_success('Sales Order created.', $detail, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function viewOrder(int $id): string|RedirectResponse
    {
        $detail = $this->svc->getSalesOrderDetail($id);
        if ($detail === null) {
            return redirect()->to('/sales')->with('error', 'Sales Order not found.');
        }

        return view('sales/view', [
            'title'       => $detail['order']['order_code'] . ' — Sales Order',
            'breadcrumbs' => [['label' => 'Sales Orders', 'url' => '/sales'], ['label' => $detail['order']['order_code']]],
            'order'       => $detail['order'],
            'payments'    => $detail['payments'],
            'invoices'    => $detail['invoices'],
        ]);
    }

    public function recordPaymentApi(int $orderId): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $detail = $this->svc->recordPayment($orderId, $input, (int) auth('session')->id());
            return crm_json_success('Payment recorded.', $detail, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function updateOrderStatusApi(int $orderId): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $this->svc->updateOrderStatus($orderId, (string) ($input['status'] ?? ''));
            return crm_json_success('Sales order status updated.');
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function createInvoiceFromOrderApi(int $orderId): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $detail = $this->svc->createInvoiceFromOrder($orderId, $input, (int) auth('session')->id());
            return crm_json_success('Invoice ' . $detail['invoice']['invoice_number'] . ' created.', $detail, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function invoicesIndex(): string
    {
        $invoices = $this->svc->listInvoices([
            'search' => $this->request->getGet('search'),
            'status' => $this->request->getGet('status'),
        ]);

        return view('sales/invoices_index', [
            'title'       => 'Invoices',
            'breadcrumbs' => [['label' => 'Sales Orders', 'url' => '/sales'], ['label' => 'Invoices']],
            'invoices'    => $invoices,
        ]);
    }

    public function createInvoiceApi(): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $detail = $this->svc->createInvoice($input, (int) auth('session')->id());
            return crm_json_success('Invoice ' . $detail['invoice']['invoice_number'] . ' created.', $detail, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function viewInvoice(int $id): string|RedirectResponse
    {
        $detail = $this->svc->getInvoiceDetail($id);
        if ($detail === null) {
            return redirect()->to('/invoices')->with('error', 'Invoice not found.');
        }

        return view('sales/invoice_view', [
            'title'       => $detail['invoice']['invoice_number'],
            'breadcrumbs' => [['label' => 'Invoices', 'url' => '/invoices'], ['label' => $detail['invoice']['invoice_number']]],
            'invoice'     => $detail['invoice'],
            'items'       => $detail['items'],
            'companyName' => (string) (setting('Crm.companyName') ?: 'Glopixcel Infotech'),
        ]);
    }

    public function downloadInvoicePdf(int $id): ResponseInterface|RedirectResponse
    {
        $detail = $this->svc->getInvoiceDetail($id);
        if ($detail === null) {
            return redirect()->to('/invoices')->with('error', 'Invoice not found.');
        }

        $html = view('sales/invoice_template_pdf', [
            'invoice'     => $detail['invoice'],
            'items'       => $detail['items'],
            'companyName' => (string) (setting('Crm.companyName') ?: 'Glopixcel Infotech'),
        ]);

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $detail['invoice']['invoice_number'] . '.pdf"')
            ->setBody($dompdf->output());
    }

    public function deleteOrderApi(int $id): ResponseInterface
    {
        try {
            $this->svc->deleteSalesOrder($id);
            return crm_json_success('Sales Order deleted.');
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function deleteInvoiceApi(int $id): ResponseInterface
    {
        try {
            $this->svc->deleteInvoice($id);
            return crm_json_success('Invoice deleted.');
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }

        return $this->request->getPost();
    }
}
