<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Integrations &amp; Sync Hub</h1>
        <p class="glx-page-subtitle">Connect Meta Lead Ads, Google Sheets, and external tools to sync leads into your CRM.</p>
    </div>

    <div class="d-flex align-items-center gap-2 flex-wrap">
        <button type="button" class="btn btn-outline-secondary" id="btnIntRefresh">
            <i data-lucide="refresh-cw"></i> Refresh
        </button>
    </div>
</div>

<!-- Integration KPI Bar -->
<div class="row g-2 mb-3">
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'intKpiTotal', 'label' => 'Available', 'value' => $kpis['total_integrations'], 'icon' => 'plug', 'iconBg' => '#F5EDFC', 'iconColor' => '#9224CC']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'intKpiConn', 'label' => 'Connected', 'value' => $kpis['connected_integrations'], 'icon' => 'check-circle-2', 'iconBg' => '#F0FDF4', 'iconColor' => '#16A34A']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'intKpiDisc', 'label' => 'Disconnected', 'value' => $kpis['disconnected_integrations'], 'icon' => 'circle-off', 'iconBg' => '#F1F5F9', 'iconColor' => '#64748B']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'intKpiActive', 'label' => 'Active Syncs', 'value' => $kpis['active_syncs'], 'icon' => 'activity', 'iconBg' => '#EFF6FF', 'iconColor' => '#2563EB']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'intKpiFailed', 'label' => 'Failed Syncs', 'value' => $kpis['failed_syncs'], 'icon' => 'alert-triangle', 'iconBg' => '#FEF2F2', 'iconColor' => '#DC2626']) ?>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <?= view('components/kpi_card', ['id' => 'intKpiRecords', 'label' => 'Synced Records', 'value' => $kpis['total_records_synced'], 'icon' => 'database', 'iconBg' => '#F5EDFC', 'iconColor' => '#9224CC']) ?>
    </div>
</div>

