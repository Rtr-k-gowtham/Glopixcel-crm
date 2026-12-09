<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\ExportService;
use App\Services\ImportService;
use CodeIgniter\HTTP\ResponseInterface;

class BulkUpload extends BaseController
{
    public function index(): string
    {
        $history = db_connect()->table('import_history ih')
            ->select('ih.*, u.full_name AS uploaded_by_name')
            ->join('users u', 'u.id = ih.uploaded_by', 'left')
            ->orderBy('ih.id', 'DESC')
            ->limit(25)
            ->get()
            ->getResultArray();

        return view('bulk_upload/index', [
            'title'       => 'Bulk Upload',
            'breadcrumbs' => [['label' => 'Bulk Upload']],
            'history'     => $history,
        ]);
    }

    public function downloadTemplate(string $format = 'xlsx'): ResponseInterface
    {
        $sampleRows = [
            [
                'Horizon Tech Industries',
                '9840011223',
                'Suresh Nair',
                'suresh@horizontech.example',
                'Tamil Nadu',
                'Chennai',
                'Hot',
                'Online',
                'Large',
                'Glopixcel Enterprise CRM',
                'Interested in 120 user licenses',
            ],
        ];

        return (new ExportService())->streamSpreadsheet(
            'Lead Import Template',
            ImportService::TEMPLATE_HEADERS,
            $sampleRows,
            $format === 'csv' ? 'csv' : 'xlsx',
            'glopixcel_lead_import_template'
        );
    }

    public function validateApi(): ResponseInterface
    {
        $file = $this->request->getFile('file');
        if ($file === null) {
            return crm_json_error('Please select a CSV or Excel file to upload.', ['file' => 'File is required.'], 422);
        }

        try {
            $result = (new ImportService())->validateUpload($file, (int) auth('session')->id());

            return crm_json_success('File validated successfully.', $result);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function confirmApi(): ResponseInterface
    {
        $json       = $this->request->getJSON(true);
        $batchToken = (string) ($json['batch_token'] ?? $this->request->getPost('batch_token') ?? '');

        if ($batchToken === '') {
            return crm_json_error('Missing batch token.', [], 422);
        }

        try {
            $res = (new ImportService())->confirmImport($batchToken, (int) auth('session')->id());

            return crm_json_success("Successfully imported {$res['imported_rows']} lead(s).", $res);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function downloadErrorReport(string $batchToken): ResponseInterface
    {
        $cleanToken = preg_replace('/[^a-f0-9]/i', '', $batchToken) ?? '';
        $filePath   = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'imports' . DIRECTORY_SEPARATOR . $cleanToken . '_errors.csv';

        if ($cleanToken === '' || ! is_file($filePath)) {
            return $this->response->setStatusCode(404)->setBody('Error report not found.');
        }

        return $this->response->download($filePath, null)->setFileName('import_errors_' . date('Ymd') . '.csv');
    }
}
