<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Models\LeadModel;
use App\Services\LeadService;
use App\Services\SmartImport\LocationMatchingService;
use App\Services\SmartImport\MasterMatchingService;
use CodeIgniter\Database\BaseConnection;

class LeadImportService
{
    private BaseConnection $db;
    private LeadService $leadService;
    private LocationMatchingService $locationSvc;
    private MasterMatchingService $masterSvc;

    public function __construct()
    {
        $this->db          = db_connect();
        $this->leadService = new LeadService();
        $this->locationSvc = new LocationMatchingService();
        $this->masterSvc   = new MasterMatchingService();
    }

    /**
     * Normalize, deduplicate, and create a CRM lead via the existing LeadService.
     *
     * @param array<string, mixed> $mapped
     * @param array<string, mixed> $meta
     * @return array{status: string, crm_record_id: ?int, error: ?string}
     */
    public function importMappedLead(int $tenantId, array $mapped, array $meta, int $actorId): array
    {
        $provider   = (string) ($meta['provider'] ?? '');
        $externalId = trim((string) ($meta['external_record_id'] ?? ''));

        // 1. Idempotent external_record_id deduplication per tenant & provider
        if ($provider !== '' && $externalId !== '') {
            $dupExt = $this->db->table('leads')
                ->select('id')
                ->where('tenant_id', $tenantId)
                ->where('external_provider', $provider)
                ->where('external_record_id', $externalId)
                ->where('deleted_at', null)
                ->get()
                ->getRowArray();

            if ($dupExt !== null) {
                return ['status' => 'duplicate', 'crm_record_id' => (int) $dupExt['id'], 'error' => 'Duplicate external record already imported.'];
            }
        }

        $companyName = trim((string) ($mapped['company_name'] ?? $mapped['contact_person'] ?? ''));
        if ($companyName === '') {
            return ['status' => 'failed', 'crm_record_id' => null, 'error' => 'Company / Lead Name is missing after field mapping.'];
        }

        $phone = trim((string) ($mapped['phone_number'] ?? ''));
        $email = trim((string) ($mapped['email'] ?? ''));

        // 2. Duplicate phone check within tenant
        if ($phone !== '') {
            $normDigits = preg_replace('/\D+/', '', $phone) ?? '';
            if (strlen($normDigits) >= 10) {
                $tail = substr($normDigits, -10);
                $dupPhone = $this->db->table('leads')
                    ->select('id')
                    ->where('tenant_id', $tenantId)
                    ->where('deleted_at', null)
                    ->groupStart()
                    ->where('phone_number', $phone)
                    ->orLike('phone_number', $tail)
                    ->groupEnd()
                    ->get()
                    ->getRowArray();
                if ($dupPhone !== null) {
                    return ['status' => 'duplicate', 'crm_record_id' => (int) $dupPhone['id'], 'error' => 'Duplicate phone number already exists in CRM.'];
                }
            }
        }

        // 3. Resolve Location & Master references (auto-creating missing text values cleanly)
        $loc = $this->locationSvc->resolve($mapped['state'] ?? null, $mapped['district'] ?? null);
        $lt  = $this->masterSvc->matchMaster('lead_types', trim((string) ($mapped['lead_type'] ?? '')) ?: 'Hot');
        $vol = ! empty($mapped['volume']) ? $this->masterSvc->matchMaster('volumes', (string) $mapped['volume']) : ['id' => null];
        $prd = ! empty($mapped['product']) ? $this->masterSvc->matchMaster('products', (string) $mapped['product']) : ['id' => null];
        $mt  = ! empty($mapped['meeting_type']) ? $this->masterSvc->matchMaster('meeting_type', (string) $mapped['meeting_type']) : ['label' => 'Online'];

        $notesParts = [];
        if (! empty($mapped['notes'])) {
            $notesParts[] = trim((string) $mapped['notes']);
        }
        if (! empty($meta['campaign_name'])) {
            $notesParts[] = 'Campaign: ' . $meta['campaign_name'];
        }
        if (! empty($meta['form_name'])) {
            $notesParts[] = 'Form: ' . $meta['form_name'];
        }
        if (! empty($meta['page_name'])) {
            $notesParts[] = 'Page: ' . $meta['page_name'];
        }

        $leadInput = [
            'company_name'   => $companyName,
            'phone_number'   => $phone,
            'contact_person' => $mapped['contact_person'] ?? $companyName,
            'email'          => $email,
            'state_id'       => $loc['state_id'],
            'district_id'    => $loc['district_id'],
            'lead_type_id'   => (int) ($lt['id'] ?? 1),
            'meeting_type'   => $mt['label'] ?? 'Online',
            'volume_id'      => $vol['id'] ?? null,
            'product_id'     => $prd['id'] ?? null,
            'notes'          => implode(' | ', $notesParts),
        ];

        $created = $this->leadService->createLead($leadInput, $actorId);
        $leadId  = (int) ($created['id'] ?? 0);

        if ($leadId > 0) {
            $this->db->table('leads')->where('id', $leadId)->update([
                'tenant_id'              => $tenantId,
                'external_provider'      => $provider ?: null,
                'external_record_id'     => $externalId ?: null,
                'external_campaign_name' => $meta['campaign_name'] ?? ($mapped['external_campaign_name'] ?? null),
                'external_form_name'     => $meta['form_name'] ?? null,
                'external_page_name'     => $meta['page_name'] ?? null,
                'external_raw_data'      => isset($meta['raw_payload']) ? json_encode($meta['raw_payload'], JSON_UNESCAPED_UNICODE) : null,
            ]);

            try {
                $leadRow = $this->db->table('leads')->where('id', $leadId)->get()->getRowArray();
                if ($leadRow) {
                    $trig = $provider === 'meta_lead_ads' ? 'meta_lead_received' : ($provider === 'google_sheets' ? 'google_sheets_imported' : 'lead_created');
                    (new \App\Services\Meetings\MeetingAutomationService())->evaluateLeadTrigger((int) ($leadRow['tenant_id'] ?? $tenantId), $trig, $leadRow, [], $actorId);
                }
            } catch (\Throwable $e) {
                log_message('warning', 'Meeting automation external trigger failed: ' . $e->getMessage());
            }
        }

        return ['status' => 'success', 'crm_record_id' => $leadId, 'error' => null];
    }
}
