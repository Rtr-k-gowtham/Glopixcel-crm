<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ImportHistoryModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

class ImportService
{
    private BaseConnection $db;
    private LeadService $leadService;
    private ActivityLogService $activityLog;

    public const TEMPLATE_HEADERS = [
        'Company Name',
        'Phone Number',
        'Contact Person',
        'Email ID',
        'State',
        'District',
        'Lead Type',
        'Meeting Type',
        'Volume',
        'Product',
        'Notes',
    ];

    public function __construct()
    {
        $this->db          = db_connect();
        $this->leadService = new LeadService();
        $this->activityLog = new ActivityLogService();
    }

    /**
     * Validate uploaded Excel/CSV file and return preview summary + batch token.
     *
     * @return array<string, mixed>
     */
    public function validateUpload(UploadedFile $file, int $userId): array
    {
        if (! $file->isValid()) {
            throw new RuntimeException('Uploaded file is invalid: ' . $file->getErrorString());
        }

        if ($file->getSize() > 5 * 1024 * 1024) {
            throw new RuntimeException('File exceeds maximum allowed size of 5 MB.');
        }

        $ext = strtolower($file->getClientExtension());
        if (! in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            throw new RuntimeException('Only .xlsx, .xls, and .csv files are permitted.');
        }

        $importDir = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'imports';
        if (! is_dir($importDir)) {
            mkdir($importDir, 0775, true);
        }

        $batchToken = bin2hex(random_bytes(16));
        $newName    = $batchToken . '.' . $ext;
        $file->move($importDir, $newName);
        $fullPath = $importDir . DIRECTORY_SEPARATOR . $newName;

        $spreadsheet = IOFactory::load($fullPath);
        $sheetRows   = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);

        if (count($sheetRows) < 2) {
            @unlink($fullPath);
            throw new RuntimeException('The uploaded file contains no data rows.');
        }

        // Load lookup maps (case-insensitive)
        $leadTypes = [];
        foreach ($this->db->table('lead_types')->where('is_active', 1)->get()->getResultArray() as $r) {
            $leadTypes[strtolower(trim($r['name']))] = (int) $r['id'];
        }
        $volumes = [];
        foreach ($this->db->table('volumes')->where('is_active', 1)->get()->getResultArray() as $r) {
            $volumes[strtolower(trim($r['name']))] = (int) $r['id'];
        }
        $products = [];
        foreach ($this->db->table('products')->where('is_active', 1)->get()->getResultArray() as $r) {
            $products[strtolower(trim($r['name']))]         = (int) $r['id'];
            $products[strtolower(trim($r['product_code']))] = (int) $r['id'];
        }
        $states = [];
        foreach ($this->db->table('states')->where('is_active', 1)->get()->getResultArray() as $r) {
            $states[strtolower(trim($r['name']))] = (int) $r['id'];
        }
        $districtsByState = [];
        foreach ($this->db->table('districts')->where('is_active', 1)->get()->getResultArray() as $r) {
            $sid = (int) $r['state_id'];
            $districtsByState[$sid][strtolower(trim($r['name']))] = (int) $r['id'];
        }

        $existingPhones = [];
        foreach ($this->db->table('leads')->select('phone_number')->where('deleted_at', null)->get()->getResultArray() as $r) {
            $norm = $this->normalizePhone((string) $r['phone_number']);
            if ($norm !== '') {
                $existingPhones[$norm] = true;
            }
        }

        $seenInFile   = [];
        $previewRows  = [];
        $validPayload = [];
        $errorRows    = [];

        $totalRows     = 0;
        $validCount    = 0;
        $invalidCount  = 0;
        $duplicateCount = 0;

