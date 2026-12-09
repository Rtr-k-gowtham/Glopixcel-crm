<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class SmartImportSeeder extends Seeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        // 1. Seed organization-wide field aliases (English + Tamil)
        $aliases = [
            // English aliases
            ['Company Name', 'company_name', 'en'],
            ['Business Name', 'company_name', 'en'],
            ['Account Name', 'company_name', 'en'],
            ['Firm Name', 'company_name', 'en'],
            ['Enterprise Name', 'company_name', 'en'],
            ['Mobile No', 'phone_number', 'en'],
            ['WhatsApp Number', 'phone_number', 'en'],
            ['Contact No', 'phone_number', 'en'],
            ['Telephone', 'phone_number', 'en'],
            ['Point of Contact', 'contact_person', 'en'],
            ['Representative', 'contact_person', 'en'],
            ['Mail ID', 'email', 'en'],
            ['Business Email', 'email', 'en'],
            ['Province', 'state_id', 'en'],
            ['Region', 'state_id', 'en'],
            ['Territory', 'district_id', 'en'],
            ['Lead Temperature', 'lead_type_id', 'en'],
            ['Interest Level', 'lead_type_id', 'en'],
            ['Priority', 'lead_type_id', 'en'],
            ['Meeting Mode', 'meeting_type', 'en'],
            ['Visit Type', 'meeting_type', 'en'],
            ['Business Size', 'volume_id', 'en'],
            ['Segment', 'volume_id', 'en'],
            ['Interested Product', 'product_id', 'en'],
            ['Requirement', 'product_id', 'en'],
            ['Callback Date', 'follow_up_date', 'en'],
            ['Next Contact Date', 'follow_up_date', 'en'],
            ['Remarks', 'notes', 'en'],
            ['Discussion', 'notes', 'en'],
            // Tamil aliases
            ['நிறுவனம்', 'company_name', 'ta'],
            ['நிறுவன பெயர்', 'company_name', 'ta'],
            ['தொலைபேசி', 'phone_number', 'ta'],
            ['கைபேசி', 'phone_number', 'ta'],
            ['தொடர்பு நபர்', 'contact_person', 'ta'],
            ['மின்னஞ்சல்', 'email', 'ta'],
            ['மாநிலம்', 'state_id', 'ta'],
            ['மாவட்டம்', 'district_id', 'ta'],
            ['வகை', 'lead_type_id', 'ta'],
            ['அளவு', 'volume_id', 'ta'],
            ['பொருள்', 'product_id', 'ta'],
            ['குறிப்பு', 'notes', 'ta'],
        ];

        foreach ($aliases as [$src, $dest, $lang]) {
            $norm = strtolower(trim(preg_replace('/\s+/', ' ', $src) ?? $src));
            $exists = $this->db->table('import_field_aliases')
                ->where('normalized_alias', $norm)
                ->where('destination_field', $dest)
                ->where('scope', 'global')
                ->countAllResults();

            if ($exists === 0) {
                $this->db->table('import_field_aliases')->insert([
                    'source_alias'      => $src,
                    'normalized_alias'  => $norm,
                    'destination_field' => $dest,
                    'language'          => $lang,
                    'scope'             => 'global',
                    'user_id'           => null,
                    'approval_count'    => 3,
                    'rejection_count'   => 0,
                    'status'            => 'approved',
                    'last_approved_at'  => $now,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
            }
        }

        // 2. Seed configurable master value aliases
        $leadTypes = array_column($this->db->table('lead_types')->get()->getResultArray(), 'id', 'name');
        $volumes   = array_column($this->db->table('volumes')->get()->getResultArray(), 'id', 'name');
        $states    = array_column($this->db->table('states')->get()->getResultArray(), 'id', 'name');
        $districts = array_column($this->db->table('districts')->get()->getResultArray(), 'id', 'name');

        $masterMappings = [
            ['lead_types', 'High Interest', $leadTypes['Hot'] ?? null, 'Hot'],
            ['lead_types', 'High', $leadTypes['Hot'] ?? null, 'Hot'],
            ['lead_types', 'Medium Interest', $leadTypes['Warm'] ?? null, 'Warm'],
            ['lead_types', 'Medium', $leadTypes['Warm'] ?? null, 'Warm'],
            ['lead_types', 'Low Interest', $leadTypes['Cold'] ?? null, 'Cold'],
            ['lead_types', 'Low', $leadTypes['Cold'] ?? null, 'Cold'],
            ['volumes', 'Medium', $volumes['Mid'] ?? null, 'Mid'],
            ['volumes', 'Small Business', $volumes['Small'] ?? null, 'Small'],
            ['volumes', 'Large Business', $volumes['Large'] ?? null, 'Large'],
            ['volumes', 'Corporate', $volumes['Enterprise'] ?? null, 'Enterprise'],
            ['meeting_type', 'Virtual', null, 'Online'],
            ['meeting_type', 'Video Call', null, 'Online'],
            ['meeting_type', 'In Person', null, 'Offline'],
            ['meeting_type', 'Direct Meeting', null, 'Offline'],
            ['states', 'TN', $states['Tamil Nadu'] ?? null, 'Tamil Nadu'],
            ['states', 'Tamilnadu', $states['Tamil Nadu'] ?? null, 'Tamil Nadu'],
            ['states', 'MH', $states['Maharashtra'] ?? null, 'Maharashtra'],
            ['states', 'KA', $states['Karnataka'] ?? null, 'Karnataka'],
            ['districts', 'Kovai', $districts['Coimbatore'] ?? null, 'Coimbatore'],
            ['districts', 'Bangalore', $districts['Bengaluru Urban'] ?? ($districts['Bengaluru'] ?? null), 'Bengaluru'],
        ];

        foreach ($masterMappings as [$type, $src, $destId, $destLabel]) {
            if ($destId === null && ! in_array($type, ['meeting_type'], true)) {
                continue;
            }
            $norm = strtolower(trim($src));
            $exists = $this->db->table('import_master_mappings')
                ->where('master_type', $type)
                ->where('normalized_value', $norm)
                ->countAllResults();

            if ($exists === 0) {
                $this->db->table('import_master_mappings')->insert([
                    'master_type'           => $type,
                    'source_value'          => $src,
                    'normalized_value'      => $norm,
                    'destination_master_id' => $destId,
                    'destination_label'     => $destLabel,
                    'status'                => 'approved',
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ]);
            }
        }

        // 3. Seed sample reusable mapping profiles
        $profiles = [
            [
                'profile_name'           => 'Zoho CRM Export',
                'source_system'          => 'Zoho CRM',
                'file_type'              => 'csv',
                'structural_fingerprint' => hash('sha256', 'account name|phone|contact name|email|state|city|lead rating|product'),
                'mapping_config'         => json_encode([
                    'Account Name' => 'company_name',
                    'Phone'        => 'phone_number',
                    'Contact Name' => 'contact_person',
                    'Email'        => 'email',
                    'State'        => 'state_id',
                    'City'         => 'district_id',
                    'Lead Rating'  => 'lead_type_id',
                    'Product'      => 'product_id',
                ]),
                'import_mode' => 'insert_only',
            ],
            [
                'profile_name'           => 'Sales Team Excel',
                'source_system'          => 'Microsoft Excel',
                'file_type'              => 'xlsx',
                'structural_fingerprint' => hash('sha256', 'business name|mobile no|representative|email id|region|district|priority|notes'),
                'mapping_config'         => json_encode([
                    'Business Name'  => 'company_name',
                    'Mobile No'      => 'phone_number',
                    'Representative' => 'contact_person',
                    'Email ID'       => 'email',
                    'Region'         => 'state_id',
                    'District'       => 'district_id',
                    'Priority'       => 'lead_type_id',
                    'Notes'          => 'notes',
                ]),
                'import_mode' => 'insert_update',
            ],
        ];

        foreach ($profiles as $prof) {
            $exists = $this->db->table('import_mapping_profiles')
                ->where('profile_name', $prof['profile_name'])
                ->countAllResults();
            if ($exists === 0) {
                $prof['version']    = 1;
                $prof['created_at'] = $now;
                $prof['updated_at'] = $now;
                $this->db->table('import_mapping_profiles')->insert($prof);
            }
        }
    }
}
