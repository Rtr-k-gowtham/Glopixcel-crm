<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h1 class="glx-page-title"><?= esc($client['company_name']) ?></h1>
            <span class="glx-badge glx-badge-neutral"><?= esc($client['client_code']) ?></span>
            <span class="glx-badge <?= ($client['status'] ?? 'Active') === 'Active' ? 'glx-badge-success' : 'glx-badge-neutral' ?>"><?= esc($client['status'] ?? 'Active') ?></span>
        </div>
        <p class="glx-page-subtitle">
            <?php if (! empty($client['source_lead_code'])): ?>
                From Lead <a href="/leads/view/<?= (int) $client['source_lead_id'] ?>"><?= esc($client['source_lead_code']) ?></a> &middot;
            <?php endif; ?>
            <?php if (! empty($client['source_deal_code'])): ?>
                From Deal <a href="/deals/view/<?= (int) $client['source_deal_id'] ?>"><?= esc($client['source_deal_code']) ?></a> &middot;
            <?php endif; ?>
            Owner: <?= esc($client['owner_name'] ?: '-') ?>
        </p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <?php if (! empty($client['phone_number'])): $waUrl = crm_whatsapp_url($client['phone_number']); ?>
            <a href="tel:<?= esc($client['phone_number']) ?>" class="btn btn-outline-secondary"><i data-lucide="phone"></i> Call</a>
            <?php if ($waUrl !== ''): ?><a href="<?= esc($waUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-success"><i data-lucide="message-circle"></i> WhatsApp</a><?php endif; ?>
        <?php endif; ?>
        <?php if (! empty($client['email'])): ?>
            <a href="mailto:<?= esc($client['email']) ?>" class="btn btn-outline-secondary"><i data-lucide="mail"></i> Email</a>
        <?php endif; ?>
        <a href="/projects?client_id=<?= (int) $client['id'] ?>" class="btn btn-primary"><i data-lucide="folder-plus"></i> Projects</a>
        <a href="/clients" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> All Clients</a>
    </div>
</div>

<div class="row g-3">
    <div class="col-lg-5">
        <div class="glx-card h-100">
            <h6 class="fw-semibold mb-3">Client Details</h6>
            <div class="glx-kv-row"><span class="glx-kv-label">Contact Person</span><span class="glx-kv-value"><?= esc($client['contact_person'] ?: '-') ?></span></div>
            <div class="glx-kv-row"><span class="glx-kv-label">Phone</span><span class="glx-kv-value"><?= esc($client['phone_number'] ?: '-') ?></span></div>
            <div class="glx-kv-row"><span class="glx-kv-label">Email</span><span class="glx-kv-value"><?= esc($client['email'] ?: '-') ?></span></div>
            <div class="glx-kv-row"><span class="glx-kv-label">GSTIN</span><span class="glx-kv-value"><?= esc($client['gstin'] ?: '-') ?></span></div>
            <div class="glx-kv-row"><span class="glx-kv-label">Industry</span><span class="glx-kv-value"><?= esc($client['industry'] ?: '-') ?></span></div>
            <div class="glx-kv-row"><span class="glx-kv-label">Location</span><span class="glx-kv-value"><?= esc(trim(($client['district_name'] ?? '') . (! empty($client['state_name']) ? ', ' . $client['state_name'] : ''), ', ') ?: '-') ?></span></div>
            <div class="glx-kv-row"><span class="glx-kv-label">Address</span><span class="glx-kv-value"><?= esc($client['billing_address'] ?: '-') ?></span></div>
            <?php if (! empty($client['notes'])): ?>
                <div class="mt-3 pt-2 border-top glx-helper-text"><?= nl2br(esc($client['notes'])) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="glx-card mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-semibold mb-0">Linked Projects (<?= count($projects) ?>)</h6>
                <a href="/projects" class="btn btn-xs btn-outline-primary">Manage Projects</a>
            </div>
            <?php if ($projects === []): ?>
                <p class="glx-helper-text mb-0">No projects linked to this client yet. Create a project and select this client from the dropdown.</p>
            <?php else: ?>
                <div class="glx-table-wrap">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead><tr><th>Code</th><th>Project</th><th>Manager</th><th>Status</th><th>Progress</th></tr></thead>
                        <tbody>
                            <?php foreach ($projects as $p): ?>
                            <tr>
                                <td><a href="/projects/<?= (int) $p['id'] ?>"><?= esc($p['project_code']) ?></a></td>
                                <td><?= esc($p['name']) ?></td>
                                <td><?= esc($p['manager_name'] ?: '-') ?></td>
                                <td><span class="glx-badge glx-badge-primary"><?= esc($p['status']) ?></span></td>
                                <td><?= (int) $p['progress_percent'] ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="glx-card">
            <h6 class="fw-semibold mb-2">Linked Deals (<?= count($deals) ?>) &amp; Leads (<?= count($leads) ?>)</h6>
            <?php if ($deals === [] && $leads === []): ?>
                <p class="glx-helper-text mb-0">No linked deals or leads.</p>
            <?php else: ?>
                <ul class="list-unstyled mb-0" style="font-size:13px;">
                    <?php foreach ($deals as $d): ?>
                        <li class="py-1 border-bottom">
                            <span class="glx-badge glx-badge-primary me-1">DEAL</span>
                            <a href="/deals/view/<?= (int) $d['id'] ?>"><?= esc($d['deal_code']) ?> — <?= esc($d['title']) ?></a>
                            <span class="glx-helper-text">(<?= esc($d['stage_name'] ?? $d['status']) ?> &middot; <?= esc(crm_format_inr($d['deal_value'])) ?>)</span>
                        </li>
                    <?php endforeach; ?>
                    <?php foreach ($leads as $l): ?>
                        <li class="py-1 border-bottom">
                            <span class="glx-badge glx-badge-neutral me-1">LEAD</span>
                            <a href="/leads/view/<?= (int) $l['id'] ?>"><?= esc($l['lead_code']) ?> — <?= esc($l['company_name']) ?></a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
