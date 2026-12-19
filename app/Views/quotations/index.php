<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Quotations &amp; Estimates</h1>
        <p class="glx-page-subtitle">Create customer quotations, download branded PDFs, and convert accepted quotes into Sales Orders or Invoices.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a href="/sales" class="btn btn-outline-secondary"><i data-lucide="shopping-bag"></i> Sales Orders</a>
        <a href="/invoices" class="btn btn-outline-secondary"><i data-lucide="file-text"></i> Invoices</a>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newQuotationModal"><i data-lucide="plus"></i> New Quotation</button>
    </div>
</div>

<!-- KPI Summary -->
<div class="row g-2 mb-3">
    <div class="col-4">
        <?= view('components/kpi_card', ['id' => 'qtKpiTotal', 'label' => 'Total Quotations', 'value' => $kpis['total'], 'icon' => 'file-spreadsheet', 'iconBg' => '#F5EDFC', 'iconColor' => '#9224CC']) ?>
    </div>
    <div class="col-4">
        <?= view('components/kpi_card', ['id' => 'qtKpiValue', 'label' => 'Quoted Value', 'value' => crm_format_inr($kpis['total_value']), 'icon' => 'indian-rupee', 'iconBg' => '#EFF6FF', 'iconColor' => '#2563EB']) ?>
    </div>
    <div class="col-4">
        <?= view('components/kpi_card', ['id' => 'qtKpiAcc', 'label' => 'Accepted / Converted', 'value' => $kpis['accepted'], 'icon' => 'check-circle-2', 'iconBg' => '#F0FDF4', 'iconColor' => '#16A34A']) ?>
    </div>
</div>

<!-- Filters -->
<form method="get" action="/quotations" class="glx-card mb-3">
    <div class="row g-2 align-items-center">
        <div class="col-md-5">
            <input type="text" name="search" class="form-control form-control-sm" value="<?= esc($filters['search'] ?? '') ?>" placeholder="Search quote #, company, contact, phone...">
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="">All Statuses</option>
                <?php foreach (['Draft', 'Sent', 'Accepted', 'Rejected', 'Converted'] as $st): ?>
                    <option value="<?= $st ?>" <?= ($filters['status'] ?? '') === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="/quotations" class="btn btn-outline-secondary btn-sm">Clear</a>
        </div>
    </div>
</form>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-hover align-middle glx-mobile-cards">
            <thead>
                <tr>
                    <th>Quotation #</th>
                    <th>Customer</th>
                    <th>Quote Date</th>
                    <th>Valid Until</th>
                    <th>Grand Total</th>
                    <th>Status</th>
                    <th>Linked</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($quotations === []): ?>
                    <tr><td colspan="8" class="text-center glx-helper-text py-4">No quotations yet. Click <strong>+ New Quotation</strong> above to create one.</td></tr>
                <?php else: foreach ($quotations as $q):
                    $stCls = match ($q['status']) {
                        'Accepted', 'Converted' => 'glx-badge-success',
                        'Sent'                  => 'glx-badge-info',
                        'Rejected'              => 'glx-badge-error',
                        default                 => 'glx-badge-neutral',
                    };
                ?>
                <tr>
                    <td><a href="/quotations/view/<?= (int) $q['id'] ?>" class="fw-semibold"><?= esc($q['quotation_number']) ?></a></td>
                    <td>
                        <div class="fw-medium"><?= esc($q['company_name']) ?></div>
                        <?php if (! empty($q['contact_person'])): ?><div class="glx-helper-text"><?= esc($q['contact_person']) ?></div><?php endif; ?>
                    </td>
                    <td><?= esc(crm_format_date($q['quote_date'])) ?></td>
                    <td><?= esc(crm_format_date($q['valid_until'])) ?></td>
                    <td class="fw-semibold"><?= esc(crm_format_inr($q['grand_total'])) ?></td>
                    <td><span class="glx-badge <?= $stCls ?>"><?= esc(strtoupper((string) $q['status'])) ?></span></td>
                    <td>
                        <?php if (! empty($q['order_code'])): ?>
                            <a href="/sales/view/<?= (int) $q['sales_order_id'] ?>" class="glx-badge glx-badge-primary"><?= esc($q['order_code']) ?></a>
                        <?php endif; ?>
                        <?php if (! empty($q['invoice_number'])): ?>
                            <a href="/invoices/view/<?= (int) $q['converted_invoice_id'] ?>" class="glx-badge glx-badge-success"><?= esc($q['invoice_number']) ?></a>
                        <?php endif; ?>
                        <?php if (empty($q['order_code']) && empty($q['invoice_number'])): ?>
                            <span class="glx-helper-text">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="/quotations/view/<?= (int) $q['id'] ?>" class="btn btn-outline-secondary btn-xs">View / Edit</a>
                        <a href="/quotations/pdf/<?= (int) $q['id'] ?>" class="btn btn-outline-primary btn-xs">PDF</a>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Quotation Modal -->
