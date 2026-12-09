<?php

declare(strict_types=1);

namespace App\Services\SmartImport;

use App\Models\ImportColumnModel;
use App\Models\ImportSessionModel;
use App\Models\ImportStagingRowModel;
use Config\SmartImport;

class ImportValidationService
{
    private SmartImport $config;
    private TransformationService $transformSvc;
    private PhoneNormalizationService $phoneSvc;
    private EmailValidationService $emailSvc;
    private DateNormalizationService $dateSvc;
    private LocationMatchingService $locationSvc;
    private MasterMatchingService $masterSvc;

    public function __construct()
    {
        $this->config       = config(SmartImport::class);
        $this->transformSvc = new TransformationService();
        $this->phoneSvc     = new PhoneNormalizationService();
        $this->emailSvc     = new EmailValidationService();
        $this->dateSvc      = new DateNormalizationService();
        $this->locationSvc  = new LocationMatchingService();
        $this->masterSvc    = new MasterMatchingService();
    }

    /**
     * Validate mapping configuration before processing staging rows.
     *
     * @return list<string>
     */
    public function validateMapping(int $sessionId): array
    {
        $cols          = model(ImportColumnModel::class)->where('import_session_id', $sessionId)->where('is_ignored', 0)->findAll();
        $reg           = $this->config->getFieldRegistry();
        $mappedBySheet = [];
        $mappedGlobal  = [];
        $errors        = [];

        foreach ($cols as $col) {
            $dest  = (string) ($col['destination_field'] ?? '');
            $sheet = (string) ($col['worksheet_name'] ?? 'Sheet1');
            if ($dest === '') {
                continue;
            }
            if (! isset($reg[$dest])) {
                $errors[] = "Destination field '{$dest}' is not in the CRM field registry.";
                continue;
            }
            if (isset($mappedBySheet[$sheet][$dest])) {
                $transforms = json_decode((string) ($col['transformation_config'] ?? '[]'), true) ?: [];
                $hasMerge   = false;
                foreach ($transforms as $t) {
                    if (($t['op'] ?? '') === 'merge_columns') {
                        $hasMerge = true;
                    }
                }
                if (! $hasMerge) {
                    $errors[] = "Multiple source columns in '{$sheet}' mapped to '{$reg[$dest]['label']}' without merge transformation.";
                }
            }
            $mappedBySheet[$sheet][$dest] = true;
            $mappedGlobal[$dest]          = true;
        }

        foreach ($reg as $key => $def) {
            if (! empty($def['required']) && ! isset($mappedGlobal[$key])) {
                $hasDefault = false;
                foreach ($cols as $c) {
                    if ($c['destination_field'] === $key && trim((string) ($c['default_value'] ?? '')) !== '') {
                        $hasDefault = true;
                    }
                }
                if (! $hasDefault) {
                    $errors[] = "Required CRM field '{$def['label']}' is not mapped.";
                }
            }
        }

        return $errors;
    }

