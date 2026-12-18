<?php

declare(strict_types=1);

namespace App\Controllers\Hrm;

use App\Services\Hrm\HrmImportService;
use App\Services\Hrm\HrmReportService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

class DashboardController extends BaseHrController
{
    public function __construct(
        private readonly HrmReportService $reports = new HrmReportService(),
        private readonly HrmImportService $importer = new HrmImportService()
    ) {
    }

    public function index(): string|ResponseInterface
    {
        $filters = [
            'department_id' => $this->request->getGet('department_id'),
            'branch_id'     => $this->request->getGet('branch_id'),
        ];
        $dash = $this->reports->getDashboardData($this->tenantId(), $filters);

        if ($this->wantsJson()) {
            return crm_json_success('HR dashboard loaded', $dash);
        }

        return view('hrm/dashboard', array_merge($this->sharedLookups(), [
            'title'       => 'HR Dashboard',
            'breadcrumbs' => [['label' => 'HR Management'], ['label' => 'Dashboard']],
            'dash'        => $dash,
            'filters'     => $filters,
        ]));
    }

    public function reports(): string|ResponseInterface
    {
        $reportKey = (string) ($this->request->getGet('report') ?: 'employee_master');
        $filters = [
            'date_from' => $this->request->getGet('date_from') ?: date('Y-m-01'),
            'date_to'   => $this->request->getGet('date_to') ?: date('Y-m-t'),
            'month'     => $this->request->getGet('month') ?: date('m'),
            'year'      => $this->request->getGet('year') ?: date('Y'),
        ];

        $data = $this->reports->generateReport($this->tenantId(), $reportKey, $filters);
        if ($this->wantsJson()) {
            return crm_json_success('HR report generated', array_merge($data, ['report' => $reportKey]));
        }

        return view('hrm/reports/index', array_merge($this->sharedLookups(), [
            'title'      => HrmReportService::REPORTS[$reportKey] ?? 'HR Reports',
            'breadcrumbs'=> [['label' => 'Analytics & Reports'], ['label' => 'HR Reports']],
            'reportList' => HrmReportService::REPORTS,
            'reportKey'  => $reportKey,
            'reportData' => $data,
            'filters'    => $filters,
        ]));
    }

    public function exportReport(): ResponseInterface
    {
        $reportKey = (string) ($this->request->getGet('report') ?: 'employee_master');
        $format    = strtolower((string) ($this->request->getGet('format') ?: 'csv'));
        $filters   = [
            'date_from' => $this->request->getGet('date_from') ?: date('Y-m-01'),
            'date_to'   => $this->request->getGet('date_to') ?: date('Y-m-t'),
            'month'     => $this->request->getGet('month') ?: date('m'),
            'year'      => $this->request->getGet('year') ?: date('Y'),
        ];

        // Guard salary/payroll exports
        if (str_contains($reportKey, 'payroll') || str_contains($reportKey, 'salary') || str_contains($reportKey, 'statutory')) {
            if (! $this->canSalaryView()) {
                return $this->response->setStatusCode(403)->setBody('Forbidden: missing hr.salary_view permission.');
            }
        }

        $title = HrmReportService::REPORTS[$reportKey] ?? 'HR Report';
        $data  = $this->reports->generateReport($this->tenantId(), $reportKey, $filters);
        $file  = $this->reports->exportReport($title, $data['columns'], $data['rows'], $format);

        return $this->response
            ->setHeader('Content-Type', $file['mime'])
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file['filename'] . '"')
            ->setBody($file['content']);
    }

    public function settings(): string
    {
        $db = Database::connect();
        $tid = $this->tenantId();
        $rows = $db->table('hr_settings')->where('tenant_id', $tid)->get()->getResultArray();
        $batches = $db->table('hr_import_batches')->where('tenant_id', $tid)->orderBy('id', 'DESC')->limit(15)->get()->getResultArray();

        return view('hrm/settings/index', array_merge($this->sharedLookups(), [
            'title'       => 'HR Settings & Bulk Import',
            'breadcrumbs' => [['label' => 'All Settings'], ['label' => 'HR Settings']],
            'settingsMap' => array_column($rows, 'setting_value', 'setting_key'),
            'batches'     => $batches,
        ]));
    }

    public function saveSettings(): ResponseInterface
    {
        $payload = $this->getPayload();
        $db = Database::connect();
        $tid = $this->tenantId();
        $now = date('Y-m-d H:i:s');

        foreach ((array) ($payload['settings'] ?? $payload) as $k => $v) {
            if (is_array($v)) continue;
            $ex = $db->table('hr_settings')->where('tenant_id', $tid)->where('setting_key', (string) $k)->get()->getRowArray();
            if ($ex) {
                $db->table('hr_settings')->where('id', (int) $ex['id'])->update(['setting_value' => (string) $v, 'updated_by' => $this->userId(), 'updated_at' => $now]);
            } else {
                $db->table('hr_settings')->insert(['tenant_id' => $tid, 'setting_key' => (string) $k, 'setting_value' => (string) $v, 'updated_by' => $this->userId(), 'updated_at' => $now]);
            }
        }
        return crm_json_success('HR settings saved.');
    }

    public function importPreview(): ResponseInterface
    {
        $file = $this->request->getFile('file');
        $type = (string) ($this->request->getPost('import_type') ?: 'employees');
        if (! $file || ! $file->isValid()) {
            return crm_json_error('Select a valid CSV, XLS, or XLSX file.', [], 422);
        }
        $ext = strtolower($file->getClientExtension());
        if (! in_array($ext, ['csv', 'xls', 'xlsx'], true)) {
            return crm_json_error('Unsupported file format.', [], 422);
        }
        $dir = WRITEPATH . 'uploads/hr/imports';
        if (! is_dir($dir)) mkdir($dir, 0775, true);
        $token = $file->getRandomName();
        $file->move($dir, $token);

        $res = $this->importer->parsePreview($dir . DIRECTORY_SEPARATOR . $token, $type);
        if (! $res['ok']) return crm_json_error($res['message'], [], 422);
        $res['token'] = $token;
        $res['original_name'] = $file->getClientName();
        return crm_json_success('File analyzed', $res);
    }

    public function importConfirm(): ResponseInterface
    {
        $payload = $this->getPayload();
        $token = basename((string) ($payload['token'] ?? ''));
        $path = WRITEPATH . 'uploads/hr/imports' . DIRECTORY_SEPARATOR . $token;
        if ($token === '' || ! is_file($path)) {
            return crm_json_error('Upload session expired.', [], 422);
        }
        $res = $this->importer->executeImport(
            $this->tenantId(),
            $path,
            (string) ($payload['import_type'] ?? 'employees'),
            (array) ($payload['column_map'] ?? []),
            (string) ($payload['mode'] ?? 'create'),
            $this->userId(),
            (string) ($payload['original_name'] ?? 'import.xlsx')
        );
        @unlink($path);
        return crm_json_success("Import complete: {$res['inserted']} created, {$res['updated']} updated, {$res['failed']} failed.", $res);
    }
}