<!-- Main Tabs -->
<div class="glx-card">
    <ul class="nav glx-tabs px-3 pt-1" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabIntMarketplace" type="button">Marketplace</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabIntAccounts" type="button">Connected Accounts <span class="glx-badge glx-badge-neutral ms-1" id="intAccBadge"><?= count($accounts) ?></span></button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabIntLogs" type="button" id="btnTabIntLogs">Sync Activity Logs</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabIntSetup" type="button">OAuth &amp; Webhook Info</button></li>
    </ul>

    <div class="tab-content p-3">
        <!-- 1. Marketplace -->
        <div class="tab-pane fade show active" id="tabIntMarketplace">
            <div class="d-flex flex-wrap gap-1 mb-3" id="intCategoryFilter">
                <?php foreach (['All', 'Social Media', 'Google Workspace', 'Communication', 'Automation', 'Developer Tools'] as $idx => $cat): ?>
                    <button type="button" class="btn btn-sm <?= $idx === 0 ? 'btn-soft-primary active' : 'btn-outline-secondary' ?> glx-cat-btn" data-cat="<?= esc($cat) ?>"><?= esc($cat) ?></button>
                <?php endforeach; ?>
            </div>

            <div class="row g-3" id="intMarketplaceGrid">
                <?php foreach ($integrations as $int):
                    $isConn = ! empty($int['is_connected']);
                    $isSoon = ($int['status'] ?? '') !== 'active';
                ?>
                <div class="col-md-6 col-lg-4 glx-int-card-col" data-category="<?= esc($int['category']) ?>">
                    <div class="glx-card h-100 d-flex flex-column justify-content-between">
                        <div class="glx-card-body">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <img src="/assets/images/integrations/<?= esc($int['provider']) ?>.svg"
                                         alt="<?= esc($int['name']) ?>"
                                         style="width:36px;height:36px;border-radius:8px;border:1px solid var(--glx-border);padding:4px;background:#fff;object-fit:contain;">
                                    <div>
                                        <div class="fw-semibold" style="font-size:13.5px;"><?= esc($int['name']) ?></div>
                                        <div class="glx-helper-text"><?= esc($int['category']) ?></div>
                                    </div>
                                </div>
                                <?php if ($isSoon): ?>
                                    <span class="glx-badge glx-badge-neutral">Coming Soon</span>
                                <?php elseif ($isConn): ?>
                                    <span class="glx-badge glx-badge-success"><?= (int) $int['connected_count'] ?> Connected</span>
                                <?php else: ?>
                                    <span class="glx-badge glx-badge-warning">Not Connected</span>
                                <?php endif; ?>
                            </div>
                            <p class="glx-helper-text mb-2" style="font-size:12px;color:var(--glx-text-secondary);">
                                <?= esc($int['description']) ?>
                            </p>
                            <?php if (! empty($int['last_synced_at'])): ?>
                                <div class="glx-helper-text">Last synced: <?= esc(crm_format_date($int['last_synced_at'], 'd M Y, h:i A')) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="glx-card-footer d-flex justify-content-between align-items-center gap-2">
                            <?php if ($isSoon): ?>
                                <button type="button" class="btn btn-outline-secondary btn-sm w-100" disabled>Planned</button>
                            <?php else: ?>
                                <button type="button" class="btn btn-primary btn-sm glx-btn-connect" data-provider="<?= esc($int['provider']) ?>">
                                    <i data-lucide="link"></i> <?= $isConn ? 'Add Account' : 'Connect' ?>
                                </button>
                                <?php if ($isConn): ?>
                                    <button type="button" class="btn btn-outline-secondary btn-sm glx-btn-open-accounts" data-provider="<?= esc($int['provider']) ?>">
                                        <i data-lucide="sliders-horizontal"></i> Configure
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- 2. Connected Accounts -->
        <div class="tab-pane fade" id="tabIntAccounts">
            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead>
                        <tr>
                            <th>Provider</th>
                            <th>Account Name</th>
                            <th>Status</th>
                            <th>Sync Schedule</th>
                            <th>Sources (Pages / Sheets)</th>
                            <th>Last Synced</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="intAccountsTbody">
                        <tr><td colspan="7" class="text-center glx-helper-text py-4">Loading connected accounts...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 3. Sync Activity Logs -->
        <div class="tab-pane fade" id="tabIntLogs">
            <div class="row g-2 mb-3 align-items-center">
                <div class="col-6 col-md-2">
                    <select id="logFilterProvider" class="form-select form-select-sm">
                        <option value="">All Providers</option>
                        <option value="meta_lead_ads">Meta Lead Ads</option>
                        <option value="google_sheets">Google Sheets</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select id="logFilterStatus" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <option value="success">Success</option>
                        <option value="failed">Failed</option>
                        <option value="duplicate">Duplicate</option>
                        <option value="skipped">Skipped</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <input type="date" id="logFilterFrom" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-md-2">
                    <input type="date" id="logFilterTo" class="form-control form-control-sm">
                </div>
                <div class="col-12 col-md-4 d-flex gap-2 justify-content-md-end">
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="btnLoadLogs"><i data-lucide="search"></i> Filter</button>
                    <a href="/api/integrations/sync-logs/export" id="btnExportLogs" class="btn btn-outline-secondary btn-sm"><i data-lucide="download"></i> Export CSV</a>
                </div>
            </div>

            <div class="glx-table-wrap">
                <table class="table table-hover align-middle glx-mobile-cards">
                    <thead>
                        <tr>
                            <th>Provider</th>
                            <th>Account</th>
                            <th>Event</th>
                            <th>External ID</th>
                            <th>CRM Lead</th>
                            <th>Status</th>
                            <th>Duration</th>
                            <th>Date</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="intLogsTbody">
                        <tr><td colspan="9" class="text-center glx-helper-text py-4">Click Filter or open tab to load logs.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 4. OAuth & Webhook Info -->
        <div class="tab-pane fade" id="tabIntSetup">
            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="p-3 border rounded bg-light-subtle">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h3 class="glx-section-title">Meta Lead Ads Configuration</h3>
                            <span class="glx-badge <?= $metaReady ? 'glx-badge-success' : 'glx-badge-warning' ?>"><?= $metaReady ? 'Env Configured' : 'Needs .env Keys' ?></span>
                        </div>
                        <div class="glx-kv-row"><span class="glx-kv-label">OAuth Redirect URI</span><span class="glx-kv-value"><code><?= esc($metaRedirect) ?></code></span></div>
                        <div class="glx-kv-row"><span class="glx-kv-label">Webhook Callback</span><span class="glx-kv-value"><code><?= esc($webhookUrl) ?></code></span></div>
                        <div class="glx-kv-row"><span class="glx-kv-label">Required Env Vars</span><span class="glx-kv-value"><code>META_APP_ID</code>, <code>META_APP_SECRET</code>, <code>META_WEBHOOK_VERIFY_TOKEN</code></span></div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="p-3 border rounded bg-light-subtle">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h3 class="glx-section-title">Google Sheets OAuth Configuration</h3>
                            <span class="glx-badge <?= $googleReady ? 'glx-badge-success' : 'glx-badge-warning' ?>"><?= $googleReady ? 'Env Configured' : 'Needs .env Keys' ?></span>
                        </div>
                        <div class="glx-kv-row"><span class="glx-kv-label">OAuth Redirect URI</span><span class="glx-kv-value"><code><?= esc($googleRedirect) ?></code></span></div>
                        <div class="glx-kv-row"><span class="glx-kv-label">Sync Mechanism</span><span class="glx-kv-value">Scheduled Polling (<code>php spark integrations:sync</code>)</span></div>
                        <div class="glx-kv-row"><span class="glx-kv-label">Required Env Vars</span><span class="glx-kv-value"><code>GOOGLE_CLIENT_ID</code>, <code>GOOGLE_CLIENT_SECRET</code></span></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Configure Source & Field Mapping Modal -->