    /**
     * Validate and normalize all staging rows for an import session.
     *
     * @return array<string, mixed>
     */
    public function validateSession(int $sessionId): array
    {
        $sessionModel = model(ImportSessionModel::class);
        $session      = $sessionModel->find($sessionId);
        if ($session === null) {
            throw new \RuntimeException('Import session not found.');
        }

        $columns      = model(ImportColumnModel::class)->where('import_session_id', $sessionId)->findAll();
        $colsBySheet  = [];
        foreach ($columns as $c) {
            $colsBySheet[$c['worksheet_name']][] = $c;
        }

        $wsMeta        = json_decode((string) ($session['worksheet_metadata'] ?? '{}'), true) ?: [];
        $excelDateBase = (int) ($wsMeta['excel_date_base'] ?? 1900);
        $dateHint      = $session['date_format_hint'] ?: null;
        $importMode    = (string) ($session['import_mode'] ?: 'insert_only');
        $matchingKey   = (string) ($session['matching_key'] ?: 'phone_number');
        $dupStrategy   = (string) ($session['duplicate_strategy'] ?: 'skip');

        $dupSvc     = new DuplicateDetectionService();
        $stagingMdl = model(ImportStagingRowModel::class);
        $seenInFile = [];

        $counts = [
            'total'     => 0,
            'valid'     => 0,
            'warning'   => 0,
            'invalid'   => 0,
            'duplicate' => 0,
        ];

        $offset    = 0;
        $batchSize = 250;

        while (true) {
            $rows = $stagingMdl->where('import_session_id', $sessionId)
                ->orderBy('id', 'ASC')
                ->findAll($batchSize, $offset);

            if ($rows === []) {
                break;
            }

            foreach ($rows as $row) {
                $counts['total']++;
                $rawData   = json_decode((string) $row['raw_data'], true) ?: [];
                $sheetCols = $colsBySheet[$row['worksheet_name']] ?? reset($colsBySheet) ?: [];

                $mappedData = json_decode((string) ($row['mapped_data'] ?? '{}'), true) ?: [];
                // Build mapped data from columns unless row was manually edited in Resolution Center
                if (($row['processing_status'] ?? '') !== 'edited' || $mappedData === []) {
                    $mappedData = [];
                    foreach ($sheetCols as $col) {
                        if ((int) $col['is_ignored'] === 1 || empty($col['destination_field'])) {
                            continue;
                        }
                        $dest       = (string) $col['destination_field'];
                        $srcVal     = $rawData[$col['source_header']] ?? '';
                        $transforms = json_decode((string) ($col['transformation_config'] ?? '[]'), true) ?: [];
                        $val        = $this->transformSvc->applySequence($srcVal, $transforms, $rawData);
                        if ($val === '' && ! empty($col['default_value'])) {
                            $val = (string) $col['default_value'];
                        }
                        if (isset($mappedData[$dest]) && $mappedData[$dest] !== '' && $val !== '') {
                            $mappedData[$dest] .= ' ' . $val;
                        } else {
                            $mappedData[$dest] = $val;
                        }
                    }
                }

                $result = $this->validateSingleMappedRow($mappedData, $dateHint, $excelDateBase, $dupSvc, $seenInFile, $matchingKey, $dupStrategy, $importMode);

                $stagingMdl->update($row['id'], [
                    'mapped_data'        => json_encode($mappedData, JSON_UNESCAPED_UNICODE),
                    'normalized_data'    => json_encode($result['normalized'], JSON_UNESCAPED_UNICODE),
                    'validation_status'  => $result['status'],
                    'validation_errors'  => json_encode($result['errors'], JSON_UNESCAPED_UNICODE),
                    'warnings'           => json_encode($result['warnings'], JSON_UNESCAPED_UNICODE),
                    'duplicate_status'   => $result['dup']['duplicate_status'],
                    'duplicate_score'    => $result['dup']['duplicate_score'],
                    'matched_record_id'  => $result['dup']['matched_record_id'],
                    'matched_fields'     => json_encode($result['dup']['matched_fields']),
                    'conflicting_fields' => json_encode($result['dup']['conflicting_fields']),
                    'selected_action'    => $row['selected_action'] === 'exclude' ? 'exclude' : $result['dup']['suggested_action'],
                ]);

                if ($result['status'] === 'invalid') {
                    $counts['invalid']++;
                } elseif ($result['status'] === 'warning') {
                    $counts['warning']++;
                    $counts['valid']++;
                } else {
                    $counts['valid']++;
                }
                if ($result['dup']['duplicate_status'] !== 'new') {
                    $counts['duplicate']++;
                }
            }

            $offset += $batchSize;
        }

        $sessionModel->update($sessionId, [
            'status'         => 'validated',
            'total_rows'     => $counts['total'],
            'valid_rows'     => $counts['valid'],
            'warning_rows'   => $counts['warning'],
            'invalid_rows'   => $counts['invalid'],
            'duplicate_rows' => $counts['duplicate'],
        ]);

        return $counts;
    }

