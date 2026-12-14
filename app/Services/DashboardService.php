<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

class DashboardService
{
    private BaseConnection $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /**
     * Calculate all dashboard KPIs, charts, and operational widgets from DB.
     *
     * @return array<string, mixed>
     */
    public function getStatistics(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $today   = date('Y-m-d');
        $nowTime = date('H:i:s');

        $applyDate = static function ($builder, string $col = 'l.created_at') use ($dateFrom, $dateTo): void {
            if ($dateFrom !== null && $dateFrom !== '') {
                $builder->where($col . ' >=', $dateFrom . ' 00:00:00');
            }
            if ($dateTo !== null && $dateTo !== '') {
                $builder->where($col . ' <=', $dateTo . ' 23:59:59');
            }
        };

        // 1. KPI Cards
        $totalBuilder = $this->db->table('leads l')->where('l.deleted_at', null);
        $applyDate($totalBuilder);
        $totalLeads = $totalBuilder->countAllResults();

        $typeCounts = ['Hot' => 0, 'Warm' => 0, 'Cold' => 0];
        $typeRows   = $this->db->table('leads l')
            ->select('lt.name, COUNT(l.id) AS total')
            ->join('lead_types lt', 'lt.id = l.lead_type_id', 'inner')
            ->where('l.deleted_at', null);
        $applyDate($typeRows);
        $typeResults = $typeRows->groupBy('lt.name')->get()->getResultArray();
        foreach ($typeResults as $r) {
            $typeCounts[$r['name']] = (int) $r['total'];
        }

        $todayFollowUps = $this->db->table('follow_ups f')
            ->join('leads l', 'l.id = f.lead_id AND l.deleted_at IS NULL', 'inner')
            ->where('f.status', 'Pending')
            ->where('f.follow_up_date', $today)
            ->countAllResults();

        $overdueFollowUps = $this->db->table('follow_ups f')
            ->join('leads l', 'l.id = f.lead_id AND l.deleted_at IS NULL', 'inner')
            ->where('f.status', 'Pending')
            ->groupStart()
            ->where('f.follow_up_date <', $today)
            ->orGroupStart()
            ->where('f.follow_up_date', $today)
            ->where('f.follow_up_time IS NOT NULL')
            ->where('f.follow_up_time <', $nowTime)
            ->groupEnd()
            ->groupEnd()
            ->countAllResults();

        // 2. Charts
        // Growth Overview (last 14 days or date range, grouped in PHP for MySQL/SQLite portability)
        $rangeStart = $dateFrom ?: date('Y-m-d', strtotime('-13 days'));
        $rangeEnd   = $dateTo ?: $today;
        $growthRows = $this->db->table('leads l')
            ->select('l.created_at')
            ->where('l.deleted_at', null)
            ->where('l.created_at >=', $rangeStart . ' 00:00:00')
            ->where('l.created_at <=', $rangeEnd . ' 23:59:59')
            ->orderBy('l.created_at', 'ASC')
            ->get()
            ->getResultArray();

        $dailyBuckets = [];
        $curTs = strtotime($rangeStart);
        $endTs = strtotime($rangeEnd);
        if ($curTs !== false && $endTs !== false && ($endTs - $curTs) <= 60 * 86400) {
            while ($curTs <= $endTs) {
                $dailyBuckets[date('Y-m-d', $curTs)] = 0;
                $curTs = strtotime('+1 day', $curTs);
            }
        }
        foreach ($growthRows as $gr) {
            $day = substr((string) $gr['created_at'], 0, 10);
            $dailyBuckets[$day] = ($dailyBuckets[$day] ?? 0) + 1;
        }
        ksort($dailyBuckets);

        $growthChart = [
            'labels' => array_map(static fn ($d) => date('d M', strtotime($d)), array_keys($dailyBuckets)),
            'values' => array_values($dailyBuckets),
        ];

        // Lead Type Distribution
        $ltDistQuery = $this->db->table('lead_types lt')
            ->select('lt.name, lt.color, COUNT(l.id) AS total')
            ->join('leads l', 'l.lead_type_id = lt.id AND l.deleted_at IS NULL', 'left');
        if ($dateFrom || $dateTo) {
            $ltDistQuery = $this->db->table('leads l')
                ->select('lt.name, lt.color, COUNT(l.id) AS total')
                ->join('lead_types lt', 'lt.id = l.lead_type_id', 'inner')
                ->where('l.deleted_at', null);
            $applyDate($ltDistQuery);
        }
        $ltDistRows = $ltDistQuery->groupBy('lt.id, lt.name, lt.color')->orderBy('lt.sort_order', 'ASC')->get()->getResultArray();

        // Volume Distribution
        $volQuery = $this->db->table('volumes v')
            ->select('v.name, COUNT(l.id) AS total')
            ->join('leads l', 'l.volume_id = v.id AND l.deleted_at IS NULL', 'left');
        if ($dateFrom || $dateTo) {
            $volQuery = $this->db->table('leads l')
                ->select('v.name, COUNT(l.id) AS total')
                ->join('volumes v', 'v.id = l.volume_id', 'inner')
                ->where('l.deleted_at', null);
            $applyDate($volQuery);
        }
        $volRows = $volQuery->groupBy('v.id, v.name')->orderBy('v.sort_order', 'ASC')->get()->getResultArray();

        // Product Distribution
        $prodQuery = $this->db->table('products p')
            ->select('p.name, COUNT(l.id) AS total')
            ->join('leads l', 'l.product_id = p.id AND l.deleted_at IS NULL', 'left');
        if ($dateFrom || $dateTo) {
            $prodQuery = $this->db->table('leads l')
                ->select('p.name, COUNT(l.id) AS total')
                ->join('products p', 'p.id = l.product_id', 'inner')
                ->where('l.deleted_at', null);
            $applyDate($prodQuery);
        }
        $prodRows = $prodQuery->groupBy('p.id, p.name')->orderBy('total', 'DESC')->get()->getResultArray();

        // 3. Operational Widgets
        $recentLeads = $this->db->table('leads l')
            ->select('l.id, l.lead_code, l.company_name, l.contact_person, l.phone_number, l.created_at, lt.name AS lead_type_name, lt.color AS lead_type_color, p.product_code')
            ->join('lead_types lt', 'lt.id = l.lead_type_id', 'left')
            ->join('products p', 'p.id = l.product_id', 'left')
            ->where('l.deleted_at', null)
            ->orderBy('l.id', 'DESC')
            ->limit(6)
            ->get()
            ->getResultArray();

        $upcomingFollowUps = $this->db->table('follow_ups f')
            ->select('f.id, f.lead_id, f.follow_up_date, f.follow_up_time, f.status, l.lead_code, l.company_name, l.phone_number, u.full_name AS assigned_user_name')
            ->join('leads l', 'l.id = f.lead_id AND l.deleted_at IS NULL', 'inner')
            ->join('users u', 'u.id = f.assigned_user_id', 'left')
            ->where('f.status', 'Pending')
            ->where('f.follow_up_date >=', $today)
            ->orderBy('f.follow_up_date', 'ASC')
            ->orderBy('f.follow_up_time', 'ASC')
            ->limit(6)
            ->get()
            ->getResultArray();

        $todayMeetings = $this->db->table('meetings m')
            ->select('m.id, m.lead_id, m.meeting_type, m.meeting_date, m.meeting_time, m.meeting_link, m.meeting_location, m.status, m.agenda, l.lead_code, l.company_name')
            ->join('leads l', 'l.id = m.lead_id AND l.deleted_at IS NULL', 'inner')
            ->where('m.meeting_date', $today)
            ->orderBy('m.meeting_time', 'ASC')
            ->limit(6)
            ->get()
            ->getResultArray();

        $recentActivities = $this->db->table('activity_logs a')
            ->select('a.id, a.lead_id, a.module, a.action, a.description, a.created_at, u.full_name AS user_name')
            ->join('users u', 'u.id = a.user_id', 'left')
            ->orderBy('a.id', 'DESC')
            ->limit(8)
            ->get()
            ->getResultArray();

        // 4. Deal Pipeline KPIs, Stage Chart & Recent Deals
        $dealQuery = $this->db->table('deals d')
            ->select('d.id, d.deal_code, d.title, d.company_name, d.deal_value, d.weighted_value, d.probability, d.status, d.stage_id, d.created_at, ds.name AS stage_name, ds.color AS stage_color')
            ->join('deal_stages ds', 'ds.id = d.stage_id', 'left')
            ->where('d.deleted_at', null);
        $applyDate($dealQuery, 'd.created_at');
        $allDeals = $dealQuery->orderBy('d.id', 'DESC')->get()->getResultArray();

        $dealTotalVal       = 0.0;
        $dealOpenPipeline   = 0.0;
        $dealWeighted       = 0.0;
        $dealWonRev         = 0.0;
        $dealWonCount       = 0;
        $dealLostCount      = 0;
        foreach ($allDeals as $dl) {
            $v = (float) $dl['deal_value'];
            $w = (float) $dl['weighted_value'];
            $dealTotalVal += $v;
            if ($dl['status'] === 'won') {
                $dealWonRev += $v;
                $dealWonCount++;
            } elseif ($dl['status'] === 'lost') {
                $dealLostCount++;
            } else {
                $dealOpenPipeline += $v;
                $dealWeighted     += $w;
            }
        }
        $dealClosedTotal = $dealWonCount + $dealLostCount;
        $dealWinRate     = $dealClosedTotal > 0 ? round(($dealWonCount / $dealClosedTotal) * 100, 1) : 0.0;

        $stageRows = $this->db->table('deal_stages ds')
            ->select('ds.id, ds.name, ds.color, COUNT(d.id) AS total_count, COALESCE(SUM(d.deal_value), 0) AS total_value')
            ->join('deals d', 'd.stage_id = ds.id AND d.deleted_at IS NULL', 'left')
            ->where('ds.is_active', 1)
            ->groupBy('ds.id, ds.name, ds.color')
            ->orderBy('ds.sort_order', 'ASC')
            ->get()
            ->getResultArray();

        $recentDeals = array_slice($allDeals, 0, 6);

        return [
            'kpis' => [
                'total_leads'          => $totalLeads,
                'hot_leads'            => $typeCounts['Hot'] ?? 0,
                'warm_leads'           => $typeCounts['Warm'] ?? 0,
                'cold_leads'           => $typeCounts['Cold'] ?? 0,
                'today_followups'      => $todayFollowUps,
                'overdue_followups'    => $overdueFollowUps,
                'deal_total_count'     => count($allDeals),
                'deal_total_value'     => round($dealTotalVal, 2),
                'deal_open_pipeline'   => round($dealOpenPipeline, 2),
                'deal_weighted'        => round($dealWeighted, 2),
                'deal_won_revenue'     => round($dealWonRev, 2),
                'deal_win_rate'        => $dealWinRate,
            ],
            'charts' => [
                'growth' => $growthChart,
                'lead_types' => [
                    'labels' => array_column($ltDistRows, 'name'),
                    'values' => array_map('intval', array_column($ltDistRows, 'total')),
                    'colors' => array_column($ltDistRows, 'color'),
                ],
                'volumes' => [
                    'labels' => array_column($volRows, 'name'),
                    'values' => array_map('intval', array_column($volRows, 'total')),
                ],
                'products' => [
                    'labels' => array_column($prodRows, 'name'),
                    'values' => array_map('intval', array_column($prodRows, 'total')),
                ],
                'deal_stages' => [
                    'labels' => array_column($stageRows, 'name'),
                    'values' => array_map('floatval', array_column($stageRows, 'total_value')),
                    'counts' => array_map('intval', array_column($stageRows, 'total_count')),
                    'colors' => array_column($stageRows, 'color'),
                ],
            ],
            'widgets' => [
                'recent_leads'       => $recentLeads,
                'recent_deals'       => $recentDeals,
                'upcoming_followups' => $upcomingFollowUps,
                'today_meetings'     => $todayMeetings,
                'recent_activities'  => $recentActivities,
            ],
        ];
    }
}
