<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class IntegrationSeeder extends Seeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');
        $catalog = [
            [
                'provider'    => 'meta_lead_ads',
                'name'        => 'Meta Lead Ads',
                'category'    => 'Social Media',
                'description' => 'Sync Facebook & Instagram Instant Form leads in real time via Meta Graph API & Webhooks.',
                'icon_name'   => 'megaphone',
                'status'      => 'active',
            ],
            [
                'provider'    => 'google_sheets',
                'name'        => 'Google Sheets',
                'category'    => 'Google Workspace',
                'description' => 'Automatically import new rows from Google Spreadsheets with custom column mapping.',
                'icon_name'   => 'table',
                'status'      => 'active',
            ],
            [
                'provider'    => 'google_meet',
                'name'        => 'Google Meet & Calendar',
                'category'    => 'Google Workspace',
                'description' => 'Automated Google Meet link generation, FreeBusy scheduling, and 2-way Google Calendar sync.',
                'icon_name'   => 'video',
                'status'      => 'active',
            ],
            [
                'provider'    => 'whatsapp_cloud',
                'name'        => 'WhatsApp Cloud API',
                'category'    => 'Communication',
                'description' => 'Send approved meeting confirmations, reminders, reschedule, and cancellation notices via Meta WhatsApp Cloud API.',
                'icon_name'   => 'message-circle',
                'status'      => 'active',
            ],
            [
                'provider'    => 'zapier_webhook',
                'name'        => 'Zapier / Make',
                'category'    => 'Automation',
                'description' => 'Connect 5,000+ apps to your CRM using authenticated automation triggers.',
                'icon_name'   => 'zap',
                'status'      => 'coming_soon',
            ],
            [
                'provider'    => 'rest_webhooks',
                'name'        => 'Inbound Webhooks',
                'category'    => 'Developer Tools',
                'description' => 'Receive signed JSON lead payloads from custom websites and landing pages.',
                'icon_name'   => 'webhook',
                'status'      => 'coming_soon',
            ],
        ];

        $builder = $this->db->table('integrations');
        foreach ($catalog as $item) {
            $exists = $builder->where('provider', $item['provider'])->get()->getRowArray();
            if ($exists === null) {
                $item['created_at'] = $now;
                $item['updated_at'] = $now;
                $builder->insert($item);
            }
        }
    }
}
