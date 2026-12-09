<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class MasterSeeder extends Seeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');

        $leadTypes = [
            ['name' => 'Hot', 'color' => '#DC2626', 'description' => 'High-intent prospect ready for proposal or demo.', 'sort_order' => 1, 'is_active' => 1],
            ['name' => 'Warm', 'color' => '#D97706', 'description' => 'Engaged prospect evaluating requirements and pricing.', 'sort_order' => 2, 'is_active' => 1],
            ['name' => 'Cold', 'color' => '#2563EB', 'description' => 'Early-stage inquiry or long-term nurture prospect.', 'sort_order' => 3, 'is_active' => 1],
        ];

        foreach ($leadTypes as $row) {
            $exists = $this->db->table('lead_types')->where('name', $row['name'])->countAllResults();
            if ($exists === 0) {
                $row['created_at'] = $now;
                $row['updated_at'] = $now;
                $this->db->table('lead_types')->insert($row);
            }
        }

        $volumes = [
            ['name' => 'Small', 'description' => '1-25 users or single-site deployment.', 'sort_order' => 1, 'is_active' => 1],
            ['name' => 'Mid', 'description' => '26-150 users across regional operations.', 'sort_order' => 2, 'is_active' => 1],
            ['name' => 'Large', 'description' => '151-500 users with multi-branch workflows.', 'sort_order' => 3, 'is_active' => 1],
            ['name' => 'Enterprise', 'description' => '500+ users with custom SLA and integrations.', 'sort_order' => 4, 'is_active' => 1],
        ];

        foreach ($volumes as $row) {
            $exists = $this->db->table('volumes')->where('name', $row['name'])->countAllResults();
            if ($exists === 0) {
                $row['created_at'] = $now;
                $row['updated_at'] = $now;
                $this->db->table('volumes')->insert($row);
            }
        }

        $products = [
            ['product_code' => 'GLX-CRM', 'name' => 'Glopixcel Enterprise CRM', 'description' => 'B2B pipeline, lead tracking, and field sales suite.', 'is_active' => 1],
            ['product_code' => 'GLX-ERP', 'name' => 'Glopixcel Core ERP', 'description' => 'Inventory, procurement, GST billing, and accounting.', 'is_active' => 1],
            ['product_code' => 'GLX-HCM', 'name' => 'Glopixcel People & Payroll', 'description' => 'Attendance, shift scheduling, and statutory payroll.', 'is_active' => 1],
            ['product_code' => 'GLX-POS', 'name' => 'Glopixcel Retail POS', 'description' => 'Multi-store point of sale and barcode billing.', 'is_active' => 1],
            ['product_code' => 'GLX-ANA', 'name' => 'Glopixcel BI Analytics', 'description' => 'Executive KPI dashboards and automated reporting.', 'is_active' => 1],
            ['product_code' => 'GLX-CLD', 'name' => 'Glopixcel Cloud Connect', 'description' => 'API gateway, ERP connectors, and managed hosting.', 'is_active' => 1],
        ];

        foreach ($products as $row) {
            $exists = $this->db->table('products')->where('product_code', $row['product_code'])->countAllResults();
            if ($exists === 0) {
                $row['created_at'] = $now;
                $row['updated_at'] = $now;
                $this->db->table('products')->insert($row);
            }
        }
    }
}
