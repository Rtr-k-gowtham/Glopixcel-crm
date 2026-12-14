<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\LeadTypeModel;
use App\Models\ProductModel;
use App\Models\StateModel;
use App\Models\UserModel;
use App\Models\VolumeModel;
use App\Services\ActivityLogService;
use App\Services\ExportService;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\HTTP\ResponseInterface;

class Reports extends BaseController
{
    public const REPORT_TYPES = [
        'lead_summary'      => 'Lead Summary',
        'lead_type'         => 'Lead Type Report',
        'state_wise'        => 'State-wise Report',
        'district_wise'     => 'District-wise Report',
        'volume_wise'       => 'Volume-wise Report',
        'product_wise'      => 'Product-wise Report',
        'follow_up'         => 'Follow-up Report',
        'meeting'           => 'Meeting Report',
        'user_performance'  => 'User Performance Report',
        'deal_pipeline'     => 'Deal Pipeline Report',
        'sales_orders'      => 'Sales Orders & Collections',
        'invoices_summary'  => 'Invoices & Tax Report',
        'task_productivity' => 'Task & Project Productivity',
    ];

    public function index(): string
    {
        return view('reports/index', [
            'title'       => 'Reports & Analytics',
            'breadcrumbs' => [['label' => 'Reports']],
            'reportTypes' => self::REPORT_TYPES,
            'states'      => model(StateModel::class)->getActiveList(),
            'leadTypes'   => model(LeadTypeModel::class)->getActiveList(),
            'volumes'     => model(VolumeModel::class)->getActiveList(),
            'products'    => model(ProductModel::class)->getActiveList(),
            'users'       => model(UserModel::class)->getActiveAssignees(),
        ]);
    }

    public function dataApi(): ResponseInterface
    {
        $filters    = $this->request->getGet();
        $reportType = (string) ($filters['report_type'] ?? 'lead_summary');
        if (! isset(self::REPORT_TYPES[$reportType])) {
            $reportType = 'lead_summary';
        }

        $report = $this->buildReport($reportType, $filters);

        return crm_json_success('Report generated.', $report);
    }

    public function export(string $format): ResponseInterface
    {
        $filters    = $this->request->getGet();
        $reportType = (string) ($filters['report_type'] ?? 'lead_summary');
        if (! isset(self::REPORT_TYPES[$reportType])) {
            $reportType = 'lead_summary';
        }

        $report = $this->buildReport($reportType, $filters);
        $title  = self::REPORT_TYPES[$reportType];
        $slug   = 'glopixcel_' . $reportType;

        (new ActivityLogService())->log('reports', 'exported', "Exported {$title} as " . strtoupper($format));

        $exporter = new ExportService();
        if (strtolower($format) === 'pdf') {
            return $exporter->streamPdf($title, $report['headers'], $report['rows'], [
                'date_from' => $filters['date_from'] ?? 'All',
                'date_to'   => $filters['date_to'] ?? 'All',
                'count'     => count($report['rows']),
            ], $slug);
        }

        return $exporter->streamSpreadsheet(
            $title,
            $report['headers'],
            $report['rows'],
            strtolower($format) === 'csv' ? 'csv' : 'xlsx',
            $slug
        );
    }

