<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Models\IntegrationFieldMappingModel;
use App\Models\IntegrationSourceModel;
use RuntimeException;

class FieldMappingService
{
    private IntegrationFieldMappingModel $mappingModel;

    public function __construct()
    {
        $this->mappingModel = model(IntegrationFieldMappingModel::class);
    }

    /**
     * Supported CRM destination fields for integration mapping.
     *
     * @return array<string, array{label: string, required: bool}>
     */
    public function getCrmFields(): array
    {
        return [
            'company_name'           => ['label' => 'Company / Lead Name', 'required' => true],
            'contact_person'         => ['label' => 'Contact Person', 'required' => false],
            'phone_number'           => ['label' => 'Phone Number', 'required' => false],
            'email'                  => ['label' => 'Email Address', 'required' => false],
            'state'                  => ['label' => 'State', 'required' => false],
            'district'               => ['label' => 'District', 'required' => false],
            'lead_type'              => ['label' => 'Lead Type', 'required' => false],
            'product'                => ['label' => 'Product', 'required' => false],
            'volume'                 => ['label' => 'Volume', 'required' => false],
            'meeting_type'           => ['label' => 'Meeting Type', 'required' => false],
            'notes'                  => ['label' => 'Notes / Remarks', 'required' => false],
            'external_campaign_name' => ['label' => 'Campaign Name', 'required' => false],
            'created_time'           => ['label' => 'Lead Date', 'required' => false],
        ];
    }

    /**
     * Auto-detect CRM field suggestions from external field/header names.
     *
     * @param list<string> $externalFields
     * @return list<array<string, mixed>>
     */
    public function autoDetect(array $externalFields): array
    {
        $patterns = [
            'company_name'           => ['company', 'company_name', 'business', 'organization', 'full_name', 'name', 'lead_name', 'client'],
            'contact_person'         => ['contact_person', 'contact_name', 'full_name', 'first_name', 'person'],
            'phone_number'           => ['phone', 'phone_number', 'mobile', 'whatsapp', 'contact_number', 'tel'],
            'email'                  => ['email', 'email_address', 'mail', 'e_mail'],
            'state'                  => ['state', 'region', 'province'],
            'district'               => ['district', 'city', 'location', 'town'],
            'lead_type'              => ['lead_type', 'status', 'temperature', 'priority'],
            'product'                => ['product', 'service', 'course', 'plan', 'item'],
            'volume'                 => ['volume', 'size', 'budget', 'tier'],
            'meeting_type'           => ['meeting_type', 'mode', 'meeting'],
            'notes'                  => ['notes', 'message', 'comments', 'remark', 'requirements'],
            'external_campaign_name' => ['campaign', 'campaign_name', 'ad_name'],
            'created_time'           => ['created_time', 'created_at', 'date', 'lead_date', 'timestamp'],
        ];

        $out = [];
        foreach ($externalFields as $ext) {
            $norm = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $ext) ?? $ext, '_'));
            $matched = '';
            foreach ($patterns as $crmKey => $aliases) {
                if (in_array($norm, $aliases, true)) {
                    $matched = $crmKey;
                    break;
                }
            }
            if ($matched === '') {
                foreach ($patterns as $crmKey => $aliases) {
                    foreach ($aliases as $al) {
                        if (str_contains($norm, $al)) {
                            $matched = $crmKey;
                            break 2;
                        }
                    }
                }
            }
            $out[] = [
                'external_field' => $ext,
                'crm_field'      => $matched,
                'default_value'  => '',
                'is_required'    => $matched === 'company_name' ? 1 : 0,
            ];
        }

        return $out;
    }

    /**
     * Save field mappings for a specific integration source (tenant-scoped).
     *
     * @param list<array<string, mixed>> $mappings
     */
    public function saveMappings(int $tenantId, int $sourceId, array $mappings): void
    {
        $source = model(IntegrationSourceModel::class)
            ->where('id', $sourceId)
            ->where('tenant_id', $tenantId)
            ->first();
        if ($source === null) {
            throw new RuntimeException('Integration source not found.');
        }

        $validCrm = array_keys($this->getCrmFields());
        $this->mappingModel->where('integration_source_id', $sourceId)->where('tenant_id', $tenantId)->delete();

        foreach ($mappings as $m) {
            $ext = trim((string) ($m['external_field'] ?? ''));
            $crm = trim((string) ($m['crm_field'] ?? ''));
            if ($ext === '' || $crm === '' || ! in_array($crm, $validCrm, true)) {
                continue;
            }
            $this->mappingModel->insert([
                'tenant_id'             => $tenantId,
                'integration_source_id' => $sourceId,
                'external_field'        => $ext,
                'crm_field'             => $crm,
                'default_value'         => trim((string) ($m['default_value'] ?? '')) ?: null,
                'is_required'           => ! empty($m['is_required']) ? 1 : 0,
            ]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getMappings(int $tenantId, int $sourceId): array
    {
        return $this->mappingModel
            ->where('tenant_id', $tenantId)
            ->where('integration_source_id', $sourceId)
            ->orderBy('id', 'ASC')
            ->findAll();
    }

    /**
     * Apply saved mappings (or auto-detection fallback) to an incoming raw record.
     *
     * @param array<string, mixed> $rawRecord
     * @return array<string, mixed>
     */
    public function applyToRecord(int $tenantId, int $sourceId, array $rawRecord): array
    {
        $saved = $this->getMappings($tenantId, $sourceId);
        if ($saved === []) {
            $saved = $this->autoDetect(array_keys($rawRecord));
        }

        $mapped = [];
        foreach ($saved as $m) {
            $crmField = (string) ($m['crm_field'] ?? '');
            $extField = (string) ($m['external_field'] ?? '');
            if ($crmField === '' || $extField === '') {
                continue;
            }
            $val = $rawRecord[$extField] ?? '';
            if (is_array($val)) {
                $val = implode(', ', $val);
            }
            $val = trim((string) $val);
            if ($val === '' && ! empty($m['default_value'])) {
                $val = trim((string) $m['default_value']);
            }
            if ($val !== '') {
                $mapped[$crmField] = $val;
            }
        }

        return $mapped;
    }
}