<div class="modal fade" id="newQuotationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <form class="modal-content" id="newQuotationForm">
            <div class="modal-header">
                <h5 class="modal-title">Create Quotation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <label class="form-label">Select Client (Optional)</label>
                        <select name="client_id" id="qtClientSelect" class="form-select" data-allow-clear="true">
                            <option value="">-- Select Client --</option>
                            <?php foreach ($clients as $cl): ?>
                                <option value="<?= (int) $cl['id'] ?>"
                                    data-company="<?= esc($cl['company_name']) ?>"
                                    data-contact="<?= esc($cl['contact_person'] ?? '') ?>"
                                    data-phone="<?= esc($cl['phone_number'] ?? '') ?>"
                                    data-email="<?= esc($cl['email'] ?? '') ?>"
                                    data-address="<?= esc($cl['billing_address'] ?? '') ?>"
                                    data-gstin="<?= esc($cl['gstin'] ?? '') ?>">
                                    <?= esc($cl['client_code'] . ' — ' . $cl['company_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Or Select Lead (Optional)</label>
                        <select name="lead_id" id="qtLeadSelect" class="form-select" data-allow-clear="true">
                            <option value="">-- Select Lead --</option>
                            <?php foreach ($leads ?? [] as $ld): ?>
                                <option value="<?= (int) $ld['id'] ?>"
                                    data-company="<?= esc($ld['company_name']) ?>"
                                    data-contact="<?= esc($ld['contact_person'] ?? '') ?>"
                                    data-phone="<?= esc($ld['phone_number'] ?? '') ?>"
                                    data-email="<?= esc($ld['email'] ?? '') ?>">
                                    <?= esc($ld['lead_code'] . ' — ' . $ld['company_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Or Link Deal (Optional)</label>
                        <select name="deal_id" id="qtDealSelect" class="form-select" data-allow-clear="true">
                            <option value="">-- None --</option>
                            <?php foreach ($deals as $dl): ?>
                                <option value="<?= (int) $dl['id'] ?>"
                                    data-company="<?= esc($dl['company_name']) ?>"
                                    data-contact="<?= esc($dl['contact_person'] ?? '') ?>"
                                    data-phone="<?= esc($dl['phone_number'] ?? '') ?>"
                                    data-email="<?= esc($dl['email'] ?? '') ?>">
                                    <?= esc($dl['deal_code'] . ' — ' . $dl['title']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Company / Customer Name <span class="text-danger">*</span></label>
                        <input type="text" name="company_name" id="qtCompany" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Contact Person</label>
                        <input type="text" name="contact_person" id="qtContact" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Phone Number</label>
                        <input type="text" name="phone_number" id="qtPhone" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="qtEmail" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">GSTIN</label>
                        <input type="text" name="gstin" id="qtGstin" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Quote Date</label>
                        <input type="date" name="quote_date" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Billing Address</label>
                        <input type="text" name="billing_address" id="qtAddress" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Valid Until</label>
                        <input type="date" name="valid_until" class="form-control" value="<?= date('Y-m-d', strtotime('+15 days')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="Draft">Draft</option>
                            <option value="Sent">Sent</option>
                            <option value="Accepted">Accepted</option>
                        </select>
                    </div>
                </div>

                <!-- Line Items -->
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-semibold mb-0">Line Items</h6>
                    <button type="button" class="btn btn-outline-primary btn-xs" id="btnAddQtRow"><i data-lucide="plus"></i> Add Item</button>
                </div>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle mb-0" id="qtItemsTbl">
                        <thead class="table-light">
                            <tr>
                                <th>Item / Service</th>
                                <th style="width:90px;">Qty</th>
                                <th style="width:130px;">Unit Price (₹)</th>
                                <th style="width:90px;">Disc %</th>
                                <th style="width:90px;">GST %</th>
                                <th style="width:130px;" class="text-end">Line Total</th>
                                <th style="width:45px;"></th>
                            </tr>
                        </thead>
                        <tbody id="qtItemsBody"></tbody>
                    </table>
                </div>

                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label">Scope of Work</label>
                        <textarea name="scope_of_work" class="form-control form-control-sm" rows="3" placeholder="Define deliverables, implementation phases, and project scope..."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Features</label>
                        <textarea name="features" class="form-control form-control-sm" rows="3" placeholder="List included modules, integrations, and key features..."></textarea>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Terms &amp; Conditions</label>
                        <input type="text" name="terms" class="form-control form-control-sm" value="1. Quotation valid for 15 days. 2. Taxes (GST) applicable as shown. 3. 50% advance with PO.">
                        <label class="form-label mt-2">Notes</label>
                        <input type="text" name="notes" class="form-control form-control-sm" placeholder="Additional remarks or special notes...">
                    </div>
                    <div class="col-md-4 text-end align-self-end">
                        <div class="glx-helper-text">Estimated Grand Total</div>
                        <div class="fw-bold" style="font-size:20px;color:var(--glx-primary);" id="qtLiveGrandTotal">₹0.00</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" id="btnSaveQuotation">Create Quotation</button>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
const productDatalist = <?= json_encode(array_column($products, 'name')) ?>;

function addQtRow(name = '', qty = 1, price = 0, disc = 0, gst = 18) {
    const tr = document.createElement('tr');
    tr.innerHTML = `
        <td><input type="text" class="form-control form-control-sm qt-item-name" list="qtProdList" value="${String(name).replace(/"/g, '&quot;')}" placeholder="Product or service..." required></td>
        <td><input type="number" step="0.01" min="0.01" class="form-control form-control-sm qt-qty" value="${qty}"></td>
        <td><input type="number" step="0.01" min="0" class="form-control form-control-sm qt-price" value="${price}"></td>
        <td><input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm qt-disc" value="${disc}"></td>
        <td><input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm qt-gst" value="${gst}"></td>
        <td class="text-end fw-semibold qt-line-tot">₹0.00</td>
        <td class="text-center"><button type="button" class="btn btn-xs btn-outline-danger" onclick="this.closest('tr').remove(); calcQtTotals();">&times;</button></td>
    `;
    tr.querySelectorAll('input').forEach(inp => inp.addEventListener('input', calcQtTotals));
    document.getElementById('qtItemsBody').appendChild(tr);
    calcQtTotals();
}

function calcQtTotals() {
    let grand = 0;
    document.querySelectorAll('#qtItemsBody tr').forEach(tr => {
        const q = parseFloat(tr.querySelector('.qt-qty').value) || 0;
        const p = parseFloat(tr.querySelector('.qt-price').value) || 0;
        const d = parseFloat(tr.querySelector('.qt-disc').value) || 0;
        const g = parseFloat(tr.querySelector('.qt-gst').value) || 0;
        const base = q * p;
        const taxable = Math.max(0, base - base * (d / 100));
        const tot = taxable + taxable * (g / 100);
        grand += tot;
        tr.querySelector('.qt-line-tot').textContent = '₹' + tot.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    });
    document.getElementById('qtLiveGrandTotal').textContent = '₹' + grand.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

document.getElementById('btnAddQtRow')?.addEventListener('click', () => addQtRow());

function fillCustomerFromOption(opt) {
    if (!opt || !opt.value) return;
    document.getElementById('qtCompany').value = opt.dataset.company || '';
    document.getElementById('qtContact').value = opt.dataset.contact || '';
    document.getElementById('qtPhone').value   = opt.dataset.phone || '';
    document.getElementById('qtEmail').value   = opt.dataset.email || '';
    if (opt.dataset.address !== undefined) document.getElementById('qtAddress').value = opt.dataset.address || '';
    if (opt.dataset.gstin !== undefined) document.getElementById('qtGstin').value = opt.dataset.gstin || '';
}

if (window.jQuery) {
    jQuery('#qtClientSelect, #qtLeadSelect, #qtDealSelect').on('change', function () {
        fillCustomerFromOption(this.options[this.selectedIndex]);
    });
} else {
    ['qtClientSelect', 'qtLeadSelect', 'qtDealSelect'].forEach(id => {
        document.getElementById(id)?.addEventListener('change', function () {
            fillCustomerFromOption(this.options[this.selectedIndex]);
        });
    });
}

document.getElementById('newQuotationForm')?.addEventListener('submit', async function (e) {
    e.preventDefault();
    const btn = document.getElementById('btnSaveQuotation');
    btn.disabled = true;
    const data = Object.fromEntries(new FormData(this).entries());
    data.items = [];
    document.querySelectorAll('#qtItemsBody tr').forEach(tr => {
        const name = tr.querySelector('.qt-item-name').value.trim();
        if (!name) return;
        data.items.push({
            item_name: name,
            quantity: tr.querySelector('.qt-qty').value,
            unit_price: tr.querySelector('.qt-price').value,
            discount_percent: tr.querySelector('.qt-disc').value,
            gst_percent: tr.querySelector('.qt-gst').value
        });
    });

    try {
        const res = await Glopixcel.apiFetch('/api/quotations', {
            method: 'POST',
            body: JSON.stringify(data)
        });
        if (!res.ok || !res.data?.success) {
            alert(res.data?.message || 'Failed to create quotation.');
            btn.disabled = false;
            return;
        }
        window.location.href = '/quotations/view/' + res.data.data.quotation.id;
    } catch (err) {
        alert('Network error creating quotation.');
        btn.disabled = false;
    }
});

const dl = document.createElement('datalist');
dl.id = 'qtProdList';
productDatalist.forEach(p => {
    const opt = document.createElement('option');
    opt.value = p;
    dl.appendChild(opt);
});
document.body.appendChild(dl);
addQtRow(productDatalist[0] || '', 1, 0, 0, 18);
</script>
<?= $this->endSection() ?>