    /**
     * Validate a single mapped row dictionary.
     *
     * @return array{status: string, normalized: array<string, mixed>, errors: list<string>, warnings: list<string>, dup: array<string, mixed>}
     */
    public function validateSingleMappedRow(
        array $mapped,
        ?string $dateHint,
        int $excelDateBase,
        DuplicateDetectionService $dupSvc,
        array &$seenInFile,
        string $matchingKey,
        string $dupStrategy,
        string $importMode
    ): array {
        $errors   = [];
        $warnings = [];
        $norm     = [];

        $company = trim((string) ($mapped['company_name'] ?? ''));
        if ($company === '') {
            $errors[] = 'Company Name is required.';
        } elseif (mb_strlen($company, 'UTF-8') > 180) {
            $errors[] = 'Company Name exceeds 180 characters.';
        }
        $norm['company_name'] = $company;

        // Phone normalization (libphonenumber)
        $phoneRaw = trim((string) ($mapped['phone_number'] ?? ''));
        if ($phoneRaw === '') {
            $errors[]             = 'Phone Number is required.';
            $norm['phone_number'] = '';
        } else {
            $pRes = $this->phoneSvc->normalize($phoneRaw);
            $warnings = array_merge($warnings, $pRes['warnings']);
            if (! $pRes['valid']) {
                $errors = array_merge($errors, $pRes['errors']);
                $norm['phone_number'] = $phoneRaw;
            } else {
                $norm['phone_number'] = $pRes['canonical'];
            }
        }

        // Contact Person
        $contact = trim((string) ($mapped['contact_person'] ?? ''));
        if (mb_strlen($contact, 'UTF-8') > 120) {
            $errors[] = 'Contact Person exceeds 120 characters.';
        }
        $norm['contact_person'] = $contact !== '' ? $contact : null;

        // Email
        $emailRaw = trim((string) ($mapped['email'] ?? ''));
        $eRes     = $this->emailSvc->validate($emailRaw);
        $warnings = array_merge($warnings, $eRes['warnings']);
        if (! $eRes['valid']) {
            $errors = array_merge($errors, $eRes['errors']);
        }
        $norm['email'] = $eRes['normalized'];

        // State & District
        $locRes   = $this->locationSvc->resolve($mapped['state_id'] ?? null, $mapped['district_id'] ?? null);
        $warnings = array_merge($warnings, $locRes['warnings']);
        $errors   = array_merge($errors, $locRes['errors']);
        $norm['state_id']      = $locRes['state_id'];
        $norm['state_name']    = $locRes['state_name'];
        $norm['district_id']   = $locRes['district_id'];
        $norm['district_name'] = $locRes['district_name'];

        // Lead Type (required)
        $ltRaw = trim((string) ($mapped['lead_type_id'] ?? ''));
        if ($ltRaw === '') {
            $errors[]             = 'Lead Type is required.';
            $norm['lead_type_id'] = null;
        } else {
            $ltRes = $this->masterSvc->matchMaster('lead_types', $ltRaw);
            if (! $ltRes['matched']) {
                $errors[] = $ltRes['error'] ?? 'Invalid Lead Type.';
            }
            $norm['lead_type_id']   = $ltRes['id'];
            $norm['lead_type_name'] = $ltRes['label'];
        }

        // Meeting Type
        $mtRaw = trim((string) ($mapped['meeting_type'] ?? ''));
        if ($mtRaw !== '') {
            $mtRes = $this->masterSvc->matchMaster('meeting_type', $mtRaw);
            if (! $mtRes['matched']) {
                $errors[] = $mtRes['error'] ?? 'Invalid Meeting Type.';
            }
            $norm['meeting_type'] = $mtRes['label'] ?? 'Online';
        } else {
            $norm['meeting_type'] = 'Online';
        }

        // Volume
        $volRaw = trim((string) ($mapped['volume_id'] ?? ''));
        if ($volRaw !== '') {
            $volRes = $this->masterSvc->matchMaster('volumes', $volRaw);
            if (! $volRes['matched']) {
                $errors[] = $volRes['error'] ?? 'Invalid Volume.';
            }
            $norm['volume_id']   = $volRes['id'];
            $norm['volume_name'] = $volRes['label'];
        } else {
            $norm['volume_id'] = null;
        }

        // Product
        $prodRaw = trim((string) ($mapped['product_id'] ?? ''));
        if ($prodRaw !== '') {
            $prodRes = $this->masterSvc->matchMaster('products', $prodRaw);
            if (! $prodRes['matched']) {
                $errors[] = $prodRes['error'] ?? 'Invalid Product.';
            }
            $norm['product_id']   = $prodRes['id'];
            $norm['product_name'] = $prodRes['label'];
        } else {
            $norm['product_id'] = null;
        }

        // Assigned User
        $usrRaw = trim((string) ($mapped['assigned_user_id'] ?? ''));
        if ($usrRaw !== '') {
            $usrRes = $this->masterSvc->matchMaster('users', $usrRaw);
            if (! $usrRes['matched']) {
                $errors[] = $usrRes['error'] ?? 'Invalid Assigned User.';
            }
            $norm['assigned_user_id'] = $usrRes['id'];
        } else {
            $norm['assigned_user_id'] = null;
        }

        // Follow-up Date & Time & Status
        $fuDateRaw = trim((string) ($mapped['follow_up_date'] ?? ''));
        if ($fuDateRaw !== '') {
            $dRes = $this->dateSvc->normalizeDate($fuDateRaw, $dateHint, $excelDateBase);
            $warnings = array_merge($warnings, $dRes['warnings']);
            $errors   = array_merge($errors, $dRes['errors']);
            if ($dRes['ambiguous']) {
                $errors[] = "Ambiguous follow-up date '{$fuDateRaw}'. Confirm source date format before importing.";
            }
            $norm['follow_up_date'] = $dRes['normalized'];
        }

        $fuTimeRaw = trim((string) ($mapped['follow_up_time'] ?? ''));
        if ($fuTimeRaw !== '') {
            $tRes = $this->dateSvc->normalizeTime($fuTimeRaw);
            $errors = array_merge($errors, $tRes['errors']);
            $norm['follow_up_time'] = $tRes['normalized'];
        }

        $fuStatRaw = trim((string) ($mapped['follow_up_status'] ?? ''));
        if ($fuStatRaw !== '') {
            $fsRes = $this->masterSvc->matchMaster('follow_up_status', $fuStatRaw);
            if (! $fsRes['matched']) {
                $errors[] = $fsRes['error'] ?? 'Invalid Follow-up Status.';
            }
            $norm['follow_up_status'] = $fsRes['label'] ?? 'Pending';
        }

        $notes = trim((string) ($mapped['notes'] ?? ''));
        if (mb_strlen($notes, 'UTF-8') > 5000) {
            $errors[] = 'Notes exceed 5000 characters.';
        }
        $norm['notes'] = $notes !== '' ? $notes : null;

        // Duplicate detection
        $dup = $dupSvc->detect($norm, $seenInFile, $matchingKey, $dupStrategy);
        if ($dup['duplicate_status'] === 'conflict') {
            $warnings[] = 'Multiple CRM records match this key; manual review required.';
        } elseif ($importMode === 'update_existing' && $dup['duplicate_status'] === 'new') {
            $warnings[] = 'No matching existing CRM record found for Update Existing mode.';
        }

        $status = $errors !== [] ? 'invalid' : ($warnings !== [] ? 'warning' : 'valid');

        return [
            'status'     => $status,
            'normalized' => $norm,
            'errors'     => array_values(array_unique($errors)),
            'warnings'   => array_values(array_unique($warnings)),
            'dup'        => $dup,
        ];
    }
}
