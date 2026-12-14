<?php

declare(strict_types=1);

namespace App\Services\Integrations;

use App\Models\IntegrationAccountModel;
use App\Models\IntegrationSourceModel;
use App\Models\IntegrationWebhookEventModel;

class WebhookProcessingService
{
    public function processMetaWebhook(array $payload): array
    {
        $eventModel = model(IntegrationWebhookEventModel::class);
        $metaSvc    = new MetaIntegrationService();
        $mapper     = new FieldMappingService();
        $importer   = new LeadImportService();
        $logger     = new IntegrationLoggingService();

        $processed = 0;
        $skipped   = 0;

        foreach (($payload['entry'] ?? []) as $entry) {
            $pageId = (string) ($entry['id'] ?? '');
            foreach (($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? '') !== 'leadgen') {
                    continue;
                }
                $val       = $change['value'] ?? [];
                $leadgenId = (string) ($val['leadgen_id'] ?? '');
                $formId    = (string) ($val['form_id'] ?? '');
                if ($leadgenId === '') {
                    continue;
                }

                // Deduplicate webhook event
                $existingEvent = $eventModel
                    ->where('provider', 'meta_lead_ads')
                    ->where('external_event_id', $leadgenId)
                    ->first();
                if ($existingEvent !== null) {
                    $skipped++;
                    continue;
                }

                // Locate tenant & source by subscribed page_id + form_id
                $sourceQuery = model(IntegrationSourceModel::class)
                    ->where('source_type', 'meta_form')
                    ->where('external_page_id', $pageId)
                    ->where('status', 'active');
                if ($formId !== '') {
                    $sourceQuery->where('external_form_id', $formId);
                }
                $source = $sourceQuery->first();
                if ($source === null && $pageId !== '') {
                    $source = model(IntegrationSourceModel::class)
                        ->where('source_type', 'meta_form')
                        ->where('external_page_id', $pageId)
                        ->where('status', 'active')
                        ->first();
                }

                $tenantId  = $source ? (int) $source['tenant_id'] : 1;
                $accountId = $source ? (int) $source['integration_account_id'] : 0;

                $eventId = (int) $eventModel->insert([
                    'provider'          => 'meta_lead_ads',
                    'external_event_id' => $leadgenId,
                    'tenant_id'         => $tenantId,
                    'payload'           => json_encode($change, JSON_UNESCAPED_UNICODE),
                    'processing_status' => 'processing',
                    'received_at'       => date('Y-m-d H:i:s'),
                ], true);

                if ($source === null || $accountId <= 0) {
                    $eventModel->update($eventId, [
                        'processing_status' => 'failed',
                        'error_message'     => "No active CRM source found for Page {$pageId} / Form {$formId}.",
                        'processed_at'      => date('Y-m-d H:i:s'),
                    ]);
                    continue;
                }

                $t0 = microtime(true);
                try {
                    $acc     = model(IntegrationAccountModel::class)->find($accountId);
                    $actorId = (int) ($acc['connected_by'] ?? 1);
                    $flat    = $metaSvc->fetchLeadById($accountId, $tenantId, $leadgenId);
                    $mapped  = $mapper->applyToRecord($tenantId, (int) $source['id'], $flat);
                    $res     = $importer->importMappedLead($tenantId, $mapped, [
                        'provider'           => 'meta_lead_ads',
                        'external_record_id' => $leadgenId,
                        'campaign_name'      => $flat['campaign_name'] ?? null,
                        'form_name'          => $source['source_name'],
                        'page_name'          => $source['external_page_name'],
                        'raw_payload'        => $flat,
                    ], $actorId);

                    $ms = (int) round((microtime(true) - $t0) * 1000);
                    $logger->record([
                        'tenant_id'              => $tenantId,
                        'integration_account_id' => $accountId,
                        'integration_source_id'  => (int) $source['id'],
                        'provider'               => 'meta_lead_ads',
                        'external_record_id'     => $leadgenId,
                        'crm_record_id'          => $res['crm_record_id'],
                        'event_type'             => 'webhook_leadgen',
                        'status'                 => $res['status'],
                        'error_message'          => $res['error'],
                        'raw_payload'            => $flat,
                        'execution_time_ms'      => $ms,
                    ]);

                    $eventModel->update($eventId, [
                        'processing_status' => $res['status'] === 'failed' ? 'failed' : 'processed',
                        'error_message'     => $res['error'],
                        'processed_at'      => date('Y-m-d H:i:s'),
                    ]);
                    $processed++;
                } catch (\Throwable $e) {
                    $ms = (int) round((microtime(true) - $t0) * 1000);
                    $logger->record([
                        'tenant_id'              => $tenantId,
                        'integration_account_id' => $accountId,
                        'integration_source_id'  => (int) $source['id'],
                        'provider'               => 'meta_lead_ads',
                        'external_record_id'     => $leadgenId,
                        'event_type'             => 'webhook_leadgen',
                        'status'                 => 'failed',
                        'error_message'          => $e->getMessage(),
                        'raw_payload'            => $val,
                        'next_retry_at'          => date('Y-m-d H:i:s', time() + 120),
                        'execution_time_ms'      => $ms,
                    ]);
                    $eventModel->update($eventId, [
                        'processing_status' => 'failed',
                        'error_message'     => $e->getMessage(),
                        'processed_at'      => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        }

        return ['processed' => $processed, 'skipped' => $skipped];
    }
}