    /**
     * Build report headers and tabular rows from actual MySQL/DB records.
     *
     * @return array{title: string, headers: list<string>, rows: list<list<mixed>>}
     */
    private function buildReport(string $type, array $filters): array
    {
        $db = db_connect();

        $applyLeadFilters = static function (BaseBuilder $b, string $alias = 'l') use ($filters): void {
            if (! empty($filters['date_from'])) {
                $b->where("{$alias}.created_at >=", $filters['date_from'] . ' 00:00:00');
            }
            if (! empty($filters['date_to'])) {
                $b->where("{$alias}.created_at <=", $filters['date_to'] . ' 23:59:59');
            }
            if (! empty($filters['state_id'])) {
                $b->where("{$alias}.state_id", (int) $filters['state_id']);
            }
            if (! empty($filters['district_id'])) {
                $b->where("{$alias}.district_id", (int) $filters['district_id']);
            }
            if (! empty($filters['lead_type_id'])) {
                $b->where("{$alias}.lead_type_id", (int) $filters['lead_type_id']);
            }
            if (! empty($filters['volume_id'])) {
                $b->where("{$alias}.volume_id", (int) $filters['volume_id']);
            }
            if (! empty($filters['product_id'])) {
                $b->where("{$alias}.product_id", (int) $filters['product_id']);
            }
            if (! empty($filters['assigned_user_id'])) {
                $b->where("{$alias}.assigned_user_id", (int) $filters['assigned_user_id']);
            }
        };

        switch ($type) {
            case 'lead_type':
                $b = $db->table('leads l')
                    ->select('lt.name AS label, COUNT(l.id) AS total, SUM(CASE WHEN l.meeting_type = \'Online\' THEN 1 ELSE 0 END) AS online_cnt, SUM(CASE WHEN l.meeting_type = \'Offline\' THEN 1 ELSE 0 END) AS offline_cnt', false)
                    ->join('lead_types lt', 'lt.id = l.lead_type_id', 'inner')
                    ->where('l.deleted_at', null);
                $applyLeadFilters($b);
                $data = $b->groupBy('lt.id, lt.name')->orderBy('total', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['Lead Type', 'Total Leads', 'Online Meetings', 'Offline Meetings'],
                    'rows'    => array_map(static fn ($r) => [$r['label'], (int) $r['total'], (int) $r['online_cnt'], (int) $r['offline_cnt']], $data),
                ];

            case 'state_wise':
                $b = $db->table('leads l')
                    ->select('COALESCE(s.name, \'Unassigned\') AS state_name, COUNT(l.id) AS total', false)
                    ->join('states s', 's.id = l.state_id', 'left')
                    ->where('l.deleted_at', null);
                $applyLeadFilters($b);
                $data = $b->groupBy('s.id, s.name')->orderBy('total', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['State / UT', 'Total Leads'],
                    'rows'    => array_map(static fn ($r) => [$r['state_name'], (int) $r['total']], $data),
                ];

            case 'district_wise':
                $b = $db->table('leads l')
                    ->select('COALESCE(s.name, \'-\') AS state_name, COALESCE(d.name, \'Unassigned\') AS district_name, COUNT(l.id) AS total', false)
                    ->join('states s', 's.id = l.state_id', 'left')
                    ->join('districts d', 'd.id = l.district_id', 'left')
                    ->where('l.deleted_at', null);
                $applyLeadFilters($b);
                $data = $b->groupBy('s.name, d.id, d.name')->orderBy('total', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['State / UT', 'District', 'Total Leads'],
                    'rows'    => array_map(static fn ($r) => [$r['state_name'], $r['district_name'], (int) $r['total']], $data),
                ];

            case 'volume_wise':
                $b = $db->table('leads l')
                    ->select('COALESCE(v.name, \'Unspecified\') AS volume_name, COUNT(l.id) AS total', false)
                    ->join('volumes v', 'v.id = l.volume_id', 'left')
                    ->where('l.deleted_at', null);
                $applyLeadFilters($b);
                $data = $b->groupBy('v.id, v.name')->orderBy('total', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['Volume Tier', 'Total Leads'],
                    'rows'    => array_map(static fn ($r) => [$r['volume_name'], (int) $r['total']], $data),
                ];

            case 'product_wise':
                $b = $db->table('leads l')
                    ->select('COALESCE(p.product_code, \'-\') AS code, COALESCE(p.name, \'Unspecified\') AS product_name, COUNT(l.id) AS total', false)
                    ->join('products p', 'p.id = l.product_id', 'left')
                    ->where('l.deleted_at', null);
                $applyLeadFilters($b);
                $data = $b->groupBy('p.id, p.product_code, p.name')->orderBy('total', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['Product Code', 'Product Name', 'Total Leads'],
                    'rows'    => array_map(static fn ($r) => [$r['code'], $r['product_name'], (int) $r['total']], $data),
                ];

            case 'follow_up':
                $b = $db->table('follow_ups f')
                    ->select('l.lead_code, l.company_name, l.phone_number, f.follow_up_date, f.follow_up_time, f.status, u.full_name AS assigned_user, f.notes')
                    ->join('leads l', 'l.id = f.lead_id AND l.deleted_at IS NULL', 'inner')
                    ->join('users u', 'u.id = f.assigned_user_id', 'left');
                if (! empty($filters['date_from'])) {
                    $b->where('f.follow_up_date >=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $b->where('f.follow_up_date <=', $filters['date_to']);
                }
                if (! empty($filters['assigned_user_id'])) {
                    $b->where('f.assigned_user_id', (int) $filters['assigned_user_id']);
                }
                $data = $b->orderBy('f.follow_up_date', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['Lead ID', 'Company Name', 'Phone', 'Date', 'Time', 'Status', 'Assigned To', 'Notes'],
                    'rows'    => array_map(static fn ($r) => [
                        $r['lead_code'],
                        $r['company_name'],
                        $r['phone_number'],
                        $r['follow_up_date'],
                        $r['follow_up_time'] ?? '-',
                        $r['status'],
                        $r['assigned_user'] ?? '-',
                        $r['notes'] ?? '',
                    ], $data),
                ];

            case 'meeting':
                $b = $db->table('meetings m')
                    ->select('l.lead_code, l.company_name, m.meeting_type, m.meeting_date, m.meeting_time, m.status, m.agenda, u.full_name AS assigned_user')
                    ->join('leads l', 'l.id = m.lead_id AND l.deleted_at IS NULL', 'inner')
                    ->join('users u', 'u.id = m.assigned_user_id', 'left');
                if (! empty($filters['date_from'])) {
                    $b->where('m.meeting_date >=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $b->where('m.meeting_date <=', $filters['date_to']);
                }
                if (! empty($filters['assigned_user_id'])) {
                    $b->where('m.assigned_user_id', (int) $filters['assigned_user_id']);
                }
                $data = $b->orderBy('m.meeting_date', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['Lead ID', 'Company Name', 'Type', 'Date', 'Time', 'Status', 'Agenda', 'Assigned To'],
                    'rows'    => array_map(static fn ($r) => [
                        $r['lead_code'],
                        $r['company_name'],
                        $r['meeting_type'],
                        $r['meeting_date'],
                        $r['meeting_time'] ?? '-',
                        $r['status'],
                        $r['agenda'] ?? '-',
                        $r['assigned_user'] ?? '-',
                    ], $data),
                ];

            case 'user_performance':
                $users = $db->table('users')->select('id, full_name, username')->where('deleted_at', null)->get()->getResultArray();
                $rows  = [];
                foreach ($users as $u) {
                    $uid = (int) $u['id'];
                    $leadCount = $db->table('leads')->where('assigned_user_id', $uid)->where('deleted_at', null)->countAllResults();
                    $fuDone    = $db->table('follow_ups')->where('assigned_user_id', $uid)->where('status', 'Completed')->countAllResults();
                    $fuPending = $db->table('follow_ups')->where('assigned_user_id', $uid)->where('status', 'Pending')->countAllResults();
                    $meetings  = $db->table('meetings')->where('assigned_user_id', $uid)->countAllResults();
                    $rows[]    = [
                        $u['full_name'] ?: $u['username'],
                        $leadCount,
                        $fuDone,
                        $fuPending,
                        $meetings,
                    ];
                }

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['User Name', 'Assigned Leads', 'Completed Follow-ups', 'Pending Follow-ups', 'Meetings'],
                    'rows'    => $rows,
                ];

            case 'deal_pipeline':
                $b = $db->table('deals d')
                    ->select('d.deal_code, d.title, d.company_name, ds.name AS stage_name, d.status, d.deal_value, d.probability, d.weighted_value, p.name AS product_name, u.full_name AS owner_name, d.expected_close_date')
                    ->join('deal_stages ds', 'ds.id = d.stage_id', 'left')
                    ->join('products p', 'p.id = d.product_id', 'left')
                    ->join('users u', 'u.id = d.owner_id', 'left')
                    ->where('d.deleted_at', null);
                if (! empty($filters['date_from'])) {
                    $b->where('d.created_at >=', $filters['date_from'] . ' 00:00:00');
                }
                if (! empty($filters['date_to'])) {
                    $b->where('d.created_at <=', $filters['date_to'] . ' 23:59:59');
                }
                if (! empty($filters['product_id'])) {
                    $b->where('d.product_id', (int) $filters['product_id']);
                }
                if (! empty($filters['assigned_user_id'])) {
                    $b->where('d.owner_id', (int) $filters['assigned_user_id']);
                }
                $data = $b->orderBy('d.id', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['Deal Code', 'Deal Title', 'Company', 'Stage', 'Status', 'Deal Value', 'Prob (%)', 'Weighted Value', 'Product', 'Owner', 'Expected Close'],
                    'rows'    => array_map(static fn ($r) => [
                        $r['deal_code'],
                        $r['title'],
                        $r['company_name'],
                        $r['stage_name'] ?? '-',
                        strtoupper((string) $r['status']),
                        number_format((float) $r['deal_value'], 2),
                        (int) $r['probability'] . '%',
                        number_format((float) $r['weighted_value'], 2),
                        $r['product_name'] ?? '-',
                        $r['owner_name'] ?? '-',
                        $r['expected_close_date'] ?: '-',
                    ], $data),
                ];

            case 'sales_orders':
                $b = $db->table('sales_orders so')
                    ->select('so.order_code, so.company_name, p.name AS product_name, so.final_deal_value, so.advance_amount, so.balance_due, so.status, so.actual_close_date, so.po_number, u.full_name AS owner_name')
                    ->join('products p', 'p.id = so.product_id', 'left')
                    ->join('users u', 'u.id = so.owner_id', 'left');
                if (! empty($filters['date_from'])) {
                    $b->where('so.actual_close_date >=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $b->where('so.actual_close_date <=', $filters['date_to']);
                }
                if (! empty($filters['product_id'])) {
                    $b->where('so.product_id', (int) $filters['product_id']);
                }
                if (! empty($filters['assigned_user_id'])) {
                    $b->where('so.owner_id', (int) $filters['assigned_user_id']);
                }
                $data = $b->orderBy('so.id', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['Order Code', 'Company', 'Product', 'Order Value', 'Paid', 'Balance Due', 'Status', 'Closed Date', 'PO / Ref', 'Owner'],
                    'rows'    => array_map(static fn ($r) => [
                        $r['order_code'],
                        $r['company_name'],
                        $r['product_name'] ?? '-',
                        number_format((float) $r['final_deal_value'], 2),
                        number_format((float) $r['advance_amount'], 2),
                        number_format((float) $r['balance_due'], 2),
                        strtoupper(str_replace('_', ' ', (string) $r['status'])),
                        $r['actual_close_date'] ?: '-',
                        $r['po_number'] ?: '-',
                        $r['owner_name'] ?? '-',
                    ], $data),
                ];

            case 'invoices_summary':
                $b = $db->table('invoices inv')
                    ->select('inv.invoice_number, inv.company_name, so.order_code, inv.issue_date, inv.due_date, inv.subtotal, inv.discount_total, inv.tax_total, inv.grand_total, inv.amount_paid, inv.balance_due, inv.status')
                    ->join('sales_orders so', 'so.id = inv.sales_order_id', 'left');
                if (! empty($filters['date_from'])) {
                    $b->where('inv.issue_date >=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $b->where('inv.issue_date <=', $filters['date_to']);
                }
                $data = $b->orderBy('inv.id', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['Invoice No', 'Company', 'Sales Order', 'Issue Date', 'Due Date', 'Subtotal', 'Discount', 'GST / Tax', 'Grand Total', 'Paid', 'Balance Due', 'Status'],
                    'rows'    => array_map(static fn ($r) => [
                        $r['invoice_number'],
                        $r['company_name'],
                        $r['order_code'] ?? '-',
                        $r['issue_date'],
                        $r['due_date'] ?: '-',
                        number_format((float) $r['subtotal'], 2),
                        number_format((float) $r['discount_total'], 2),
                        number_format((float) $r['tax_total'], 2),
                        number_format((float) $r['grand_total'], 2),
                        number_format((float) $r['amount_paid'], 2),
                        number_format((float) $r['balance_due'], 2),
                        strtoupper((string) $r['status']),
                    ], $data),
                ];

            case 'task_productivity':
                $today = date('Y-m-d');
                $projects = $db->table('tm_projects')->select('id, name, status')->where('deleted_at', null)->get()->getResultArray();
                $rows = [];
                foreach ($projects as $proj) {
                    $pid = (int) $proj['id'];
                    $total = $db->table('tm_tasks')->where('project_id', $pid)->where('deleted_at', null)->countAllResults();
                    $done = $db->table('tm_tasks')->where('project_id', $pid)->where('deleted_at', null)->whereIn('status', ['done', 'completed'])->countAllResults();
                    $inProg = $db->table('tm_tasks')->where('project_id', $pid)->where('deleted_at', null)->where('status', 'in_progress')->countAllResults();
                    $overdue = $db->table('tm_tasks')->where('project_id', $pid)->where('deleted_at', null)->where('due_date <', $today)->whereNotIn('status', ['done', 'completed'])->countAllResults();
                    $minsRow = $db->table('tm_time_logs tl')
                        ->selectSum('tl.duration_minutes', 'mins')
                        ->join('tm_tasks t', 't.id = tl.task_id', 'inner')
                        ->where('t.project_id', $pid)
                        ->get()->getRowArray();
                    $hours = round(((int) ($minsRow['mins'] ?? 0)) / 60, 1);
                    $rows[] = [
                        $proj['name'],
                        strtoupper((string) $proj['status']),
                        $total,
                        $done,
                        $inProg,
                        $overdue,
                        $hours . ' hrs',
                    ];
                }

                return [
                    'title'   => self::REPORT_TYPES[$type],
                    'headers' => ['Project', 'Status', 'Total Tasks', 'Completed', 'In Progress', 'Overdue', 'Hours Logged'],
                    'rows'    => $rows,
                ];

            case 'lead_summary':
            default:
                $b = $db->table('leads l')
                    ->select('l.lead_code, l.company_name, l.phone_number, l.contact_person, s.name AS state_name, d.name AS district_name, lt.name AS lead_type_name, v.name AS volume_name, p.name AS product_name, u.full_name AS assigned_user, l.created_at')
                    ->join('states s', 's.id = l.state_id', 'left')
                    ->join('districts d', 'd.id = l.district_id', 'left')
                    ->join('lead_types lt', 'lt.id = l.lead_type_id', 'left')
                    ->join('volumes v', 'v.id = l.volume_id', 'left')
                    ->join('products p', 'p.id = l.product_id', 'left')
                    ->join('users u', 'u.id = l.assigned_user_id', 'left')
                    ->where('l.deleted_at', null);
                $applyLeadFilters($b);
                $data = $b->orderBy('l.id', 'DESC')->get()->getResultArray();

                return [
                    'title'   => self::REPORT_TYPES['lead_summary'],
                    'headers' => ['Lead ID', 'Company Name', 'Phone', 'Contact Person', 'State', 'District', 'Lead Type', 'Volume', 'Product', 'Assigned To', 'Created'],
                    'rows'    => array_map(static fn ($r) => [
                        $r['lead_code'],
                        $r['company_name'],
                        $r['phone_number'],
                        $r['contact_person'] ?? '-',
                        $r['state_name'] ?? '-',
                        $r['district_name'] ?? '-',
                        $r['lead_type_name'] ?? '-',
                        $r['volume_name'] ?? '-',
                        $r['product_name'] ?? '-',
                        $r['assigned_user'] ?? '-',
                        substr((string) ($r['created_at'] ?? ''), 0, 10),
                    ], $data),
                ];
        }
    }
}
