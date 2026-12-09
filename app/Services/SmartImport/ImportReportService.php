<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\ImportSessionModel;
use App\Models\ImportStagingRowModel;
use App\Services\ExportService;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;

class ImportReportService
{
    public function exportReport(int $sessionId, string $reportKind = 'all', string $format = 'xlsx'): ResponseInterface
    {
        $session = model(ImportSessionModel::class)->find($sessionId);
        if ($session === null) {
            throw new RuntimeException('Import session not found.');
        }

        $builder = model(ImportStagingRowModel::class)->where('import_session_id', $sessionId);
        if ($reportKind === 'errors') {
            $builder->groupStart()
                ->where('validation_status', 'invalid')
                ->orWhere('processing_status', 'failed')
                ->groupEnd();
        } elseif ($reportKind === 'success') {
            $builder->where('processing_status', 'completed');
        } elseif ($reportKind === 'cleaned') {
            $builder->whereIn('validation_status', ['valid', 'warning']);
        }

        $rows = $builder->orderBy('source_row_number', 'ASC')->findAll();

        $headers = [
            'Worksheet', 'Source Row #', 'Company Name', 'Phone Number',
            'Contact Person', 'Email ID', 'State', 'District',
            'Lead Type', 'Meeting Type', 'Volume', 'Product',
            'Validation Status', 'Duplicate Status', 'Action', 'Processing Status', 'Issues / Warnings',
        ];

        $outRows = [];
        foreach ($rows as $r) {
            $norm   = json_decode((string) ($r['normalized_data'] ?? '{}'), true) ?: [];
            $mapped = json_decode((string) ($r['mapped_data'] ?? '{}'), true) ?: [];
            $errs   = json_decode((string) ($r['validation_errors'] ?? '[]'), true) ?: [];
            $warns  = json_decode((string) ($r['warnings'] ?? '[]'), true) ?: [];

            $outRows[] = [
                $r['worksheet_name'],
                $r['source_row_number'],
                $norm['company_name'] ?? ($mapped['company_name'] ?? ''),
                $norm['phone_number'] ?? ($mapped['phone_number'] ?? ''),
                $norm['contact_person'] ?? ($mapped['contact_person'] ?? ''),
                $norm['email'] ?? ($mapped['email'] ?? ''),
                $norm['state_name'] ?? ($mapped['state_id'] ?? ''),
                $norm['district_name'] ?? ($mapped['district_id'] ?? ''),
                $norm['lead_type_name'] ?? ($mapped['lead_type_id'] ?? ''),
                $norm['meeting_type'] ?? ($mapped['meeting_type'] ?? ''),
                $norm['volume_name'] ?? ($mapped['volume_id'] ?? ''),
                $norm['product_name'] ?? ($mapped['product_id'] ?? ''),
                $r['validation_status'],
                $r['duplicate_status'],
                $r['selected_action'],
                $r['processing_status'],
                implode('; ', array_merge($errs, $warns)),
            ];
        }

        $title = "Smart Import {$session['import_code']} ({$reportKind})";
        $base  = strtolower($session['import_code']) . '_' . $reportKind;

        return (new ExportService())->streamSpreadsheet(
            $title,
            $headers,
            $outRows,
            $format === 'csv' ? 'csv' : 'xlsx',
            $base
        );
    }
}