        // Skip header row (index 0)
        for ($i = 1; $i < count($sheetRows); $i++) {
            $raw = $sheetRows[$i];
            $nonEmpty = array_filter($raw, static fn ($v) => trim((string) $v) !== '');
            if ($nonEmpty === []) {
                continue;
            }

            $totalRows++;
            $rowNumber     = $i + 1;
            $companyName   = trim((string) ($raw[0] ?? ''));
            $phone         = trim((string) ($raw[1] ?? ''));
            $contactPerson = trim((string) ($raw[2] ?? ''));
            $email         = trim((string) ($raw[3] ?? ''));
            $stateName     = trim((string) ($raw[4] ?? ''));
            $districtName  = trim((string) ($raw[5] ?? ''));
            $leadTypeName  = trim((string) ($raw[6] ?? ''));
            $meetingType   = trim((string) ($raw[7] ?? 'Online')) ?: 'Online';
            $volumeName    = trim((string) ($raw[8] ?? ''));
            $productName   = trim((string) ($raw[9] ?? ''));
            $notes         = trim((string) ($raw[10] ?? ''));

            $rowErrors = [];
            $isDuplicate = false;

            if ($companyName === '') {
                $rowErrors[] = 'Company Name is required';
            }

            $normPhone = $this->normalizePhone($phone);
            if ($phone !== '') {
                if (strlen($normPhone) >= 10 && strlen($normPhone) <= 15) {
                    if (isset($existingPhones[$normPhone]) || isset($seenInFile[$normPhone])) {
                        $isDuplicate = true;
                    }
                    $seenInFile[$normPhone] = true;
                }
            }

            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $rowErrors[] = 'Invalid Email address';
            }

            $stateId    = null;
            $districtId = null;
            if ($stateName !== '') {
                $stateId = $states[strtolower($stateName)] ?? null;
                if ($stateId === null) {
                    $rowErrors[] = "Unknown State '{$stateName}'";
                } elseif ($districtName !== '') {
                    $districtId = $districtsByState[$stateId][strtolower($districtName)] ?? null;
                    if ($districtId === null) {
                        $rowErrors[] = "District '{$districtName}' does not match State '{$stateName}'";
                    }
                }
            } elseif ($districtName !== '') {
                $rowErrors[] = 'State is required when District is provided';
            }

            $leadTypeId = $leadTypes[strtolower($leadTypeName)] ?? null;
            if ($leadTypeId === null) {
                $rowErrors[] = $leadTypeName === '' ? 'Lead Type is required' : "Invalid/Inactive Lead Type '{$leadTypeName}'";
            }

            $meetingLower = strtolower($meetingType);
            if (in_array($meetingLower, ['in-person', 'in person', 'inperson', 'visit', 'offline'], true)) {
                $meetingNorm = 'Offline';
            } elseif ($meetingLower === 'online') {
                $meetingNorm = 'Online';
            } else {
                $meetingNorm = $meetingType;
            }

            $volumeId = null;
            if ($volumeName !== '') {
                $volumeId = $volumes[strtolower($volumeName)] ?? null;
                if ($volumeId === null) {
                    $rowErrors[] = "Invalid/Inactive Volume '{$volumeName}'";
                }
            }

            $productId = null;
            if ($productName !== '') {
                $productId = $products[strtolower($productName)] ?? null;
                if ($productId === null) {
                    $rowErrors[] = "Invalid/Inactive Product '{$productName}'";
                }
            }

            $status = 'valid';
            if ($rowErrors !== []) {
                $status = 'invalid';
                $invalidCount++;
                $errorRows[] = [$rowNumber, $companyName, $phone, implode('; ', $rowErrors)];
            } elseif ($isDuplicate) {
                $status = 'duplicate';
                $duplicateCount++;
                $errorRows[] = [$rowNumber, $companyName, $phone, 'Duplicate phone number already exists'];
            } else {
                $validCount++;
                $validPayload[] = [
                    'company_name'   => $companyName,
                    'phone_number'   => $phone,
                    'contact_person' => $contactPerson,
                    'email'          => $email,
                    'state_id'       => $stateId,
                    'district_id'    => $districtId,
                    'lead_type_id'   => $leadTypeId,
                    'meeting_type'   => $meetingNorm,
                    'volume_id'      => $volumeId,
                    'product_id'     => $productId,
                    'notes'          => $notes,
                ];
            }

