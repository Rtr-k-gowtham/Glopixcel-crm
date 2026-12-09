<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\ImportColumnModel;
use App\Models\ImportFieldAliasModel;
use App\Models\ImportJobModel;
use App\Models\ImportMappingProfileModel;
use App\Models\ImportMasterMappingModel;
use App\Models\ImportSessionModel;
use App\Models\ImportStagingRowModel;
use App\Models\LeadModel;
use App\Models\LeadTypeModel;
use App\Models\ProductModel;
use App\Models\StateModel;
use App\Models\UserModel;
use App\Models\VolumeModel;
use App\Services\ActivityLogService;
use App\Services\SmartImport\ColumnMappingService;
use App\Services\SmartImport\DataProfilingService;
use App\Services\SmartImport\DuplicateDetectionService;
use App\Services\SmartImport\HeaderAliasService;
use App\Services\SmartImport\ImportExecutionService;
use App\Services\SmartImport\ImportFileService;
use App\Services\SmartImport\ImportJobService;
use App\Services\SmartImport\ImportReportService;
use App\Services\SmartImport\ImportRollbackService;
use App\Services\SmartImport\ImportStagingService;
use App\Services\SmartImport\ImportValidationService;
use App\Services\SmartImport\LocationMatchingService;
use App\Services\SmartImport\MappingLearningService;
use App\Services\SmartImport\MappingProfileService;
use App\Services\SmartImport\MasterMatchingService;
use App\Services\SmartImport\SpreadsheetAnalyzerService;
use App\Services\SmartImport\TransformationService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\SmartImport as SmartImportConfig;

class SmartImport extends BaseController
{
    public function index(): string
    {
        $cfg     = config(SmartImportConfig::class);
        $user    = crm_current_user();
        $userId  = (int) ($user?->id ?? 0);
        $session = null;

        $resumeId = (int) ($this->request->getGet('session') ?? 0);
        if ($resumeId > 0) {
            $found = model(ImportSessionModel::class)->find($resumeId);
            if ($found !== null && ((int) $found['user_id'] === $userId || ($user?->can('users.manage') ?? false))) {
                $session = $found;
            }
        }

        $recentSessions = model(ImportSessionModel::class)
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->limit(8)
            ->findAll();

        $profiles = model(ImportMappingProfileModel::class)
            ->orderBy('updated_at', 'DESC')
            ->findAll();

        $masterCatalog = (new MasterMatchingService())->getActiveCatalog();

        return view('smart_import/index', [
            'title'          => 'Glopixcel Smart Import',
            'breadcrumbs'    => [['label' => 'Smart Import']],
            'config'         => $cfg,
            'fieldRegistry'  => $cfg->getFieldRegistry(),
            'transforms'     => TransformationService::ALLOWED_OPERATIONS,
            'resumeSession'  => $session,
            'recentSessions' => $recentSessions,
            'profiles'       => $profiles,
            'states'         => model(StateModel::class)->getActiveList(),
            'masterCatalog'  => $masterCatalog,
            'users'          => model(UserModel::class)->getActiveAssignees(),
            'canRollback'    => $user?->can('crm.import_rollback') ?? false,
            'canAliases'     => $user?->can('crm.import_aliases') ?? false,
            'canCreateMaster'=> $user?->can('masters.manage') ?? false,
        ]);
    }