<div class="modal fade" id="intConfigModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="intConfigTitle">Configure Integration</h5>
                    <div class="glx-helper-text" id="intConfigSubtitle"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <!-- Sync Settings -->
                <div class="p-2 border rounded bg-light-subtle mb-3">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label">Sync Frequency</label>
                            <select id="cfgSyncFreq" class="form-select form-select-sm">
                                <option value="5">Every 5 minutes</option>
                                <option value="15">Every 15 minutes</option>
                                <option value="30">Every 30 minutes</option>
                                <option value="60">Every 1 hour</option>
                                <option value="1440">Daily</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <div class="form-check mt-2">
                                <input type="checkbox" class="form-check-input" id="cfgSyncEnabled" checked>
                                <label class="form-check-label" for="cfgSyncEnabled" style="font-size:12.5px;">Automatic Sync Enabled</label>
                            </div>
                        </div>
                        <div class="col-md-3 text-end">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="btnSaveSyncSettings">Save Schedule</button>
                        </div>
                    </div>
                </div>

                <!-- Meta Page & Form Picker -->
                <div id="cfgMetaPicker" class="d-none mb-3">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label">Facebook Page</label>
                            <select id="cfgMetaPage" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Leadgen Form</label>
                            <select id="cfgMetaForm" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-md-2">
                            <button type="button" class="btn btn-primary btn-sm w-100" id="btnAddMetaSource">Add Form</button>
                        </div>
                    </div>
                </div>

                <!-- Google Spreadsheet & Worksheet Picker -->
                <div id="cfgGooglePicker" class="d-none mb-3">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-5">
                            <label class="form-label">Spreadsheet</label>
                            <select id="cfgGoogleSheet" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Worksheet Tab</label>
                            <select id="cfgGoogleTab" class="form-select form-select-sm"></select>
                        </div>
                        <div class="col-md-2">
                            <button type="button" class="btn btn-primary btn-sm w-100" id="btnAddGoogleSource">Add Sheet</button>
                        </div>
                    </div>
                </div>

                <!-- Configured Sources & Field Mapping -->
                <div class="mb-2">
                    <label class="form-label">Configured Sources (Pages / Forms / Worksheets)</label>
                    <div id="cfgSourcesList" class="d-flex flex-column gap-2"></div>
                </div>

                <div id="cfgMappingSection" class="d-none mt-3 pt-3 border-top">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h3 class="glx-section-title" id="cfgMappingTitle">Field Mapping</h3>
                        <button type="button" class="btn btn-primary btn-sm" id="btnSaveMappings">Save Mappings</button>
                    </div>
                    <div class="glx-table-wrap">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>External Field</th>
                                    <th>CRM Field</th>
                                    <th>Default Value</th>
                                    <th>Req</th>
                                </tr>
                            </thead>
                            <tbody id="cfgMappingTbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script src="/assets/js/integrations.js"></script>
<script>
GlopixcelIntegrations.init({
    crmFields: <?= json_encode($crmFields) ?>
});
</script>
<?= $this->endSection() ?>
