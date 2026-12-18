<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ClientModel;
use CodeIgniter\Database\BaseConnection;
use RuntimeException;

class ClientService
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    public function listClients(int $tenantId, array $filters = []): array
    {
        $b = $this->db->table('clients c')
            ->select('c.*, s.name AS state_name, d.name AS district_name, u.full_name AS owner_name, (SELECT COUNT(*) FROM tm_projects p WHERE p.client_id = c.id AND p.deleted_at IS NULL) AS project_count, (SELECT COUNT(*) FROM sales_orders so WHERE so.lead_id = c.source_lead_id AND c.source_lead_id IS NOT NULL) AS order_count', false)
            ->join('states s', 's.id = c.state_id', 'left')
            ->join('districts d', 'd.id = c.district_id', 'left')
            ->join('users u', 'u.id = c.owner_id', 'left')
            ->where('c.tenant_id', $tenantId)
            ->where('c.deleted_at', null);

        if (! empty($filters['search'])) {
            $q = trim((string) $filters['search']);
            $b->groupStart()
                ->like('c.client_code', $q)
                ->orLike('c.company_name', $q)
                ->orLike('c.contact_person', $q)
                ->orLike('c.phone_number', $q)
                ->orLike('c.email', $q)
                ->orLike('c.gstin', $q)
                ->groupEnd();
        }

        if (! empty($filters['status'])) {
            $b->where('c.status', (string) $filters['status']);
        }

        return $b->orderBy('c.id', 'DESC')->get()->getResultArray();
    }

    public function getClientDetail(int $tenantId, int $clientId): ?array
    {
        $client = $this->db->table('clients c')
            ->select('c.*, s.name AS state_name, d.name AS district_name, u.full_name AS owner_name, l.lead_code AS source_lead_code, dl.deal_code AS source_deal_code')
            ->join('states s', 's.id = c.state_id', 'left')
            ->join('districts d', 'd.id = c.district_id', 'left')
            ->join('users u', 'u.id = c.owner_id', 'left')
            ->join('leads l', 'l.id = c.source_lead_id', 'left')
            ->join('deals dl', 'dl.id = c.source_deal_id', 'left')
            ->where('c.id', $clientId)
            ->where('c.tenant_id', $tenantId)
            ->where('c.deleted_at', null)
            ->get()
            ->getRowArray();

        if (! $client) {
            return null;
        }

        $projects = $this->db->table('tm_projects p')
            ->select('p.*, u.full_name AS manager_name')
            ->join('users u', 'u.id = p.manager_id', 'left')
            ->where('p.client_id', $clientId)
            ->where('p.deleted_at', null)
            ->orderBy('p.id', 'DESC')
            ->get()
            ->getResultArray();

        $deals = $this->db->table('deals dl')
            ->select('dl.*, ds.name AS stage_name')
            ->join('deal_stages ds', 'ds.id = dl.stage_id', 'left')
            ->groupStart()
                ->where('dl.converted_client_id', $clientId)
                ->orWhere('dl.id', (int) ($client['source_deal_id'] ?? 0))
            ->groupEnd()
            ->where('dl.deleted_at', null)
            ->orderBy('dl.id', 'DESC')
            ->get()
            ->getResultArray();

        $leads = $this->db->table('leads l')
            ->select('l.id, l.lead_code, l.company_name, l.phone_number, l.lead_status')
            ->groupStart()
                ->where('l.converted_client_id', $clientId)
                ->orWhere('l.id', (int) ($client['source_lead_id'] ?? 0))
            ->groupEnd()
            ->where('l.deleted_at', null)
            ->orderBy('l.id', 'DESC')
            ->get()
            ->getResultArray();

        return [
            'client'   => $client,
            'projects' => $projects,
            'deals'    => $deals,
            'leads'    => $leads,
        ];
    }

    public function createClient(int $tenantId, array $input, int $actorId): array
    {
        $companyName = trim((string) ($input['company_name'] ?? ''));
        if ($companyName === '') {
            throw new RuntimeException('Company name is required.');
        }

        $clientModel = model(ClientModel::class);
        $code        = $this->nextClientCode();

        $clientModel->insert([
            'tenant_id'       => $tenantId,
            'client_code'     => $code,
            'company_name'    => $companyName,
            'contact_person'  => trim((string) ($input['contact_person'] ?? '')) ?: null,
            'phone_number'    => trim((string) ($input['phone_number'] ?? '')) ?: null,
            'email'           => trim((string) ($input['email'] ?? '')) ?: null,
            'gstin'           => strtoupper(trim((string) ($input['gstin'] ?? ''))) ?: null,
            'billing_address' => trim((string) ($input['billing_address'] ?? '')) ?: null,
            'state_id'        => ! empty($input['state_id']) ? (int) $input['state_id'] : null,
            'district_id'     => ! empty($input['district_id']) ? (int) $input['district_id'] : null,
            'industry'        => trim((string) ($input['industry'] ?? '')) ?: null,
            'source_lead_id'  => ! empty($input['source_lead_id']) ? (int) $input['source_lead_id'] : null,
            'source_deal_id'  => ! empty($input['source_deal_id']) ? (int) $input['source_deal_id'] : null,
            'owner_id'        => ! empty($input['owner_id']) ? (int) $input['owner_id'] : ($actorId > 0 ? $actorId : 1),
            'status'          => in_array(($input['status'] ?? 'Active'), ['Active', 'Inactive'], true) ? $input['status'] : 'Active',
            'notes'           => trim((string) ($input['notes'] ?? '')) ?: null,
            'created_by'      => $actorId > 0 ? $actorId : 1,
        ]);

        $id = (int) $clientModel->getInsertID();
        return $this->getClientDetail($tenantId, $id)['client'] ?? [];
    }

    public function updateClient(int $tenantId, int $clientId, array $input): array
    {
        $existing = model(ClientModel::class)->where('tenant_id', $tenantId)->find($clientId);
        if (! $existing) {
            throw new RuntimeException('Client not found.');
        }

        $companyName = trim((string) ($input['company_name'] ?? $existing['company_name']));
        if ($companyName === '') {
            throw new RuntimeException('Company name is required.');
        }

        model(ClientModel::class)->update($clientId, [
            'company_name'    => $companyName,
            'contact_person'  => trim((string) ($input['contact_person'] ?? '')) ?: null,
            'phone_number'    => trim((string) ($input['phone_number'] ?? '')) ?: null,
            'email'           => trim((string) ($input['email'] ?? '')) ?: null,
            'gstin'           => strtoupper(trim((string) ($input['gstin'] ?? ''))) ?: null,
            'billing_address' => trim((string) ($input['billing_address'] ?? '')) ?: null,
            'state_id'        => ! empty($input['state_id']) ? (int) $input['state_id'] : null,
            'district_id'     => ! empty($input['district_id']) ? (int) $input['district_id'] : null,
            'industry'        => trim((string) ($input['industry'] ?? '')) ?: null,
            'owner_id'        => ! empty($input['owner_id']) ? (int) $input['owner_id'] : $existing['owner_id'],
            'status'          => in_array(($input['status'] ?? $existing['status']), ['Active', 'Inactive'], true) ? ($input['status'] ?? $existing['status']) : $existing['status'],
            'notes'           => trim((string) ($input['notes'] ?? '')) ?: null,
        ]);

        return $this->getClientDetail($tenantId, $clientId)['client'] ?? [];
    }

    public function deleteClient(int $tenantId, int $clientId): void
    {
        $existing = model(ClientModel::class)->where('tenant_id', $tenantId)->find($clientId);
        if (! $existing) {
            throw new RuntimeException('Client not found.');
        }
        model(ClientModel::class)->delete($clientId);
    }

    public function convertLeadToClient(int $tenantId, int $leadId, array $input, int $actorId): array
    {
        $lead = $this->db->table('leads')->where('id', $leadId)->where('deleted_at', null)->get()->getRowArray();
        if (! $lead) {
            throw new RuntimeException('Lead not found.');
        }

        if (! empty($lead['converted_client_id'])) {
            $existing = $this->getClientDetail($tenantId, (int) $lead['converted_client_id']);
            if ($existing) {
                return $existing['client'];
            }
        }

        $client = $this->createClient($tenantId, [
            'company_name'    => $input['company_name'] ?? $lead['company_name'],
            'contact_person'  => $input['contact_person'] ?? ($lead['contact_person'] ?? ''),
            'phone_number'    => $input['phone_number'] ?? ($lead['phone_number'] ?? ''),
            'email'           => $input['email'] ?? ($lead['email'] ?? ''),
            'gstin'           => $input['gstin'] ?? '',
            'billing_address' => $input['billing_address'] ?? '',
            'state_id'        => $input['state_id'] ?? $lead['state_id'],
            'district_id'     => $input['district_id'] ?? $lead['district_id'],
            'industry'        => $input['industry'] ?? '',
            'source_lead_id'  => $leadId,
            'owner_id'        => $input['owner_id'] ?? $lead['assigned_user_id'],
            'notes'           => $input['notes'] ?? ('Converted from Lead ' . $lead['lead_code']),
        ], $actorId);

        $this->db->table('leads')->where('id', $leadId)->update([
            'converted_client_id' => (int) $client['id'],
            'updated_at'          => date('Y-m-d H:i:s'),
        ]);

        return $client;
    }

    public function convertDealToClient(int $tenantId, int $dealId, array $input, int $actorId): array
    {
        $deal = $this->db->table('deals')->where('id', $dealId)->where('deleted_at', null)->get()->getRowArray();
        if (! $deal) {
            throw new RuntimeException('Deal not found.');
        }

        if (! empty($deal['converted_client_id'])) {
            $existing = $this->getClientDetail($tenantId, (int) $deal['converted_client_id']);
            if ($existing) {
                return $existing['client'];
            }
        }

        $client = $this->createClient($tenantId, [
            'company_name'    => $input['company_name'] ?? $deal['company_name'],
            'contact_person'  => $input['contact_person'] ?? ($deal['contact_person'] ?? ''),
            'phone_number'    => $input['phone_number'] ?? ($deal['phone_number'] ?? ''),
            'email'           => $input['email'] ?? ($deal['email'] ?? ''),
            'gstin'           => $input['gstin'] ?? '',
            'billing_address' => $input['billing_address'] ?? '',
            'state_id'        => $input['state_id'] ?? $deal['state_id'],
            'district_id'     => $input['district_id'] ?? $deal['district_id'],
            'industry'        => $input['industry'] ?? '',
            'source_lead_id'  => ! empty($deal['lead_id']) ? (int) $deal['lead_id'] : null,
            'source_deal_id'  => $dealId,
            'owner_id'        => $input['owner_id'] ?? $deal['owner_id'],
            'notes'           => $input['notes'] ?? ('Converted from Deal ' . $deal['deal_code']),
        ], $actorId);

        $this->db->table('deals')->where('id', $dealId)->update([
            'converted_client_id' => (int) $client['id'],
            'updated_at'          => date('Y-m-d H:i:s'),
        ]);

        if (! empty($deal['lead_id'])) {
            $this->db->table('leads')->where('id', (int) $deal['lead_id'])->where('converted_client_id', null)->update([
                'converted_client_id' => (int) $client['id'],
                'updated_at'          => date('Y-m-d H:i:s'),
            ]);
        }

        return $client;
    }

    private function nextClientCode(): string
    {
        $seqKey = 'client_code';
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

        return 'CLX-' . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