    public function uploadApi(): ResponseInterface
    {
        $file = $this->request->getFile('file');
        if ($file === null) {
            return crm_json_error('Please select a supported spreadsheet or CSV file.', ['file' => 'File is required.'], 422);
        }

        try {
            $session = (new ImportFileService())->handleUpload($file, (int) auth('session')->id());

            return crm_json_success('File uploaded and security-checked.', $session, 201);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function analyzeApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $overrides = $this->getPayload();
        $filePath  = (new ImportFileService())->getSessionFilePath($session);

        try {
            $analyzer = new SpreadsheetAnalyzerService();
            $analysis = $analyzer->analyze($filePath, (string) $session['file_type'], $overrides, (int) auth('session')->id());

            $firstSheet     = $analysis['worksheets'][0] ?? null;
            $selectedSheets = $overrides['selected_sheets'] ?? ($firstSheet ? [$firstSheet['name']] : []);

            model(ImportSessionModel::class)->update($id, [
                'detected_encoding'  => $analysis['encoding'],
                'detected_delimiter' => $analysis['delimiter'],
                'worksheet_metadata' => json_encode($analysis, JSON_UNESCAPED_UNICODE),
                'selected_sheets'    => json_encode($selectedSheets, JSON_UNESCAPED_UNICODE),
                'header_overrides'   => json_encode($overrides, JSON_UNESCAPED_UNICODE),
                'status'             => 'analyzing',
            ]);

            // Stage & profile selected worksheets immediately so mapping UI is ready
            $this->buildColumnsAndStage($id, $analysis, $selectedSheets);

            $headers            = $firstSheet['headers'] ?? [];
            $compatibleProfiles = (new MappingProfileService())->findCompatibleProfiles($headers);

            return crm_json_success('Spreadsheet structure analyzed.', [
                'session'             => model(ImportSessionModel::class)->find($id),
                'analysis'            => $analysis,
                'compatible_profiles' => array_slice($compatibleProfiles, 0, 5),
            ]);
        } catch (\Throwable $e) {
            return crm_json_error('Analysis failed: ' . $e->getMessage(), [], 422);
        }
    }

    public function worksheetsApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $meta = json_decode((string) ($session['worksheet_metadata'] ?? '{}'), true) ?: [];

        return crm_json_success('Worksheets loaded.', [
            'worksheets'      => $meta['worksheets'] ?? [],
            'selected_sheets' => json_decode((string) ($session['selected_sheets'] ?? '[]'), true) ?: [],
        ]);
    }

    public function selectWorksheetsApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $input          = $this->getPayload();
        $selectedSheets = array_values(array_filter((array) ($input['selected_sheets'] ?? [])));
        if ($selectedSheets === []) {
            return crm_json_error('Select at least one worksheet to continue.', [], 422);
        }

        $overrides = (array) ($input['overrides'] ?? []);
        $filePath  = (new ImportFileService())->getSessionFilePath($session);
        $analysis  = (new SpreadsheetAnalyzerService())->analyze($filePath, (string) $session['file_type'], $overrides, (int) auth('session')->id());

        model(ImportSessionModel::class)->update($id, [
            'detected_encoding'  => $analysis['encoding'],
            'detected_delimiter' => $analysis['delimiter'],
            'worksheet_metadata' => json_encode($analysis, JSON_UNESCAPED_UNICODE),
            'selected_sheets'    => json_encode($selectedSheets, JSON_UNESCAPED_UNICODE),
            'header_overrides'   => json_encode($overrides, JSON_UNESCAPED_UNICODE),
            'status'             => 'mapping',
        ]);

        $staged = $this->buildColumnsAndStage($id, $analysis, $selectedSheets);

