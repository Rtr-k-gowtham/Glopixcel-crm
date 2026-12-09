<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\HTTP\ResponseInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExportService
{
    /**
     * Stream Excel (.xlsx) or CSV (.csv) file with formula-injection neutralization.
     */
    public function streamSpreadsheet(string $title, array $headers, array $rows, string $format = 'xlsx', string $filenameBase = 'export'): ResponseInterface
    {
        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr(preg_replace('/[^A-Za-z0-9 _-]/', '', $title) ?: 'Report', 0, 31));

        // Headers
        foreach ($headers as $colIndex => $headerText) {
            $cellCoord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex + 1) . '1';
            $sheet->setCellValue($cellCoord, crm_safe_cell($headerText));
        }

        $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(max(1, count($headers)));
        if ($format === 'xlsx') {
            $sheet->getStyle("A1:{$lastColLetter}1")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '9224CC']],
            ]);
        }

        // Data rows
        $rowNum = 2;
        foreach ($rows as $row) {
            $colIndex = 1;
            foreach ($row as $value) {
                $cellCoord = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIndex) . $rowNum;
                $sheet->setCellValue($cellCoord, crm_safe_cell($value));
                $colIndex++;
            }
            $rowNum++;
        }

        if ($format === 'xlsx') {
            for ($c = 1; $c <= count($headers); $c++) {
                $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
            }
        }

        $ext      = $format === 'csv' ? 'csv' : 'xlsx';
        $filename = $filenameBase . '_' . date('Ymd_His') . '.' . $ext;
        $tmpFile  = tempnam(sys_get_temp_dir(), 'glx_exp_');

        if ($format === 'csv') {
            $writer = new Csv($spreadsheet);
            $writer->setUseBOM(true);
        } else {
            $writer = new Xlsx($spreadsheet);
        }
        $writer->save($tmpFile);
        $content = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        $mime = $format === 'csv'
            ? 'text/csv; charset=UTF-8'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return service('response')
            ->setHeader('Content-Type', $mime)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody($content);
    }

    /**
     * Render HTML view into PDF using Dompdf.
     */
    public function streamPdf(string $title, array $headers, array $rows, array $meta = [], string $filenameBase = 'report'): ResponseInterface
    {
        $logoPath   = FCPATH . 'assets/images/glopixcel-logo-wordmark.png';
        $logoBase64 = (extension_loaded('gd') && is_file($logoPath))
            ? 'data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))
            : null;

        $html = view('reports/pdf_template', [
            'title'      => $title,
            'headers'    => $headers,
            'rows'       => $rows,
            'meta'       => $meta,
            'logoBase64' => $logoBase64,
            'generated'  => date('d M Y, h:i A'),
        ]);

        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', count($headers) > 7 ? 'landscape' : 'portrait');
        $dompdf->render();

        $filename = $filenameBase . '_' . date('Ymd_His') . '.pdf';

        return service('response')
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setBody($dompdf->output());
    }
}
