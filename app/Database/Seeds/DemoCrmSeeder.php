<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DemoCrmSeeder extends Seeder
{
    public function run(): void
    {
        if ($this->db->table('leads')->countAllResults() > 0) {
            return;
        }

        $leadTypes = array_column($this->db->table('lead_types')->get()->getResultArray(), 'id', 'name');
        $volumes   = array_column($this->db->table('volumes')->get()->getResultArray(), 'id', 'name');
        $products  = array_column($this->db->table('products')->get()->getResultArray(), 'id', 'product_code');
        $users     = $this->db->table('users')->select('id, username')->get()->getResultArray();
        $userIds   = array_column($users, 'id');

        $stateLookup = [];
        foreach ($this->db->table('states')->get()->getResultArray() as $s) {
            $stateLookup[$s['name']] = (int) $s['id'];
        }

        $findDistrict = function (int $stateId, string $preferred): ?int {
            $row = $this->db->table('districts')
                ->where('state_id', $stateId)
                ->like('name', $preferred)
                ->get()
                ->getRowArray();
            if ($row !== null) {
                return (int) $row['id'];
            }
            $fallback = $this->db->table('districts')->where('state_id', $stateId)->get()->getRowArray();

            return $fallback !== null ? (int) $fallback['id'] : null;
        };

        $demoLeads = [
            ['Velox Manufacturing Pvt Ltd', '9840123401', 'Karthik Subramanian', 'karthik@veloxmfg.example', 'Tamil Nadu', 'Chennai', 'Hot', 'Online', 'Enterprise', 'GLX-ERP', -12],
            ['Apex Precision Components', '9820456702', 'Neha Kulkarni', 'neha.k@apexprecision.example', 'Maharashtra', 'Pune', 'Hot', 'Offline', 'Large', 'GLX-CRM', -10],
            ['BluePeak Logistics India', '9811234503', 'Siddharth Malhotra', 'siddharth@bluepeak.example', 'Delhi', 'New Delhi', 'Warm', 'Online', 'Enterprise', 'GLX-CLD', -9],
            ['Deccan Agro Foods LLP', '9849012304', 'Raghavendra Rao', 'raghav@deccanagro.example', 'Telangana', 'Hyderabad', 'Hot', 'Offline', 'Large', 'GLX-ERP', -8],
            ['Kaveri Retail Marts', '9845098705', 'Deepa Hegde', 'deepa@kaveriretail.example', 'Karnataka', 'Bengaluru', 'Warm', 'Online', 'Mid', 'GLX-POS', -7],
            ['Narmada Pharma Distributors', '9826011206', 'Amitabh Joshi', 'amit@narmadapharma.example', 'Madhya Pradesh', 'Indore', 'Hot', 'Online', 'Large', 'GLX-HCM', -6],
            ['Surya Renewable Energy', '9825044307', 'Harshad Patel', 'harshad@suryarenew.example', 'Gujarat', 'Ahmedabad', 'Warm', 'Offline', 'Enterprise', 'GLX-ANA', -5],
            ['Malabar Spice Exports', '9847055408', 'Fathima Beevi', 'fathima@malabarspice.example', 'Kerala', 'Ernakulam', 'Cold', 'Online', 'Small', 'GLX-CRM', -5],
            ['Aravalli Textiles Group', '9829066509', 'Rajendra Rathore', 'rajendra@aravallitex.example', 'Rajasthan', 'Jaipur', 'Warm', 'Offline', 'Large', 'GLX-ERP', -4],
            ['Hooghly Marine Engineering', '9830077610', 'Subhashis Sen', 'subhashis@hooghlymarine.example', 'West Bengal', 'Kolkata', 'Cold', 'Online', 'Mid', 'GLX-HCM', -4],
            ['Gomti Healthcare Systems', '9839088711', 'Pallavi Verma', 'pallavi@gomtihealth.example', 'Uttar Pradesh', 'Lucknow', 'Hot', 'Online', 'Enterprise', 'GLX-CLD', -3],
            ['Sutlej Cold Chain Corp', '9814099812', 'Gurpreet Gill', 'gurpreet@sutlejcold.example', 'Punjab', 'Ludhiana', 'Warm', 'Offline', 'Mid', 'GLX-ANA', -3],
            ['Sahyadri Auto Ancillaries', '9822010913', 'Prashant Deshmukh', 'prashant@sahyadriauto.example', 'Maharashtra', 'Mumbai', 'Hot', 'Offline', 'Enterprise', 'GLX-ERP', -2],
            ['Brahmaputra Tea Estates', '9864021014', 'Anirban Bora', 'anirban@brahmatea.example', 'Assam', 'Kamrup', 'Cold', 'Online', 'Small', 'GLX-POS', -2],
            ['Konark Steel & Alloys', '9861032115', 'Biswajit Mohanty', 'biswajit@konarksteel.example', 'Odisha', 'Khordha', 'Warm', 'Online', 'Large', 'GLX-HCM', -1],
            ['Chola FinTech Solutions', '9840543216', 'Meenakshi Sundaram', 'meenakshi@cholafintech.example', 'Tamil Nadu', 'Coimbatore', 'Hot', 'Online', 'Mid', 'GLX-CRM', -1],
            ['Vindhya Infra Projects', '9893065417', 'Manish Tiwari', 'manish@vindhyainfra.example', 'Madhya Pradesh', 'Bhopal', 'Cold', 'Offline', 'Small', 'GLX-ANA', 0],
            ['Silicon Valley Tech Parks', '9880176518', 'Rohan Deshpande', 'rohan.d@svtechparks.example', 'Karnataka', 'Mysuru', 'Hot', 'Online', 'Enterprise', 'GLX-CRM', 0],
        ];

        $today   = date('Y-m-d');
        $now     = date('Y-m-d H:i:s');
        $creator = (int) ($userIds[0] ?? 1);

        $this->db->transBegin();
        try {
            $seq = 0;
            foreach ($demoLeads as $idx => $item) {
                $seq++;
                $leadCode = sprintf('GLX-LD-%05d', $seq);
                $stateId  = $stateLookup[$item[4]] ?? reset($stateLookup);
                $distId   = $findDistrict((int) $stateId, $item[5]);
                $assigned = (int) $userIds[$idx % count($userIds)];
                $createdAt = date('Y-m-d H:i:s', strtotime($item[10] . ' days +' . (($idx % 8) + 9) . ' hours'));

                $this->db->table('leads')->insert([
                    'lead_code'        => $leadCode,
                    'company_name'     => $item[0],
                    'phone_number'     => $item[1],
                    'contact_person'   => $item[2],
                    'email'            => $item[3],
                    'state_id'         => $stateId,
                    'district_id'      => $distId,
                    'lead_type_id'     => $leadTypes[$item[6]] ?? reset($leadTypes),
                    'meeting_type'     => $item[7],
                    'volume_id'        => $volumes[$item[8]] ?? reset($volumes),
                    'product_id'       => $products[$item[9]] ?? reset($products),
                    'assigned_user_id' => $assigned,
                    'created_by'       => $creator,
                    'created_at'       => $createdAt,
                    'updated_at'       => $createdAt,
                ]);
                $leadId = (int) $this->db->insertID();

                // Seed follow-ups across overdue, today, upcoming, completed
                $fuOffset = match ($idx % 4) {
                    0       => '-2 days',
                    1       => '0 days',
                    2       => '+3 days',
                    default => '-4 days',
                };
                $fuStatus = ($idx % 4 === 3) ? 'Completed' : 'Pending';
                $fuDate   = date('Y-m-d', strtotime($fuOffset));
                $fuTime   = sprintf('%02d:30:00', 10 + ($idx % 7));

                $this->db->table('follow_ups')->insert([
                    'lead_id'          => $leadId,
                    'follow_up_date'   => $fuDate,
                    'follow_up_time'   => $fuTime,
                    'assigned_user_id' => $assigned,
                    'status'           => $fuStatus,
                    'notes'            => $fuStatus === 'Completed'
                        ? 'Completed initial discovery call and shared technical brochure.'
                        : 'Follow up on commercial quote and implementation timeline.',
                    'completed_at'     => $fuStatus === 'Completed' ? $now : null,
                    'created_by'       => $creator,
                    'created_at'       => $createdAt,
                    'updated_at'       => $now,
                ]);

                // Seed meetings for first 10 leads (including today's meetings)
                if ($idx < 10) {
                    $mDateOffset = ($idx < 3) ? '0 days' : (($idx < 6) ? '+2 days' : '-3 days');
                    $mStatus     = ($idx >= 6) ? 'Completed' : 'Scheduled';
                    $mType       = $item[7];
                    $this->db->table('meetings')->insert([
                        'lead_id'          => $leadId,
                        'meeting_type'     => $mType,
                        'meeting_date'     => date('Y-m-d', strtotime($mDateOffset)),
                        'meeting_time'     => sprintf('%02d:00:00', 11 + ($idx % 6)),
                        'meeting_link'     => $mType === 'Online' ? 'https://meet.glopixcel.example/' . strtolower($leadCode) : null,
                        'meeting_location' => $mType === 'Offline' ? $item[5] . ' Corporate Office, ' . $item[4] : null,
                        'assigned_user_id' => $assigned,
                        'agenda'           => 'Product Walkthrough & Requirement Alignment',
                        'notes'            => 'Prepare multi-branch deployment architecture deck.',
                        'status'           => $mStatus,
                        'created_by'       => $creator,
                        'created_at'       => $createdAt,
                        'updated_at'       => $now,
                    ]);
                }

                // Initial lead note & activity log
                $this->db->table('lead_notes')->insert([
                    'lead_id'    => $leadId,
                    'note'       => 'Inbound enterprise inquiry captured for ' . $item[9] . ' (' . $item[8] . ' volume).',
                    'created_by' => $assigned,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);

                $this->db->table('activity_logs')->insert([
                    'lead_id'     => $leadId,
                    'user_id'     => $assigned,
                    'module'      => 'leads',
                    'action'      => 'created',
                    'description' => "Created lead {$leadCode} for {$item[0]}",
                    'ip_address'  => '127.0.0.1',
                    'created_at'  => $createdAt,
                ]);
            }

            // Initialize concurrency-safe lead sequence
            $this->db->table('lead_sequences')->insert([
                'seq_key'     => 'lead_code',
                'last_number' => $seq,
                'updated_at'  => $now,
            ]);

            // Seed notifications for active users
            foreach ($userIds as $uid) {
                $this->db->table('notifications')->insertBatch([
                    [
                        'user_id'    => $uid,
                        'title'      => 'Today\'s Follow-up Reminder',
                        'message'    => 'You have scheduled follow-ups and meetings due today (' . $today . ').',
                        'link'       => '/follow-ups',
                        'type'       => 'warning',
                        'is_read'    => 0,
                        'created_at' => $now,
                    ],
                    [
                        'user_id'    => $uid,
                        'title'      => 'Hot Lead Assigned',
                        'message'    => 'New Hot enterprise lead Velox Manufacturing Pvt Ltd (GLX-LD-00001) is active.',
                        'link'       => '/leads/view/1',
                        'type'       => 'info',
                        'is_read'    => 0,
                        'created_at' => $now,
                    ],
                ]);
            }

            // Seed default CRM settings via codeigniter4/settings
            service('settings')->set('Crm.companyName', 'Glopixcel Technologies Pvt Ltd');
            service('settings')->set('Crm.timezone', 'Asia/Kolkata');
            service('settings')->set('Crm.leadPrefix', 'GLX-LD-');
            service('settings')->set('Crm.dateFormat', 'd M Y');
            service('settings')->set('Crm.defaultRowsPerPage', 25);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }
}
