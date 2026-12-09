<?= $this->extend('layouts/app') ?>

<?= $this->section('styles') ?>
<style>
.glx-stepper {
    display: flex;
    align-items: center;
    gap: 4px;
    overflow-x: auto;
    padding-bottom: 2px;
}
.glx-step-item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: var(--glx-radius);
    border: 1px solid var(--glx-border);
    background: var(--glx-surface);
    font-size: 12px;
    font-weight: 500;
    color: var(--glx-text-secondary);
    white-space: nowrap;
    cursor: pointer;
}
.glx-step-item.active {
    background: var(--glx-primary-light);
    border-color: var(--glx-primary);
    color: var(--glx-primary);
    font-weight: 600;
}
.glx-step-item.done {
    border-color: #BBF7D0;
    background: #F0FDF4;
    color: var(--glx-success);
}
.glx-step-num {
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #E2E8F0;
    color: var(--glx-text);
    font-size: 10.5px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.glx-step-item.active .glx-step-num {
    background: var(--glx-primary);
    color: #fff;
}
.glx-step-item.done .glx-step-num {
    background: var(--glx-success);
    color: #fff;
}
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Glopixcel Smart Import</h1>
        <p class="glx-page-subtitle">Intelligent universal Excel &amp; CSV ingestion — no fixed template required.</p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <button type="button" class="btn btn-outline-secondary" id="btnToggleHistoryView">
            <i data-lucide="history"></i> Import History
        </button>
        <?php if ($canAliases): ?>
        <button type="button" class="btn btn-outline-secondary" id="btnOpenAliasesModal">
            <i data-lucide="book-open"></i> Alias Dictionary
        </button>
        <?php endif; ?>
        <div class="dropdown">
            <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                <i data-lucide="file-spreadsheet"></i> Optional Templates
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="/bulk-upload/template/xlsx"><i data-lucide="download"></i> Excel Template (.xlsx)</a></li>
                <li><a class="dropdown-item" href="/bulk-upload/template/csv"><i data-lucide="download"></i> CSV Template (.csv)</a></li>
            </ul>
        </div>
    </div>
</div>

<!-- Wizard Workspace -->
<div id="smartImportWizardWrap">
    <!-- 7-Step Horizontal Stepper -->
    <div class="glx-card mb-3">
        <div class="glx-card-body py-2 px-3">
            <div class="glx-stepper" id="smartStepper">
                <button type="button" class="glx-step-item active" data-step="1"><span class="glx-step-num">1</span> Upload File</button>
                <button type="button" class="glx-step-item" data-step="2"><span class="glx-step-num">2</span> Analyze File</button>
                <button type="button" class="glx-step-item" data-step="3"><span class="glx-step-num">3</span> Map Columns</button>
                <button type="button" class="glx-step-item" data-step="4"><span class="glx-step-num">4</span> Transform &amp; Match</button>
                <button type="button" class="glx-step-item" data-step="5"><span class="glx-step-num">5</span> Validate &amp; Resolve</button>
                <button type="button" class="glx-step-item" data-step="6"><span class="glx-step-num">6</span> Preview &amp; Import</button>
                <button type="button" class="glx-step-item" data-step="7"><span class="glx-step-num">7</span> Import Summary</button>
            </div>
        </div>
    </div>

    <!-- STEP 1: UPLOAD FILE -->
    <div class="glx-step-panel" id="siStep1">
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="glx-card">
                    <div class="glx-card-header">
                        <h2 class="glx-section-title">Step 1 — Upload Any Excel or CSV File</h2>
                        <span class="glx-helper-text">Max 20 MB &middot; .xlsx, .xls, .csv, .xlsm, .ods, .tsv</span>
                    </div>
                    <div class="glx-card-body">
                        <div class="glx-dropzone" id="siDropzone">
                            <i data-lucide="upload-cloud" style="width:26px;height:26px;color:var(--glx-primary);" class="mb-2"></i>
                            <div class="fw-semibold" style="font-size:13px;">Drop any CRM export, Excel sheet, Google Sheet, or contact CSV here</div>
                            <div class="glx-helper-text mb-2">Column names and order are detected automatically — no renaming needed</div>
                            <input type="file" id="siFileInput" class="d-none" accept=".xlsx,.xls,.csv,.xlsm,.ods,.tsv">
                            <button type="button" class="btn btn-soft-primary btn-sm" id="siBrowseBtn">Browse File</button>
                            <div class="mt-2 fw-medium d-none" id="siSelectedFileInfo" style="font-size:12px;color:var(--glx-primary);"></div>
                        </div>

                        <div class="mt-2 d-none" id="siUploadProgressWrap">
                            <div class="d-flex justify-content-between glx-helper-text mb-1">
                                <span>Uploading &amp; verifying file security...</span>
                                <span id="siUploadPct">0%</span>
                            </div>
                            <div class="progress" style="height:6px;">
                                <div class="progress-bar" id="siUploadBar" style="width:0%;background-color:var(--glx-primary);"></div>
                            </div>
                        </div>

                        <div class="mt-3 d-flex justify-content-between align-items-center">
                            <span class="glx-helper-text">Files are stored securely outside the web root with macro &amp; ZIP-bomb checks.</span>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-secondary d-none" id="siCancelUploadBtn">Cancel</button>
                                <button type="button" class="btn btn-primary" id="siUploadNextBtn" disabled>
                                    <i data-lucide="cpu"></i> Upload &amp; Analyze
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="glx-card mb-3">
                    <div class="glx-card-header">
                        <h2 class="glx-section-title">Saved Mapping Profiles</h2>
                    </div>
                    <div class="glx-card-body p-2" style="max-height:165px;overflow-y:auto;">
                        <?php if (empty($profiles)): ?>
                            <div class="p-2 glx-helper-text">No saved profiles yet.</div>
                        <?php else: ?>
                            <?php foreach ($profiles as $p): ?>
                                <div class="d-flex justify-content-between align-items-center px-2 py-1 border-bottom">
                                    <div>
                                        <div class="fw-medium" style="font-size:12px;"><?= esc($p['profile_name']) ?></div>
                                        <div class="glx-helper-text"><?= esc($p['source_system'] ?: 'Custom') ?> &middot; v<?= (int) $p['version'] ?></div>
                                    </div>
                                    <span class="glx-badge glx-badge-neutral"><?= esc(strtoupper((string) ($p['file_type'] ?: 'ANY'))) ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="glx-card">
                    <div class="glx-card-header">
                        <h2 class="glx-section-title">Resume Recent Session</h2>
                    </div>
                    <div class="glx-card-body p-2" style="max-height:175px;overflow-y:auto;">
                        <?php if (empty($recentSessions)): ?>
                            <div class="p-2 glx-helper-text">No recent import sessions.</div>
                        <?php else: ?>
                            <?php foreach ($recentSessions as $rs): ?>
                                <div class="d-flex justify-content-between align-items-center px-2 py-1 border-bottom">
                                    <div class="text-truncate pe-2">
                                        <div class="fw-medium text-truncate" style="font-size:12px;"><?= esc($rs['original_file_name']) ?></div>
                                        <div class="glx-helper-text"><?= esc($rs['import_code']) ?> &middot; <?= esc(ucfirst($rs['status'])) ?></div>
                                    </div>
                                    <button type="button" class="btn btn-outline-secondary btn-xs si-resume-btn" data-id="<?= (int) $rs['id'] ?>">Resume</button>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- STEP 2: ANALYZE FILE -->
    <div class="glx-step-panel d-none" id="siStep2">
        <div class="glx-card mb-3">
            <div class="glx-card-header">
                <div>
                    <h2 class="glx-section-title">Step 2 — File Structure &amp; Worksheet Intelligence</h2>
                    <div class="glx-helper-text" id="siFileMetaSummary"></div>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="siReanalyzeBtn"><i data-lucide="refresh-cw"></i> Re-analyze</button>
                    <button type="button" class="btn btn-primary btn-sm" id="siStep2NextBtn">Continue to Mapping <i data-lucide="arrow-right"></i></button>
                </div>
            </div>
            <div class="glx-card-body">
                <!-- Manual Overrides Bar -->
                <div class="row g-2 mb-3 p-2 rounded bg-light border">
                    <div class="col-md-2">
                        <label class="form-label">Header Row</label>
                        <input type="number" id="ovHeaderRow" class="form-control" min="1" placeholder="Auto">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Data Start Row</label>
                        <input type="number" id="ovDataStartRow" class="form-control" min="1" placeholder="Auto">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Data End Row</label>
                        <input type="number" id="ovDataEndRow" class="form-control" min="1" placeholder="Auto">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">CSV Delimiter</label>
                        <select id="ovDelimiter" class="form-select">
                            <option value="">Auto Detect</option>
                            <option value="comma">Comma (,)</option>
                            <option value="semicolon">Semicolon (;)</option>
                            <option value="tab">Tab (\t)</option>
                            <option value="pipe">Pipe (|)</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Encoding</label>
                        <select id="ovEncoding" class="form-select">
                            <option value="">Auto Detect</option>
                            <option value="UTF-8">UTF-8</option>
                            <option value="UTF-16LE">UTF-16LE</option>
                            <option value="ISO-8859-1">ISO-8859-1</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end pb-1">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="ovIncludeHidden">
                            <label class="form-check-label" for="ovIncludeHidden" style="font-size:12px;">Include Hidden Rows</label>
                        </div>
                    </div>
                </div>

                <!-- Worksheets Table -->
                <div class="glx-table-wrap">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th style="width:36px;">Use</th>
                                <th>Worksheet</th>
                                <th>Est. Rows</th>
                                <th>Columns</th>
                                <th>Detected Header Row</th>
                                <th>Quality</th>
                                <th>Structure Notes</th>
                            </tr>
                        </thead>
                        <tbody id="siWorksheetsTbody"></tbody>
                    </table>
                </div>

                <div class="mt-3">
                    <div class="glx-section-title mb-1">Sample Preview (First Detected Rows)</div>
                    <div class="glx-table-wrap border rounded" style="max-height:200px;" id="siAnalysisSampleWrap"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- STEP 3: MAP COLUMNS -->
    <div class="glx-step-panel d-none" id="siStep3">
        <!-- Profile Compatibility Banner -->
        <div class="alert alert-info py-2 px-3 mb-2 d-none d-flex align-items-center justify-content-between" id="siProfileSuggestBanner" style="font-size:12.5px;">
            <span id="siProfileSuggestText"></span>
            <button type="button" class="btn btn-primary btn-xs" id="btnApplySuggestedProfile">Apply Profile</button>
        </div>

        <!-- Summary Bar -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <div class="d-flex flex-wrap gap-2">
                <span class="glx-badge glx-badge-neutral">Source Cols: <strong id="mpSrcCount">0</strong></span>
                <span class="glx-badge glx-badge-neutral">CRM Fields: <strong><?= count($fieldRegistry) ?></strong></span>
                <span class="glx-badge glx-badge-success">Auto-mapped: <strong id="mpAutoCount">0</strong></span>
                <span class="glx-badge glx-badge-warning">Needs Review: <strong id="mpReviewCount">0</strong></span>
                <span class="glx-badge glx-badge-neutral">Unmapped: <strong id="mpUnmappedCount">0</strong></span>
                <span class="glx-badge glx-badge-error d-none" id="mpMissingReqBadge">Missing Required: <strong id="mpMissingReqList"></strong></span>
            </div>

            <div class="d-flex gap-1 flex-wrap">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnAutoMapAll"><i data-lucide="sparkles"></i> Auto Map All</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnResetMapping">Reset</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="btnSaveProfileModal"><i data-lucide="bookmark"></i> Save Profile</button>
                <button type="button" class="btn btn-primary btn-sm" id="siStep3NextBtn">Save &amp; Continue <i data-lucide="arrow-right"></i></button>
            </div>
        </div>

        <div class="glx-card">
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-sticky-table">
                    <thead>
                        <tr>
                            <th>Source Column</th>
                            <th>Sample Values</th>
                            <th>Detected Type</th>
                            <th style="width:230px;">Destination CRM Field</th>
                            <th>Score</th>
                            <th>Status &amp; Explanation</th>
                            <th>Transform</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="siMappingTbody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- STEP 4: TRANSFORM & MATCH VALUES -->
    <div class="glx-step-panel d-none" id="siStep4">
        <div class="row g-3 mb-3">
            <div class="col-lg-4">
                <div class="glx-card h-100">
                    <div class="glx-card-header">
                        <h2 class="glx-section-title">Import &amp; Date Settings</h2>
                    </div>
                    <div class="glx-card-body">
                        <div class="mb-2">
                            <label class="form-label">Source Date Format (for ambiguous dates e.g. 05/06/2026)</label>
                            <select id="siDateFormatHint" class="form-select">
                                <option value="">Auto (Flag ambiguous dates)</option>
                                <option value="DD/MM/YYYY">DD/MM/YYYY (India / UK)</option>
                                <option value="MM/DD/YYYY">MM/DD/YYYY (US)</option>
                                <option value="YYYY-MM-DD">YYYY-MM-DD (ISO)</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Import Mode</label>
                            <select id="siImportMode" class="form-select">
                                <option value="insert_only">Insert Only (Skip Duplicates)</option>
                                <option value="update_existing">Update Existing Only</option>
                                <option value="insert_update">Insert New &amp; Update Existing</option>
                                <option value="fill_missing">Fill Missing Fields Only</option>
                                <option value="manual_review">Manual Review for Conflicts</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">Matching Key</label>
                            <select id="siMatchingKey" class="form-select">
                                <option value="phone_number">Phone Number (E.164 Normalized)</option>
                                <option value="email">Email ID</option>
                                <option value="lead_code">Lead ID (GLX-LD-...)</option>
                                <option value="company_phone">Company Name + Phone Number</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Default Duplicate Handling</label>
                            <select id="siDuplicateStrategy" class="form-select">
                                <option value="skip">Skip Duplicate (Non-destructive)</option>
                                <option value="update">Update Existing Record</option>
                                <option value="fill_missing">Fill Empty CRM Fields Only</option>
                                <option value="create_new">Create Separate Lead</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="glx-card h-100">
                    <div class="glx-card-header">
                        <div>
                            <h2 class="glx-section-title">Master Data &amp; Location Resolution</h2>
                            <div class="glx-helper-text">Unknown masters &amp; locations grouped by occurrence count. One resolution fixes all matching rows.</div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnApplyMasterResolutions">Apply Resolutions</button>
                            <button type="button" class="btn btn-primary btn-sm" id="siStep4NextBtn">Validate All Rows <i data-lucide="arrow-right"></i></button>
                        </div>
                    </div>
                    <div class="glx-table-wrap" style="max-height:320px;">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Master / Location</th>
                                    <th>Source Value</th>
                                    <th>Occurrences</th>
                                    <th>Resolution Action</th>
                                    <th>Target Value</th>
                                    <th>Alias</th>
                                </tr>
                            </thead>
                            <tbody id="siMasterConflictsTbody">
                                <tr><td colspan="6" class="text-center glx-helper-text py-4">Run validation or click refresh to check master values.</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- STEP 5: VALIDATE & RESOLVE ISSUES -->
    <div class="glx-step-panel d-none" id="siStep5">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <ul class="nav glx-tabs" id="siRecordTabs">
                <li class="nav-item"><button class="nav-link active" data-tab="all" type="button">All <span class="glx-badge glx-badge-neutral ms-1" id="tabCntAll">0</span></button></li>
                <li class="nav-item"><button class="nav-link" data-tab="valid" type="button">Valid <span class="glx-badge glx-badge-success ms-1" id="tabCntValid">0</span></button></li>
                <li class="nav-item"><button class="nav-link" data-tab="warnings" type="button">Warnings <span class="glx-badge glx-badge-warning ms-1" id="tabCntWarn">0</span></button></li>
                <li class="nav-item"><button class="nav-link" data-tab="invalid" type="button">Invalid <span class="glx-badge glx-badge-error ms-1" id="tabCntInvalid">0</span></button></li>
                <li class="nav-item"><button class="nav-link" data-tab="duplicates" type="button">Duplicates <span class="glx-badge glx-badge-primary ms-1" id="tabCntDup">0</span></button></li>
            </ul>
            <div class="d-flex gap-2">
                <a href="#" id="siDownloadErrBtn" class="btn btn-outline-danger btn-sm"><i data-lucide="download"></i> Error Report</a>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="siRevalidateBtn"><i data-lucide="refresh-cw"></i> Revalidate All</button>
                <button type="button" class="btn btn-primary btn-sm" id="siStep5NextBtn">Preview &amp; Import <i data-lucide="arrow-right"></i></button>
            </div>
        </div>

        <!-- Grouped Repeated Errors & Quick Bulk Fix -->
        <div class="glx-card mb-2 d-none" id="siGroupedErrorsCard">
            <div class="glx-card-body py-2 px-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2" id="siGroupedErrorsList"></div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="input-group input-group-sm" style="width:auto;">
                            <select id="siBulkFillLeadType" class="form-select" style="height:28px;font-size:12px;">
                                <?php foreach (($masterCatalog['lead_types'] ?? []) as $lt): ?>
                                    <option value="<?= esc($lt['name']) ?>"><?= esc($lt['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-soft-primary btn-xs" id="btnBulkFillLeadType">Fill Empty Lead Types</button>
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-xs" id="btnExcludeInvalidRows">Exclude Remaining Invalid</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bulk Duplicate Actions when on duplicates tab -->
        <div class="glx-card mb-2 d-none" id="siDupControlsCard">
            <div class="glx-card-body py-2 px-3 d-flex align-items-center justify-content-between flex-wrap gap-2">
                <span class="fw-semibold" style="font-size:12px;">Bulk Duplicate Handling:</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-xs si-dup-bulk" data-action="skip">Skip All Duplicates</button>
                    <button type="button" class="btn btn-outline-secondary btn-xs si-dup-bulk" data-action="update">Update Existing</button>
                    <button type="button" class="btn btn-outline-secondary btn-xs si-dup-bulk" data-action="fill_missing">Fill Missing Fields</button>
                    <button type="button" class="btn btn-outline-secondary btn-xs si-dup-bulk" data-action="insert">Create Separate Leads</button>
                </div>
            </div>
        </div>

        <div class="glx-card">
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-sticky-table">
                    <thead>
                        <tr>
                            <th>Sheet / Row</th>
                            <th>Company Name</th>
                            <th>Phone Number</th>
                            <th>Contact Person</th>
                            <th>Email</th>
                            <th>State / District</th>
                            <th>Lead Type</th>
                            <th>Product</th>
                            <th>Status</th>
                            <th>Action</th>
                            <th>Errors / Warnings</th>
                            <th class="text-end">Fix</th>
                        </tr>
                    </thead>
                    <tbody id="siRecordsTbody"></tbody>
                </table>
            </div>
            <div class="glx-card-footer d-flex justify-content-between align-items-center">
                <span class="glx-helper-text" id="siRecordsPageInfo">Showing 0 records</span>
                <div class="d-flex gap-1">
                    <button type="button" class="btn btn-outline-secondary btn-xs" id="siPrevPageBtn">Previous</button>
                    <button type="button" class="btn btn-outline-secondary btn-xs" id="siNextPageBtn">Next</button>
                </div>
            </div>
        </div>
    </div>

    <!-- STEP 6: PREVIEW & IMPORT -->
    <div class="glx-step-panel d-none" id="siStep6">
        <div class="row g-2 mb-3" id="siPreviewCards"></div>

        <div class="glx-card mb-3">
            <div class="glx-card-header">
                <h2 class="glx-section-title">Before &amp; After Field Changes Preview</h2>
                <div class="d-flex gap-2">
                    <a href="#" id="siDownloadCleanedBtn" class="btn btn-outline-secondary btn-sm"><i data-lucide="download"></i> Download Cleaned Data</a>
                    <button type="button" class="btn btn-primary btn-sm" id="siConfirmExecuteBtn"><i data-lucide="play"></i> Confirm &amp; Start Import</button>
                </div>
            </div>
            <div class="glx-card-body">
                <div class="d-none mb-3" id="siExecProgressBox">
                    <div class="d-flex justify-content-between mb-1" style="font-size:12px;">
                        <span id="siExecProgressLabel">Importing batches...</span>
                        <span id="siExecProgressPct">0%</span>
                    </div>
                    <div class="progress mb-2" style="height:8px;">
                        <div class="progress-bar" id="siExecProgressBar" style="width:0%;background-color:var(--glx-primary);"></div>
                    </div>
                    <button type="button" class="btn btn-outline-danger btn-xs" id="siCancelExecBtn">Cancel Remaining Batches</button>
                </div>

                <div class="glx-table-wrap">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr><th>Row #</th><th>Existing Lead</th><th>Action</th><th>Field-Level Changes</th></tr>
                        </thead>
                        <tbody id="siDiffPreviewTbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- STEP 7: IMPORT SUMMARY -->
    <div class="glx-step-panel d-none" id="siStep7">
        <div class="glx-card">
            <div class="glx-card-header">
                <div>
                    <h2 class="glx-section-title">Import Summary — <span id="sumImpCode"></span></h2>
                    <div class="glx-helper-text" id="sumImpMeta"></div>
                </div>
                <span class="glx-badge glx-badge-success" id="sumImpStatus">Completed</span>
            </div>
            <div class="glx-card-body">
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-2"><div class="p-2 border rounded text-center"><div class="glx-helper-text">Total Rows</div><div class="fw-bold fs-5" id="sumImpTotal">0</div></div></div>
                    <div class="col-6 col-md-2"><div class="p-2 border rounded text-center"><div class="glx-helper-text">Inserted</div><div class="fw-bold fs-5 text-success" id="sumImpIns">0</div></div></div>
                    <div class="col-6 col-md-2"><div class="p-2 border rounded text-center"><div class="glx-helper-text">Updated</div><div class="fw-bold fs-5 text-primary" id="sumImpUpd">0</div></div></div>
                    <div class="col-6 col-md-2"><div class="p-2 border rounded text-center"><div class="glx-helper-text">Skipped</div><div class="fw-bold fs-5 text-warning" id="sumImpSkip">0</div></div></div>
                    <div class="col-6 col-md-2"><div class="p-2 border rounded text-center"><div class="glx-helper-text">Failed</div><div class="fw-bold fs-5 text-danger" id="sumImpFail">0</div></div></div>
                    <div class="col-6 col-md-2"><div class="p-2 border rounded text-center"><div class="glx-helper-text">Duration</div><div class="fw-bold fs-5" id="sumImpDur">-</div></div></div>
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <a href="/leads" class="btn btn-primary"><i data-lucide="users"></i> View Imported Leads</a>
                    <a href="#" id="sumSuccessRptBtn" class="btn btn-outline-secondary"><i data-lucide="download"></i> Success Report</a>
                    <a href="#" id="sumErrorRptBtn" class="btn btn-outline-secondary"><i data-lucide="download"></i> Error Report</a>
                    <a href="#" id="sumCleanedRptBtn" class="btn btn-outline-secondary"><i data-lucide="download"></i> Cleaned Data</a>
                    <button type="button" class="btn btn-outline-secondary" id="sumSaveProfileBtn"><i data-lucide="bookmark"></i> Save Mapping Profile</button>
                    <button type="button" class="btn btn-outline-warning" id="sumRetryBtn"><i data-lucide="rotate-cw"></i> Retry Failed</button>
                    <?php if ($canRollback): ?>
                    <button type="button" class="btn btn-outline-danger" id="sumRollbackBtn"><i data-lucide="undo-2"></i> Rollback Import</button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- IMPORT HISTORY SECTION -->
<div class="glx-card d-none" id="smartImportHistoryWrap">
    <div class="glx-card-header">
        <div>
            <h2 class="glx-section-title">Smart Import History</h2>
            <div class="glx-helper-text">Audit log of all imports, reports, mapping reuse, retries, and rollbacks.</div>
        </div>
        <button type="button" class="btn btn-primary btn-sm" id="btnBackToWizard"><i data-lucide="plus"></i> New Smart Import</button>
    </div>
    <div class="glx-filter-bar d-flex flex-wrap gap-2">
        <select id="histFilterStatus" class="form-select" style="width:160px;">
            <option value="">All Statuses</option>
            <option value="completed">Completed</option>
            <option value="completed_with_errors">Completed With Errors</option>
            <option value="validated">Validated (Pending)</option>
            <option value="rolled_back">Rolled Back</option>
            <option value="failed">Failed</option>
        </select>
        <select id="histFilterMode" class="form-select" style="width:170px;">
            <option value="">All Modes</option>
            <option value="insert_only">Insert Only</option>
            <option value="update_existing">Update Existing</option>
            <option value="insert_update">Insert &amp; Update</option>
            <option value="fill_missing">Fill Missing</option>
        </select>
        <input type="text" id="histDateFrom" class="form-control glx-datepicker" style="width:130px;" placeholder="From date">
        <input type="text" id="histDateTo" class="form-control glx-datepicker" style="width:130px;" placeholder="To date">
        <button type="button" class="btn btn-outline-secondary btn-sm" id="btnFilterHistory">Filter</button>
    </div>
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Import ID</th>
                    <th>File Name</th>
                    <th>Imported By</th>
                    <th>Total</th>
                    <th>Inserted</th>
                    <th>Updated</th>
                    <th>Failed</th>
                    <th>Skipped</th>
                    <th>Mode</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody id="siHistoryTbody"></tbody>
        </table>
    </div>
</div>

<!-- Transformation Builder Drawer (420px) -->
<div class="offcanvas offcanvas-end glx-offcanvas-compact" tabindex="-1" id="siTransformDrawer">
    <div class="offcanvas-header border-bottom py-2 px-3">
        <div>
            <h5 class="offcanvas-title glx-section-title">Transformation Builder</h5>
            <div class="glx-helper-text" id="txColHeader"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>
    <div class="offcanvas-body p-3">
        <input type="hidden" id="txColId">
        <div class="mb-2">
            <label class="form-label">Add Transformation Operation</label>
            <div class="d-flex gap-2">
                <select id="txOpSelect" class="form-select">
                    <option value="trim">Trim Whitespace</option>
                    <option value="collapse_spaces">Collapse Repeated Spaces</option>
                    <option value="uppercase">Convert Uppercase</option>
                    <option value="lowercase">Convert Lowercase</option>
                    <option value="titlecase">Title Case</option>
                    <option value="normalize_phone">Normalize Phone (E.164)</option>
                    <option value="normalize_email">Normalize Email</option>
                    <option value="convert_date">Convert Date (YYYY-MM-DD)</option>
                    <option value="convert_time">Convert Time (24h)</option>
                    <option value="find_replace">Find &amp; Replace</option>
                    <option value="prefix">Add Prefix</option>
                    <option value="suffix">Add Suffix</option>
                    <option value="split_delimiter">Split by Delimiter</option>
                    <option value="merge_columns">Merge Another Column</option>
                    <option value="default_value">Set Default / Replace Empty</option>
                    <option value="conditional_map">Conditional Value Map</option>
                </select>
                <button type="button" class="btn btn-soft-primary btn-sm" id="btnAddTxStep">Add</button>
            </div>
        </div>
        <div id="txParamBox" class="mb-2"></div>
        <div class="mb-3">
            <div class="glx-section-title mb-1">Active Sequence</div>
            <div id="txStepsList" class="border rounded p-2 bg-light" style="min-height:46px;"></div>
        </div>
        <div class="mb-3">
            <div class="glx-section-title mb-1">Side-by-Side Live Preview</div>
            <div class="glx-table-wrap border rounded" style="max-height:200px;">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Original</th><th>Transformed</th></tr></thead>
                    <tbody id="txPreviewTbody"></tbody>
                </table>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2">
            <button type="button" class="btn btn-outline-secondary" id="btnPreviewTx">Preview</button>
            <button type="button" class="btn btn-primary" id="btnSaveTx">Apply Sequence</button>
        </div>
    </div>
</div>

<!-- Inline Row Editor Modal -->
<div class="modal fade" id="siRowEditModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered" style="max-width:560px;">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit &amp; Revalidate Row <span id="editRowNumLabel"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="siRowEditForm">
                <div class="modal-body">
                    <input type="hidden" name="row_id">
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label">Company Name</label><input type="text" name="company_name" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Phone Number</label><input type="text" name="phone_number" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Contact Person</label><input type="text" name="contact_person" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Email ID</label><input type="text" name="email" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">State</label><input type="text" name="state_id" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">District</label><input type="text" name="district_id" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Lead Type</label><input type="text" name="lead_type_id" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Product</label><input type="text" name="product_id" class="form-control"></div>
                        <div class="col-md-6"><label class="form-label">Volume</label><input type="text" name="volume_id" class="form-control"></div>
                        <div class="col-md-6">
                            <label class="form-label">Action</label>
                            <select name="selected_action" class="form-select">
                                <option value="insert">Insert New</option>
                                <option value="update">Update Existing</option>
                                <option value="fill_missing">Fill Missing Only</option>
                                <option value="skip">Skip</option>
                                <option value="exclude">Exclude</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save &amp; Revalidate</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Save Profile Modal -->
<div class="modal fade glx-modal-compact" id="siSaveProfileModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Save Mapping Profile</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="siSaveProfileForm">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Profile Name <span class="text-danger">*</span></label>
                        <input type="text" name="profile_name" class="form-control" placeholder="e.g. Zoho Export Q4" required>
                    </div>
                    <div>
                        <label class="form-label">Source System</label>
                        <input type="text" name="source_system" class="form-control" placeholder="e.g. Zoho CRM / Google Sheets">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Profile</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Alias Dictionary Modal (Admin) -->
<?php if ($canAliases): ?>
<div class="modal fade" id="siAliasesModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Smart Import Alias Dictionary (Multilingual)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="siAliasAddForm" class="row g-2 mb-3">
                    <div class="col-md-4"><input type="text" name="source_alias" class="form-control" placeholder="Header alias (English / Tamil)" required></div>
                    <div class="col-md-4">
                        <select name="destination_field" class="form-select" required>
                            <?php foreach ($fieldRegistry as $fk => $fDef): ?>
                                <option value="<?= esc($fk) ?>"><?= esc($fDef['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="language" class="form-select">
                            <option value="en">English</option>
                            <option value="ta">Tamil</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">Add Alias</button>
                    </div>
                </form>
                <div class="glx-table-wrap" style="max-height:300px;">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Alias</th><th>CRM Field</th><th>Lang</th><th>Scope</th><th>Approvals</th><th></th></tr></thead>
                        <tbody id="siAliasesTbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
window.SMART_IMPORT_BOOT = {
    fieldRegistry: <?= json_encode(array_values($fieldRegistry)) ?>,
    masterCatalog: <?= json_encode($masterCatalog) ?>,
    states: <?= json_encode($states) ?>,
    canCreateMaster: <?= json_encode($canCreateMaster) ?>,
    canRollback: <?= json_encode($canRollback) ?>,
    canAliases: <?= json_encode($canAliases) ?>,
    resumeSession: <?= json_encode($resumeSession) ?>
};
</script>
<script src="/assets/js/smart-import.js"></script>
<?= $this->endSection() ?>
