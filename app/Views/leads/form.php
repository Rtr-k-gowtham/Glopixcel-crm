<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<?php
$isEdit = ($mode ?? 'create') === 'edit';
$lead   = $lead ?? [];
?>

<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title"><?= $isEdit ? 'Edit Lead — ' . esc($lead['lead_code']) : 'New Lead Entry' ?></h1>
        <p class="glx-page-subtitle">
            <?= $isEdit ? 'Update company classification, contact details, and regional assignment.' : 'Capture company profile, classification, and initial follow-up schedule.' ?>
        </p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="<?= $isEdit ? '/leads/view/' . (int) $lead['id'] : '/leads' ?>" class="btn btn-outline-secondary">
            <i data-lucide="arrow-left"></i> Back
        </a>
    </div>
</div>

<form id="glxLeadForm" novalidate>
    <!-- Section A: Company Information (3 fields per row) -->
    <div class="glx-card mb-3">
        <div class="glx-card-header">
            <h2 class="glx-section-title">Section A — Company Information</h2>
            <?php if ($isEdit): ?>
                <span class="glx-badge glx-badge-primary"><?= esc($lead['lead_code']) ?></span>
            <?php else: ?>
                <span class="glx-helper-text">Lead ID auto-generated on save (e.g. GLX-LD-00001)</span>
            <?php endif; ?>
        </div>
        <div class="glx-card-body">
            <div class="row g-2 mb-2">
                <div class="col-md-4">
                    <label class="form-label">Company Name <span class="text-danger">*</span></label>
                    <input type="text" name="company_name" class="form-control" value="<?= esc($lead['company_name'] ?? '') ?>" placeholder="Enter company name" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Phone Number <span class="text-danger">*</span></label>
                    <input type="text" name="phone_number" class="form-control" value="<?= esc($lead['phone_number'] ?? '') ?>" placeholder="+91 98XXXXXXXX" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Contact Person</label>
                    <input type="text" name="contact_person" class="form-control" value="<?= esc($lead['contact_person'] ?? '') ?>" placeholder="Primary decision maker">
                </div>
            </div>
            <div class="row g-2">
                <div class="col-md-4">
                    <label class="form-label">Email ID</label>
                    <input type="email" name="email" class="form-control" value="<?= esc($lead['email'] ?? '') ?>" placeholder="contact@company.com">
                </div>
                <div class="col-md-4">
                    <label class="form-label">State</label>
                    <select name="state_id" id="leadStateSelect" class="form-select glx-select2" data-allow-clear="true" data-placeholder="Search State">
                        <option value="">Select State</option>
                        <?php foreach ($states as $st): ?>
                            <option value="<?= (int) $st['id'] ?>" <?= (string) ($lead['state_id'] ?? '') === (string) $st['id'] ? 'selected' : '' ?>>
                                <?= esc($st['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">District</label>
                    <select name="district_id" id="leadDistrictSelect" class="form-select glx-select2" data-allow-clear="true" data-placeholder="Select District">
                        <option value="">Select District</option>
                        <?php foreach ($districts as $dist): ?>
                            <option value="<?= (int) $dist['id'] ?>" <?= (string) ($lead['district_id'] ?? '') === (string) $dist['id'] ? 'selected' : '' ?>>
                                <?= esc($dist['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Section B: Lead Classification (4 fields in one row) -->
    <div class="glx-card mb-3">
        <div class="glx-card-header">
            <h2 class="glx-section-title">Section B — Lead Classification</h2>
        </div>
        <div class="glx-card-body">
            <div class="row g-2">
                <div class="col-md-3">
                    <label class="form-label">Lead Type <span class="text-danger">*</span></label>
                    <select name="lead_type_id" class="form-select glx-select2" data-placeholder="Select Lead Type" required>
                        <option value="">Select Lead Type</option>
                        <?php foreach ($leadTypes as $lt): ?>
                            <option value="<?= (int) $lt['id'] ?>" <?= (string) ($lead['lead_type_id'] ?? '') === (string) $lt['id'] ? 'selected' : '' ?>>
                                <?= esc($lt['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Meeting Type</label>
                    <select name="meeting_type" class="form-select glx-select2" data-placeholder="Select Meeting Type">
                        <option value="Online" <?= ($lead['meeting_type'] ?? 'Online') === 'Online' ? 'selected' : '' ?>>Online</option>
                        <option value="Offline" <?= ($lead['meeting_type'] ?? '') === 'Offline' ? 'selected' : '' ?>>Offline</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Volume</label>
                    <select name="volume_id" class="form-select glx-select2" data-allow-clear="true" data-placeholder="Select Volume">
                        <option value="">Select Volume</option>
                        <?php foreach ($volumes as $v): ?>
                            <option value="<?= (int) $v['id'] ?>" <?= (string) ($lead['volume_id'] ?? '') === (string) $v['id'] ? 'selected' : '' ?>>
                                <?= esc($v['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Product</label>
                    <select name="product_id" class="form-select glx-select2" data-allow-clear="true" data-placeholder="Select Product">
                        <option value="">Select Product</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= (int) $p['id'] ?>" <?= (string) ($lead['product_id'] ?? '') === (string) $p['id'] ? 'selected' : '' ?>>
                                <?= esc($p['name']) ?> (<?= esc($p['product_code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Section C: Follow-up Information -->
    <div class="glx-card mb-3">
        <div class="glx-card-header">
            <h2 class="glx-section-title">Section C — Follow-up Information</h2>
            <span class="glx-helper-text"><?= $isEdit ? 'Assign primary lead owner' : 'Optional initial follow-up & notes' ?></span>
        </div>
        <div class="glx-card-body">
            <div class="row g-2 mb-2">
                <?php if (! $isEdit): ?>
                <div class="col-md-3">
                    <label class="form-label">Follow-up Date</label>
                    <input type="text" name="follow_up_date" class="form-control glx-datepicker" placeholder="YYYY-MM-DD">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Follow-up Time</label>
                    <input type="text" name="follow_up_time" class="form-control glx-timepicker" placeholder="HH:MM">
                </div>
                <?php endif; ?>
                <div class="col-md-3">
                    <label class="form-label">Assigned User</label>
                    <select name="assigned_user_id" class="form-select glx-select2" data-placeholder="Select Owner">
                        <?php foreach ($users as $u): ?>
                            <?php $selUid = $lead['assigned_user_id'] ?? auth('session')->id(); ?>
                            <option value="<?= (int) $u['id'] ?>" <?= (string) $selUid === (string) $u['id'] ? 'selected' : '' ?>>
                                <?= esc($u['full_name'] ?: $u['username']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (! $isEdit): ?>
                <div class="col-md-3">
                    <label class="form-label">Follow-up Status</label>
                    <select name="follow_up_status" class="form-select">
                        <option value="Pending">Pending</option>
                        <option value="Completed">Completed</option>
                    </select>
                </div>
                <?php endif; ?>
            </div>
            <?php if (! $isEdit): ?>
            <div>
                <label class="form-label">Notes</label>
                <textarea name="notes" class="form-control" style="height:86px;" placeholder="Enter initial discussion notes, requirements, or call summary..."></textarea>
            </div>
            <?php endif; ?>
        </div>

        <div class="glx-card-footer d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <a href="<?= $isEdit ? '/leads/view/' . (int) $lead['id'] : '/leads' ?>" class="btn btn-outline-secondary">Cancel</a>
                <button type="reset" class="btn btn-outline-secondary ms-1" id="btnResetLeadForm">Reset</button>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (! $isEdit): ?>
                <button type="button" class="btn btn-soft-primary" id="btnSaveAddAnother">
                    <i data-lucide="plus-circle"></i> Save &amp; Add Another
                </button>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary" id="btnSaveLead">
                    <i data-lucide="check"></i> <?= $isEdit ? 'Update Lead' : 'Save Lead' ?>
                </button>
            </div>
        </div>
    </div>
</form>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
(function () {
    const isEdit = <?= $isEdit ? 'true' : 'false' ?>;
    const leadId = <?= $isEdit ? (int) $lead['id'] : 0 ?>;
    const form = document.getElementById('glxLeadForm');
    let isSubmitting = false;

    $('#leadStateSelect').on('change', function () {
        Glopixcel.loadDistricts(this.value, '#leadDistrictSelect');
    });

    document.getElementById('btnResetLeadForm').addEventListener('click', function () {
        setTimeout(() => {
            $('.glx-select2').trigger('change');
            Glopixcel.clearFormErrors(form);
        }, 10);
    });

    async function submitLead(addAnother = false, confirmDuplicate = false) {
        if (isSubmitting) return;
        isSubmitting = true;
        Glopixcel.clearFormErrors(form);

        const saveBtn = document.getElementById('btnSaveLead');
        const addBtn = document.getElementById('btnSaveAddAnother');
        if (saveBtn) saveBtn.disabled = true;
        if (addBtn) addBtn.disabled = true;

        const payload = Object.fromEntries(new FormData(form).entries());
        if (confirmDuplicate) {
            payload.confirm_duplicate = 1;
        }

        const url = isEdit ? ('/api/leads/' + leadId) : '/api/leads';
        const method = isEdit ? 'PUT' : 'POST';

        try {
            const res = await Glopixcel.apiFetch(url, { method, body: JSON.stringify(payload) });

            if (res.status === 409 && res.data && res.data.duplicate_warning) {
                isSubmitting = false;
                if (saveBtn) saveBtn.disabled = false;
                if (addBtn) addBtn.disabled = false;

                const conf = await Swal.fire({
                    title: 'Duplicate Phone Number',
                    text: res.data.message,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#9224CC',
                    confirmButtonText: 'Save Anyway',
                    heightAuto: false
                });
                if (conf.isConfirmed) {
                    return submitLead(addAnother, true);
                }
                return;
            }

            if (res.ok && res.data?.success) {
                Glopixcel.toast(res.data.message, 'success');
                if (addAnother && !isEdit) {
                    form.reset();
                    $('.glx-select2').val('').trigger('change');
                    isSubmitting = false;
                    if (saveBtn) saveBtn.disabled = false;
                    if (addBtn) addBtn.disabled = false;
                    form.querySelector('[name="company_name"]').focus();
                } else {
                    const targetId = res.data.data?.id || leadId;
                    setTimeout(() => {
                        window.location.href = targetId ? ('/leads/view/' + targetId) : '/leads';
                    }, 450);
                }
            } else {
                Glopixcel.showFormErrors(form, res.data?.errors);
                Glopixcel.toast(res.data?.message || 'Validation failed.', 'error');
                isSubmitting = false;
                if (saveBtn) saveBtn.disabled = false;
                if (addBtn) addBtn.disabled = false;
            }
        } catch (err) {
            Glopixcel.toast('Network error while saving lead.', 'error');
            isSubmitting = false;
            if (saveBtn) saveBtn.disabled = false;
            if (addBtn) addBtn.disabled = false;
        }
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        submitLead(false, false);
    });

    const addAnotherBtn = document.getElementById('btnSaveAddAnother');
    if (addAnotherBtn) {
        addAnotherBtn.addEventListener('click', function () {
            submitLead(true, false);
        });
    }
})();
</script>
<?= $this->endSection() ?>
