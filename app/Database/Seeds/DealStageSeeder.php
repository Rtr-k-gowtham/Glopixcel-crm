<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

class DealStageSeeder extends Seeder
{
    public function run(): void
    {
        $now = date('Y-m-d H:i:s');
        $stages = [
            [
                'name'        => 'Qualification',
                'slug'        => 'qualification',
                'probability' => 10,
                'color'       => '#6366F1',
                'sort_order'  => 1,
                'is_won'      => 0,
                'is_lost'     => 0,
                'is_active'   => 1,
            ],
            [
                'name'        => 'Demo / Needs Analysis',
                'slug'        => 'demo-needs-analysis',
                'probability' => 25,
                'color'       => '#0284C7',
                'sort_order'  => 2,
                'is_won'      => 0,
                'is_lost'     => 0,
                'is_active'   => 1,
            ],
            [
                'name'        => 'Proposal Sent',
                'slug'        => 'proposal-sent',
                'probability' => 50,
                'color'       => '#9224CC',
                'sort_order'  => 3,
                'is_won'      => 0,
                'is_lost'     => 0,
                'is_active'   => 1,
            ],
            [
                'name'        => 'Negotiation',
                'slug'        => 'negotiation',
                'probability' => 75,
                'color'       => '#D97706',
                'sort_order'  => 4,
                'is_won'      => 0,
                'is_lost'     => 0,
                'is_active'   => 1,
            ],
            [
                'name'        => 'Closed Won',
                'slug'        => 'closed-won',
                'probability' => 100,
                'color'       => '#16A34A',
                'sort_order'  => 5,
                'is_won'      => 1,
                'is_lost'     => 0,
                'is_active'   => 1,
            ],
            [
                'name'        => 'Closed Lost',
                'slug'        => 'closed-lost',
                'probability' => 0,
                'color'       => '#DC2626',
                'sort_order'  => 6,
                'is_won'      => 0,
                'is_lost'     => 1,
                'is_active'   => 1,
            ],
        ];

        $builder = $this->db->table('deal_stages');
        foreach ($stages as $s) {
            $exists = $builder->where('slug', $s['slug'])->get()->getRowArray();
            if ($exists === null) {
                $s['created_at'] = $now;
                $s['updated_at'] = $now;
                $builder->insert($s);
            }
        }
    }
}