        return crm_json_success("Staged {$staged} rows from " . count($selectedSheets) . ' worksheet(s).', [
            'staged_rows' => $staged,
            'columns'     => model(ImportColumnModel::class)->where('import_session_id', $id)->orderBy('source_column_index', 'ASC')->findAll(),
        ]);
    }

    public function columnsApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $cols = model(ImportColumnModel::class)
            ->where('import_session_id', $id)
            ->orderBy('worksheet_name', 'ASC')
            ->orderBy('source_column_index', 'ASC')
            ->findAll();

        return crm_json_success('Columns loaded.', $cols);
    }

    public function autoMapApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $meta           = json_decode((string) ($session['worksheet_metadata'] ?? '{}'), true) ?: [];
        $selectedSheets = json_decode((string) ($session['selected_sheets'] ?? '[]'), true) ?: [];
        $this->buildColumnsAndStage($id, $meta, $selectedSheets, false);

        $cols = model(ImportColumnModel::class)->where('import_session_id', $id)->orderBy('source_column_index', 'ASC')->findAll();

        return crm_json_success('Columns automatically mapped.', $cols);
    }

    public function saveMappingApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $input    = $this->getPayload();
        $mappings = (array) ($input['mappings'] ?? []);
        $reg      = config(SmartImportConfig::class)->getFieldRegistry();
        $colMdl   = model(ImportColumnModel::class);
        $learnSvc = new MappingLearningService();
        $actorId  = (int) auth('session')->id();

        foreach ($mappings as $item) {
            $colId = (int) ($item['id'] ?? 0);
            $col   = $colMdl->where('import_session_id', $id)->find($colId);
            if ($col === null) {
                continue;
            }

            $dest = ! empty($item['destination_field']) ? (string) $item['destination_field'] : null;
            if ($dest !== null && ! isset($reg[$dest])) {
                return crm_json_error("Unauthorized destination field '{$dest}'.", [], 422);
            }

            $ignored = ! empty($item['is_ignored']) ? 1 : 0;
            $default = isset($item['default_value']) ? trim((string) $item['default_value']) : ($col['default_value'] ?? null);

            $colMdl->update($colId, [
                'destination_field' => $ignored ? null : $dest,
                'default_value'     => $default !== '' ? $default : null,
                'is_ignored'        => $ignored,
                'mapping_status'    => $ignored ? 'ignored' : ($dest !== null ? 'manual' : 'unmapped'),
                'mapping_reason'    => $ignored ? 'Marked ignored by user.' : ($dest !== null ? 'Confirmed by user mapping.' : 'Unmapped'),
                'matching_score'    => $dest !== null ? 100 : 0,
            ]);

            if (! empty($item['save_alias']) && $dest !== null && ! $ignored) {
                $scope = (! empty($item['alias_scope']) && $item['alias_scope'] === 'global' && (crm_current_user()?->can('crm.import_aliases') ?? false))
                    ? 'global'
                    : 'personal';
                $learnSvc->recordApprovedMapping((string) $col['source_header'], $dest, $actorId, $scope);
            }
        }

        $errors = (new ImportValidationService())->validateMapping($id);
        if ($errors !== []) {
            return crm_json_error(implode(' ', $errors), ['mapping' => implode(' ', $errors)], 422);
        }

        model(ImportSessionModel::class)->update($id, ['status' => 'mapping']);

        return crm_json_success('Column mappings saved.', model(ImportColumnModel::class)->where('import_session_id', $id)->findAll());
    }

    public function transformApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $input      = $this->getPayload();
        $colId      = (int) ($input['column_id'] ?? 0);
        $transforms = (array) ($input['transformations'] ?? []);
        $preview    = ! empty($input['preview_only']);

        $colMdl = model(ImportColumnModel::class);
        $col    = $colMdl->where('import_session_id', $id)->find($colId);
        if ($col === null) {
            return crm_json_error('Column not found.', [], 404);
        }

        // Whitelist validation of transformation operations
        $cleanTransforms = [];
        foreach ($transforms as $t) {
            $op = (string) ($t['op'] ?? '');
            if (in_array($op, TransformationService::ALLOWED_OPERATIONS, true)) {
                $cleanTransforms[] = ['op' => $op, 'params' => (array) ($t['params'] ?? [])];
            }
        }

        if (! $preview) {
            $colMdl->update($colId, [
                'transformation_config' => json_encode($cleanTransforms, JSON_UNESCAPED_UNICODE),
            ]);
        }

        $sampleStaging = model(ImportStagingRowModel::class)
            ->where('import_session_id', $id)
            ->where('worksheet_name', $col['worksheet_name'])
            ->orderBy('id', 'ASC')
            ->findAll(8);

        $sampleRows = array_map(static fn ($r) => json_decode((string) $r['raw_data'], true) ?: [], $sampleStaging);
        $sideBySide = (new TransformationService())->previewSamples($sampleRows, (string) $col['source_header'], $cleanTransforms);

        return crm_json_success($preview ? 'Transformation preview generated.' : 'Transformations saved.', [
            'column_id'       => $colId,
            'transformations' => $cleanTransforms,
            'preview'         => $sideBySide,
        ]);
    }

    public function masterConflictsApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $summary = (new ImportStagingService())->getConflictSummary($id);

        return crm_json_success('Master conflicts and grouped errors loaded.', $summary);
    }

    public function resolveMastersApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $input       = $this->getPayload();
        $resolutions = (array) ($input['resolutions'] ?? []);
        $actor       = crm_current_user();
        $actorId     = (int) ($actor?->id ?? 0);
        $stagingSvc  = new ImportStagingService();
        $masterMapMdl = model(ImportMasterMappingModel::class);

        $resolvedCount = 0;
        foreach ($resolutions as $res) {
            $masterType = (string) ($res['master_type'] ?? '');
            $field      = (string) ($res['field'] ?? '');
            $srcVal     = trim((string) ($res['source_value'] ?? ''));
            $action     = (string) ($res['action'] ?? 'map'); // map | create | empty | skip
            $targetVal  = trim((string) ($res['target_value'] ?? ''));
            $targetId   = ! empty($res['target_master_id']) ? (int) $res['target_master_id'] : null;

            if ($field === '' || $srcVal === '') {
                continue;
            }

            if ($action === 'create') {
                if (! ($actor?->can('masters.manage') ?? false)) {
                    return crm_json_error('You do not have permission to create new CRM master records.', [], 403);
                }
                if ($masterType === 'products') {
                    $pMdl = model(ProductModel::class);
                    $code = strtoupper(substr(preg_replace('/[^A-Z0-9]/i', '', $srcVal) ?: 'PRD', 0, 6)) . '-' . rand(10, 99);
                    $targetId  = (int) $pMdl->insert(['product_code' => $code, 'name' => $srcVal, 'is_active' => 1], true);
                    $targetVal = $srcVal;
                } elseif ($masterType === 'lead_types') {
                    $targetId  = (int) model(LeadTypeModel::class)->insert(['name' => $srcVal, 'color' => '#9224CC', 'is_active' => 1], true);
                    $targetVal = $srcVal;
                } elseif ($masterType === 'volumes') {
                    $targetId  = (int) model(VolumeModel::class)->insert(['name' => $srcVal, 'is_active' => 1], true);
                    $targetVal = $srcVal;
                } else {
                    return crm_json_error("Auto-creating master type '{$masterType}' is not permitted.", [], 422);
                }
            } elseif ($action === 'empty') {
                $targetVal = '';
            } elseif ($action === 'skip') {
                $rows = model(ImportStagingRowModel::class)->where('import_session_id', $id)->findAll();
                foreach ($rows as $row) {
                    $mapped = json_decode((string) ($row['mapped_data'] ?? '{}'), true) ?: [];
                    if (mb_strtolower(trim((string) ($mapped[$field] ?? '')), 'UTF-8') === mb_strtolower($srcVal, 'UTF-8')) {
                        model(ImportStagingRowModel::class)->update($row['id'], ['selected_action' => 'exclude']);
                        $resolvedCount++;
                    }
                }
                continue;
            }

            if ($targetVal !== '' || $action === 'empty') {
                $resolvedCount += $stagingSvc->applyBulkCorrection($id, $field, $srcVal, $targetVal);
            }

            if (! empty($res['save_alias']) && $targetId !== null && $targetVal !== '') {
                $norm = mb_strtolower($srcVal, 'UTF-8');
                if ($masterMapMdl->where('master_type', $masterType)->where('normalized_value', $norm)->countAllResults() === 0) {
                    $masterMapMdl->insert([
                        'master_type'           => $masterType,
                        'source_value'          => $srcVal,
                        'normalized_value'      => $norm,
                        'destination_master_id' => $targetId,
                        'destination_label'     => $targetVal,
                        'approved_by'           => $actorId,
                        'status'                => 'approved',
                    ]);
                }
            }
        }

        $counts = (new ImportValidationService())->validateSession($id);

        return crm_json_success("Resolved {$resolvedCount} record(s) and revalidated.", $counts);
    }

    public function validateApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $input = $this->getPayload();
        $updates = [];
        foreach (['import_mode', 'matching_key', 'duplicate_strategy', 'date_format_hint'] as $k) {
            if (array_key_exists($k, $input)) {
                $updates[$k] = $input[$k] ?: null;
            }
        }
        if ($updates !== []) {
            model(ImportSessionModel::class)->update($id, $updates);
        }

        $valSvc    = new ImportValidationService();
        $mapErrors = $valSvc->validateMapping($id);
        if ($mapErrors !== []) {
            return crm_json_error(implode(' ', $mapErrors), ['mapping' => implode(' ', $mapErrors)], 422);
        }

        $counts  = $valSvc->validateSession($id);
        $summary = (new ImportStagingService())->getConflictSummary($id);

        return crm_json_success('Validation completed.', [
            'counts'          => $counts,
            'error_groups'    => $summary['error_groups'],
            'unknown_masters' => $summary['unknown_masters'],
            'session'         => model(ImportSessionModel::class)->find($id),
        ]);
    }

    public function recordsApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $tab    = (string) ($this->request->getGet('tab') ?? 'all');
        $page   = max(1, (int) ($this->request->getGet('page') ?? 1));
        $limit  = min(100, max(10, (int) ($this->request->getGet('limit') ?? 25)));
        $offset = ($page - 1) * $limit;

        $mdl = model(ImportStagingRowModel::class)->where('import_session_id', $id);
        if ($tab === 'valid') {
            $mdl->where('validation_status', 'valid');
        } elseif ($tab === 'warnings') {
            $mdl->where('validation_status', 'warning');
        } elseif ($tab === 'invalid') {
            $mdl->where('validation_status', 'invalid');
        } elseif ($tab === 'duplicates') {
            $mdl->where('duplicate_status !=', 'new');
        } elseif ($tab === 'unmatched') {
            $mdl->where('validation_status', 'invalid')->like('validation_errors', 'Unknown');
        }

        $total = $mdl->countAllResults(false);
        $rows  = $mdl->orderBy('source_row_number', 'ASC')->findAll($limit, $offset);

        foreach ($rows as &$r) {
            $r['raw_data']           = json_decode((string) $r['raw_data'], true) ?: [];
            $r['mapped_data']        = json_decode((string) ($r['mapped_data'] ?? '{}'), true) ?: [];
            $r['normalized_data']    = json_decode((string) ($r['normalized_data'] ?? '{}'), true) ?: [];
            $r['validation_errors']  = json_decode((string) ($r['validation_errors'] ?? '[]'), true) ?: [];
            $r['warnings']           = json_decode((string) ($r['warnings'] ?? '[]'), true) ?: [];
            $r['matched_fields']     = json_decode((string) ($r['matched_fields'] ?? '[]'), true) ?: [];
            $r['conflicting_fields'] = json_decode((string) ($r['conflicting_fields'] ?? '[]'), true) ?: [];
        }

        return crm_json_success('Staging records loaded.', [
            'items' => $rows,
            'total' => $total,
            'page'  => $page,
            'limit' => $limit,
        ]);
    }

    public function duplicatesApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $rows = model(ImportStagingRowModel::class)
            ->where('import_session_id', $id)
            ->where('duplicate_status !=', 'new')
            ->orderBy('source_row_number', 'ASC')
            ->findAll(100);

        $leadMdl = model(LeadModel::class);
        $items   = [];
        foreach ($rows as $r) {
            $existing = ! empty($r['matched_record_id']) ? $leadMdl->findWithRelations((int) $r['matched_record_id']) : null;
            $items[]  = [
                'id'                 => (int) $r['id'],
                'worksheet_name'     => $r['worksheet_name'],
                'source_row_number'  => (int) $r['source_row_number'],
                'duplicate_status'   => $r['duplicate_status'],
                'duplicate_score'    => (int) $r['duplicate_score'],
                'selected_action'    => $r['selected_action'],
                'matched_fields'     => json_decode((string) ($r['matched_fields'] ?? '[]'), true) ?: [],
                'conflicting_fields' => json_decode((string) ($r['conflicting_fields'] ?? '[]'), true) ?: [],
                'incoming'           => json_decode((string) ($r['normalized_data'] ?? '{}'), true) ?: [],
                'existing'           => $existing,
            ];
        }

        return crm_json_success('Duplicates loaded.', $items);
    }

    public function resolveDuplicatesApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $input   = $this->getPayload();
        $allowed = ['skip', 'insert', 'update', 'fill_missing', 'exclude', 'manual_review'];
        $mdl     = model(ImportStagingRowModel::class);

        if (! empty($input['bulk_action']) && in_array($input['bulk_action'], $allowed, true)) {
            $mdl->where('import_session_id', $id)
                ->where('duplicate_status !=', 'new')
                ->set(['selected_action' => $input['bulk_action']])
                ->update();

            return crm_json_success('Bulk duplicate action applied.');
        }

        foreach ((array) ($input['items'] ?? []) as $item) {
            $rowId  = (int) ($item['id'] ?? 0);
            $action = (string) ($item['action'] ?? '');
            if ($rowId > 0 && in_array($action, $allowed, true)) {
                $mdl->where('import_session_id', $id)->where('id', $rowId)->set(['selected_action' => $action])->update();
            }
        }

        return crm_json_success('Duplicate resolutions updated.');
    }

    public function updateRecordApi(int $id, int $rowId): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $mdl = model(ImportStagingRowModel::class);
        $row = $mdl->where('import_session_id', $id)->find($rowId);
        if ($row === null) {
            return crm_json_error('Staging row not found.', [], 404);
        }

        $input  = $this->getPayload();
        $mapped = json_decode((string) ($row['mapped_data'] ?? '{}'), true) ?: [];
        $reg    = config(SmartImportConfig::class)->getFieldRegistry();

        foreach ((array) ($input['fields'] ?? $input) as $field => $val) {
            if (isset($reg[$field])) {
                $mapped[$field] = trim((string) $val);
            }
        }

        $selectedAction = $row['selected_action'];
        if (! empty($input['selected_action']) && in_array($input['selected_action'], ['insert', 'update', 'fill_missing', 'skip', 'exclude'], true)) {
            $selectedAction = (string) $input['selected_action'];
        }

        $wsMeta        = json_decode((string) ($session['worksheet_metadata'] ?? '{}'), true) ?: [];
        $excelDateBase = (int) ($wsMeta['excel_date_base'] ?? 1900);
        $seen          = [];
        $dupSvc        = new DuplicateDetectionService();

        $res = (new ImportValidationService())->validateSingleMappedRow(
            $mapped,
            $session['date_format_hint'] ?: null,
            $excelDateBase,
            $dupSvc,
            $seen,
            (string) $session['matching_key'],
            (string) $session['duplicate_strategy'],
            (string) $session['import_mode']
        );

        $mdl->update($rowId, [
            'mapped_data'        => json_encode($mapped, JSON_UNESCAPED_UNICODE),
            'normalized_data'    => json_encode($res['normalized'], JSON_UNESCAPED_UNICODE),
            'validation_status'  => $res['status'],
            'validation_errors'  => json_encode($res['errors'], JSON_UNESCAPED_UNICODE),
            'warnings'           => json_encode($res['warnings'], JSON_UNESCAPED_UNICODE),
            'duplicate_status'   => $res['dup']['duplicate_status'],
            'matched_record_id'  => $res['dup']['matched_record_id'],
            'selected_action'    => $selectedAction,
            'processing_status'  => 'edited',
        ]);

        // Refresh session counters
        $this->recountSession($id);

        return crm_json_success('Row updated and revalidated.', [
            'row'     => $mdl->find($rowId),
            'session' => model(ImportSessionModel::class)->find($id),
        ]);
    }

    public function bulkCorrectionApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $input = $this->getPayload();
        $mode  = (string) ($input['mode'] ?? '');

        if ($mode === 'exclude_invalid') {
            model(ImportStagingRowModel::class)
                ->where('import_session_id', $id)
                ->where('validation_status', 'invalid')
                ->set(['selected_action' => 'exclude'])
                ->update();

            return crm_json_success('All invalid rows marked as excluded.');
        }

        $field = (string) ($input['field'] ?? '');
        $find  = (string) ($input['find_value'] ?? '');
        $rep   = (string) ($input['replace_value'] ?? '');

        if ($field !== '') {
            (new ImportStagingService())->applyBulkCorrection($id, $field, $find, $rep);
        }

        $counts = (new ImportValidationService())->validateSession($id);

        return crm_json_success('Bulk correction applied and revalidated.', $counts);
    }

    public function previewApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $preview = (new ImportExecutionService())->buildPreview($id);

        return crm_json_success('Import preview ready.', $preview);
    }

    public function confirmApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $valErrors = (new ImportValidationService())->validateMapping($id);
        if ($valErrors !== []) {
            return crm_json_error(implode(' ', $valErrors), [], 422);
        }

        try {
            $res = (new ImportJobService())->dispatchOrRun($id, (int) auth('session')->id());

            return crm_json_success('Smart Import execution started.', $res);
        } catch (\Throwable $e) {
            return crm_json_error('Import failed: ' . $e->getMessage(), [], 500);
        }
    }

    public function progressApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $job = model(ImportJobModel::class)->where('import_session_id', $id)->orderBy('id', 'DESC')->first();

        return crm_json_success('Progress loaded.', [
            'session' => $session,
            'job'     => $job,
        ]);
    }

    public function cancelApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        model(ImportSessionModel::class)->update($id, ['status' => 'cancelled']);
        model(ImportJobModel::class)->where('import_session_id', $id)->set(['status' => 'cancelled'])->update();

        return crm_json_success('Import session cancelled.');
    }

    public function retryApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $res = (new ImportJobService())->retryFailed($id, (int) auth('session')->id());

        return crm_json_success('Retry completed.', $res);
    }

    public function rollbackPreviewApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $preview = (new ImportRollbackService())->previewRollback($id);

        return crm_json_success('Rollback preview calculated.', $preview);
    }

    public function rollbackApi(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        try {
            $res = (new ImportRollbackService())->executeRollback($id, (int) auth('session')->id());

            return crm_json_success('Rollback completed safely.', $res);
        } catch (\Throwable $e) {
            return crm_json_error($e->getMessage(), [], 422);
        }
    }

    public function reportDownload(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $kind   = (string) ($this->request->getGet('kind') ?? 'all');
        $format = (string) ($this->request->getGet('format') ?? 'xlsx');

        return (new ImportReportService())->exportReport($id, $kind, $format);
    }

    public function errorReportDownload(int $id): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $format = (string) ($this->request->getGet('format') ?? 'csv');

        return (new ImportReportService())->exportReport($id, 'errors', $format);
    }

    public function historyApi(): ResponseInterface
    {
        $filters = $this->request->getGet();
        $db      = db_connect();
        $builder = $db->table('import_sessions s')
            ->select('s.*, u.full_name AS user_name')
            ->join('users u', 'u.id = s.user_id', 'left');

        $user = crm_current_user();
        if (! ($user?->can('users.manage') ?? false)) {
            $builder->where('s.user_id', (int) ($user?->id ?? 0));
        } elseif (! empty($filters['user_id'])) {
            $builder->where('s.user_id', (int) $filters['user_id']);
        }

        if (! empty($filters['status'])) {
            $builder->where('s.status', (string) $filters['status']);
        }
        if (! empty($filters['import_mode'])) {
            $builder->where('s.import_mode', (string) $filters['import_mode']);
        }
        if (! empty($filters['date_from'])) {
            $builder->where('s.created_at >=', $filters['date_from'] . ' 00:00:00');
        }
        if (! empty($filters['date_to'])) {
            $builder->where('s.created_at <=', $filters['date_to'] . ' 23:59:59');
        }

        $rows = $builder->orderBy('s.id', 'DESC')->limit(100)->get()->getResultArray();

        return crm_json_success('Import history loaded.', $rows);
    }

    public function profilesListApi(): ResponseInterface
    {
        $profiles = model(ImportMappingProfileModel::class)->orderBy('updated_at', 'DESC')->findAll();

        return crm_json_success('Mapping profiles loaded.', $profiles);
    }

    public function createProfileApi(): ResponseInterface
    {
        $input = $this->getPayload();
        if (empty($input['profile_name']) || empty($input['import_session_id'])) {
            return crm_json_error('Profile name and import session ID are required.', [], 422);
        }

        $session = $this->findAuthorizedSession((int) $input['import_session_id']);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $profile = (new MappingProfileService())->saveFromSession((int) $input['import_session_id'], $input, (int) auth('session')->id());

        return crm_json_success('Mapping profile saved.', $profile, 201);
    }

    public function updateProfileApi(int $profileId): ResponseInterface
    {
        $input = $this->getPayload();
        if (empty($input['import_session_id'])) {
            return crm_json_error('Import session ID is required.', [], 422);
        }

        $input['id'] = $profileId;
        $profile     = (new MappingProfileService())->saveFromSession((int) $input['import_session_id'], $input, (int) auth('session')->id());

        return crm_json_success('Mapping profile updated.', $profile);
    }

    public function applyProfileApi(int $id, int $profileId): ResponseInterface
    {
        $session = $this->findAuthorizedSession($id);
        if ($session instanceof ResponseInterface) {
            return $session;
        }

        $applied = (new MappingProfileService())->applyToSession($id, $profileId);

        return crm_json_success("Applied {$applied} column mappings from profile.", [
            'columns' => model(ImportColumnModel::class)->where('import_session_id', $id)->orderBy('source_column_index', 'ASC')->findAll(),
        ]);
    }

    public function aliasesListApi(): ResponseInterface
    {
        $rows = model(ImportFieldAliasModel::class)->orderBy('approval_count', 'DESC')->findAll();

        return crm_json_success('Learned aliases loaded.', $rows);
    }

    public function saveAliasApi(): ResponseInterface
    {
        $input = $this->getPayload();
        $src   = trim((string) ($input['source_alias'] ?? ''));
        $dest  = trim((string) ($input['destination_field'] ?? ''));
        $lang  = trim((string) ($input['language'] ?? 'en')) ?: 'en';
        $scope = trim((string) ($input['scope'] ?? 'global')) ?: 'global';

        $reg = config(SmartImportConfig::class)->getFieldRegistry();
        if ($src === '' || ! isset($reg[$dest])) {
            return crm_json_error('Valid source alias and registered destination field are required.', [], 422);
        }

        $saved = (new MappingLearningService())->recordApprovedMapping($src, $dest, (int) auth('session')->id(), $scope, $lang);

        return crm_json_success('Alias saved.', $saved, 201);
    }

    public function deleteAliasApi(int $aliasId): ResponseInterface
    {
        model(ImportFieldAliasModel::class)->delete($aliasId);

        return crm_json_success('Alias deleted.');
    }

    /**
     * Build profiled + auto-mapped import_columns and stage selected worksheets.
     */
    private function buildColumnsAndStage(int $sessionId, array $analysis, array $selectedSheets, bool $restage = true): int
    {
        $profiler   = new DataProfilingService();
        $mapper     = new ColumnMappingService();
        $aliasSvc   = new HeaderAliasService();
        $locSets    = (new LocationMatchingService())->getLookupSets();
        $masterSets = (new MasterMatchingService())->getLookupSets();
        $allSets    = array_merge($locSets, $masterSets);
        $colMdl     = model(ImportColumnModel::class);
        $userId     = (int) auth('session')->id();

        $colMdl->where('import_session_id', $sessionId)->delete();

        foreach ($analysis['worksheets'] ?? [] as $ws) {
            if ($selectedSheets !== [] && ! in_array($ws['name'], $selectedSheets, true)) {
                continue;
            }

            $profiled = $profiler->profileColumns($ws['headers'] ?? [], $ws['sample_rows'] ?? [], $allSets);
            $mapped   = $mapper->autoMapColumns($profiled, $allSets, $userId);

            foreach ($mapped as $m) {
                $colMdl->insert([
                    'import_session_id'     => $sessionId,
                    'worksheet_name'        => $ws['name'],
                    'source_column_index'   => $m['source_column_index'],
                    'source_header'         => $m['source_header'],
                    'normalized_header'     => $aliasSvc->normalizeHeader((string) $m['source_header']),
                    'detected_data_type'    => $m['detected_data_type'],
                    'type_consistency'      => $m['type_consistency'],
                    'profile_stats'         => json_encode($m['profile_stats'], JSON_UNESCAPED_UNICODE),
                    'sample_values'         => json_encode($m['sample_values'], JSON_UNESCAPED_UNICODE),
                    'destination_field'     => $m['destination_field'],
                    'matching_score'        => $m['matching_score'],
                    'mapping_status'        => $m['mapping_status'],
                    'mapping_reason'        => $m['mapping_reason'],
                    'candidate_scores'      => json_encode($m['candidate_scores'], JSON_UNESCAPED_UNICODE),
                    'transformation_config' => json_encode([]),
                    'is_ignored'            => 0,
                ]);
            }
        }

        if ($restage) {
            return (new ImportStagingService())->stageSelectedSheets($sessionId);
        }

        return (int) (model(ImportSessionModel::class)->find($sessionId)['total_rows'] ?? 0);
    }

    private function findAuthorizedSession(int $id): array|ResponseInterface
    {
        $session = model(ImportSessionModel::class)->find($id);
        if ($session === null) {
            return crm_json_error('Import session not found.', [], 404);
        }

        $user = crm_current_user();
        if ((int) $session['user_id'] !== (int) ($user?->id ?? 0) && ! ($user?->can('users.manage') ?? false)) {
            return crm_json_error('You do not have permission to access this import session.', [], 403);
        }

        return $session;
    }

    private function recountSession(int $sessionId): void
    {
        $mdl = model(ImportStagingRowModel::class);
        $valid = $mdl->where('import_session_id', $sessionId)->whereIn('validation_status', ['valid', 'warning'])->countAllResults();
        $warn  = $mdl->where('import_session_id', $sessionId)->where('validation_status', 'warning')->countAllResults();
        $inv   = $mdl->where('import_session_id', $sessionId)->where('validation_status', 'invalid')->countAllResults();
        $dup   = $mdl->where('import_session_id', $sessionId)->where('duplicate_status !=', 'new')->countAllResults();

        model(ImportSessionModel::class)->update($sessionId, [
            'valid_rows'     => $valid,
            'warning_rows'   => $warn,
            'invalid_rows'   => $inv,
            'duplicate_rows' => $dup,
        ]);
    }

    private function getPayload(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json) && $json !== []) {
            return $json;
        }

        $raw = $this->request->getRawInput();
        if (is_array($raw) && $raw !== []) {
            return $raw;
        }

        $post = (array) $this->request->getPost();
        if ($post !== []) {
            return $post;
        }

        $body = (string) $this->request->getBody();
        if ($body !== '') {
            parse_str($body, $parsed);
            if (is_array($parsed) && $parsed !== []) {
                return $parsed;
            }
        }

        return [];
    }
}
