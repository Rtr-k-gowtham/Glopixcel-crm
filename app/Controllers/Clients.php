<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\ClientService;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;

class Clients extends BaseController
{
    private ClientService $svc;

    public function __construct()
    {
        $this->svc = new ClientService();
    }

    public function index(): string
    {
        $tenantId = crm_current_tenant_id();
        $filters  = [
            'search' => (string) ($this->request->getGet('search') ?? ''),
            'status' => (string) ($this->request->getGet('status') ?? ''),
        ];
        $clients = $this->svc->listClients($tenantId, $filters);

        $db     = db_connect();
        $states = $db->table('states')->orderBy('name', 'ASC')->get()->getResultArray();
        $users  = $db->table('users')->select('id, full_name, username')->where('deleted_at', null)->orderBy('full_name', 'ASC')->get()->getResultArray();

        $activeCount = count(array_filter($clients, static fn ($c) => ($c['status'] ?? 'Active') === 'Active'));
        $projCount   = array_sum(array_map(static fn ($c) => (int) ($c['project_count'] ?? 0), $clients));

        return view('clients/index', [
            'title'       => 'Client Master',
            'breadcrumbs' => [['label' => 'Client Master']],
            'clients'     => $clients,
            'filters'     => $filters,
            'states'      => $states,
            'users'       => $users,
            'kpis'        => [
                'total'    => count($clients),
                'active'   => $activeCount,
                'projects' => $projCount,
            ],
        ]);
    }

    public function view(int $id): string|RedirectResponse
    {
        $detail = $this->svc->getClientDetail(crm_current_tenant_id(), $id);
        if ($detail === null) {
            return redirect()->to('/clients')->with('error', 'Client not found.');
        }

        return view('clients/view', [
            'title'       => $detail['client']['company_name'] . ' — Client',
            'breadcrumbs' => [['label' => 'Client Master', 'url' => '/clients'], ['label' => $detail['client']['client_code']]],
            'client'      => $detail['client'],
            'projects'    => $detail['projects'],
            'deals'       => $detail['deals'],
            'leads'       => $detail['leads'],
        ]);
    }

    public function listApi(): ResponseInterface
    {
        $rows = $this->svc->listClients(crm_current_tenant_id(), [
            'search' => (string) ($this->request->getGet('search') ?? ''),
            'status' => (string) ($this->request->getGet('status') ?? ''),
        ]);
        return crm_json_success('Clients loaded.', $rows);
    }

    public function createApi(): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $client = $this->svc->createClient(crm_current_tenant_id(), $input, (int) auth('session')->id());
            return crm_json_success('Client created.', $client, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function updateApi(int $id): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $client = $this->svc->updateClient(crm_current_tenant_id(), $id, $input);
            return crm_json_success('Client updated.', $client);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function deleteApi(int $id): ResponseInterface
    {
        try {
            $this->svc->deleteClient(crm_current_tenant_id(), $id);
            return crm_json_success('Client deleted.');
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function convertLeadApi(int $leadId): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $client = $this->svc->convertLeadToClient(crm_current_tenant_id(), $leadId, $input, (int) auth('session')->id());
            return crm_json_success('Lead converted to Client.', $client, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function convertDealApi(int $dealId): ResponseInterface
    {
        $input = $this->getPayload();
        try {
            $client = $this->svc->convertDealToClient(crm_current_tenant_id(), $dealId, $input, (int) auth('session')->id());
            return crm_json_success('Deal converted to Client.', $client, 201);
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