            if (count($previewRows) < 200) {
                $previewRows[] = [
                    'row_number'     => $rowNumber,
                    'company_name'   => $companyName,
                    'phone_number'   => $phone,
                    'contact_person' => $contactPerson,
                    'email'          => $email,
                    'state'          => $stateName,
                    'district'       => $districtName,
                    'lead_type'      => $leadTypeName,
                    'volume'         => $volumeName,
                    'product'        => $productName,
                    'status'         => $status,
                    'errors'         => $rowErrors !== [] ? $rowErrors : ($isDuplicate ? ['Duplicate phone number'] : []),
                ];
            }
        }

        // Persist valid payload to private storage
        file_put_contents(
            $importDir . DIRECTORY_SEPARATOR . $batchToken . '.json',
            json_encode($validPayload, JSON_UNESCAPED_UNICODE)
        );

        // Save downloadable error report CSV if any invalid/duplicate rows exist
        $errorReportRel = null;
        if ($errorRows !== []) {
            $errorReportRel = $batchToken . '_errors.csv';
            $fp             = fopen($importDir . DIRECTORY_SEPARATOR . $errorReportRel, 'wb');
            if ($fp !== false) {
                fputcsv($fp, ['Row #', 'Company Name', 'Phone Number', 'Validation Issues']);
                foreach ($errorRows as $er) {
                    fputcsv($fp, array_map('crm_safe_cell', $er));
                }
                fclose($fp);
            }
        }

        model(ImportHistoryModel::class)->insert([
            'batch_token'       => $batchToken,
            'file_name'         => $file->getClientName(),
            'stored_path'       => $newName,
            'error_report_path' => $errorReportRel,
            'total_rows'        => $totalRows,
            'valid_rows'        => $validCount,
            'invalid_rows'      => $invalidCount,
            'duplicate_rows'    => $duplicateCount,
            'imported_rows'     => 0,
            'status'            => 'validated',
            'uploaded_by'       => $userId,
        ]);

        return [
            'batch_token'     => $batchToken,
            'file_name'       => $file->getClientName(),
            'total_rows'      => $totalRows,
            'valid_rows'      => $validCount,
            'invalid_rows'    => $invalidCount,
            'duplicate_rows'  => $duplicateCount,
            'has_error_report' => $errorReportRel !== null,
            'preview'         => $previewRows,
        ];
    }

    /**
     * Confirm import of validated rows inside a single DB transaction.
     *
     * @return array<string, mixed>
     */
    public function confirmImport(string $batchToken, int $userId): array
    {
        $historyModel = model(ImportHistoryModel::class);
        $record       = $historyModel->where('batch_token', $batchToken)->first();

        if ($record === null) {
            throw new RuntimeException('Import batch not found or expired.');
        }
        if ($record['status'] === 'completed') {
            throw new RuntimeException('This import batch has already been imported.');
        }

        $jsonPath = WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'imports' . DIRECTORY_SEPARATOR . $batchToken . '.json';
        if (! is_file($jsonPath)) {
            throw new RuntimeException('Validated batch payload missing. Please upload the file again.');
        }

        $rows = json_decode((string) file_get_contents($jsonPath), true);
        if (! is_array($rows) || $rows === []) {
            throw new RuntimeException('No valid rows available to import.');
        }

        $this->db->transBegin();
        try {
            $imported = 0;
            foreach ($rows as $row) {
                $this->leadService->createLead($row, $userId);
                $imported++;
            }

            $historyModel->update($record['id'], [
                'imported_rows' => $imported,
                'status'        => 'completed',
            ]);

            $this->activityLog->log(
                'import',
                'completed',
                "Imported {$imported} lead(s) from {$record['file_name']}",
                null,
                $userId
            );

            $this->db->transCommit();
            @unlink($jsonPath);

            return [
                'imported_rows' => $imported,
                'file_name'     => $record['file_name'],
            ];
        } catch (\Throwable $e) {
            $this->db->transRollback();
            $historyModel->update($record['id'], ['status' => 'failed']);
            throw $e;
        }
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) > 10 && str_starts_with($digits, '91')) {
            return substr($digits, -10);
        }

        return $digits;
    }
}
