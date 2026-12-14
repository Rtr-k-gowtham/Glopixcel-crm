<?php
$dealStages = model(\App\Models\DealStageModel::class)
    ->where('is_active', 1)
    ->where('is_won', 0)
    ->where('is_lost', 0)
    ->orderBy('sort_order', 'ASC')
    ->findAll();
$dealUsers  = $users ?? model(\App\Models\UserModel::class)->getActiveAssignees();
$currUserId = (int) (auth('session')->id() ?? 0);
?>
<div class="modal fade" id="convertToDealModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title">Convert Lead to Deal</h5>
                    <div class="glx-helper-text" id="convLeadBadgeLabel"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="convertToDealForm">
                <input type="hidden" name="lead_id" id="convLeadId">
                <div class="modal-body">
                    <div class="row g-2 mb-2">
                        <div class="col-md-8">
                            <label class="form-label">Deal Title <span class="text-danger">*</span></label>
                            <input type="text" name="title" id="convDealTitle" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Estimated Deal Value (&#8377;) <span class="text-danger">*</span></label>
                            <input type="number" name="deal_value" id="convDealValue" class="form-control" min="0" step="0.01" value="0" required>
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-md-4">
                            <label class="form-label">Initial Pipeline Stage</label>
                            <select name="stage_id" id="convStageId" class="form-select">
                                <?php foreach ($dealStages as $st): ?>
                                    <option value="<?= (int) $st['id'] ?>"><?= esc($st['name']) ?> (<?= (int) $st['probability'] ?>%)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Expected Close Date</label>
                            <input type="date" name="expected_close_date" id="convCloseDate" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Assigned Owner</label>
                            <select name="owner_id" id="convOwnerId" class="form-select">
                                <?php foreach ($dealUsers as $u): ?>
                                    <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === $currUserId ? 'selected' : '' ?>>
                                        <?= esc($u['full_name'] ?: $u['username']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="p-2 border rounded bg-light-subtle mb-2">
                        <div class="fw-semibold mb-1" style="font-size:11.5px;color:var(--glx-text-secondary);">Pre-filled Lead Details</div>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <label class="form-label">Company Name</label>
                                <input type="text" name="company_name" id="convCompany" class="form-control form-control-sm" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Contact Person</label>
                                <input type="text" name="contact_person" id="convContact" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Phone Number</label>
                                <input type="text" name="phone_number" id="convPhone" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Email ID</label>
                                <input type="email" name="email" id="convEmail" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">State / District</label>
                                <input type="text" id="convLocationDisplay" class="form-control form-control-sm" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Product / Volume / Meeting</label>
                                <input type="text" id="convMetaDisplay" class="form-control form-control-sm" readonly>
                            </div>
                        </div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label">Deal Notes</label>
                        <textarea name="notes" id="convNotes" class="form-control" style="min-height:60px;" placeholder="Commercial notes, requirements, or next steps..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnConfirmConvert">
                        <i data-lucide="arrow-right-circle"></i> Convert to Deal
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
    const modalEl = document.getElementById('convertToDealModal');
    if (!modalEl) return;

    window.GlopixcelConvertLead = function (leadData, onSuccess) {
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        const form = document.getElementById('convertToDealForm');
        form.reset();
        if (window.Glopixcel?.clearFormErrors) Glopixcel.clearFormErrors(form);

        document.getElementById('convLeadId').value = leadData.id || '';
        document.getElementById('convLeadBadgeLabel').textContent = (leadData.lead_code || '') + ' — ' + (leadData.company_name || '');
        const prodPart = leadData.product_name ? (' - ' + leadData.product_name) : '';
        document.getElementById('convDealTitle').value = (leadData.company_name || '') + prodPart;
        document.getElementById('convDealValue').value = '0';
        document.getElementById('convCompany').value = leadData.company_name || '';
        document.getElementById('convContact').value = leadData.contact_person || '';
        document.getElementById('convPhone').value = leadData.phone_number || '';
        document.getElementById('convEmail').value = leadData.email || '';
        document.getElementById('convLocationDisplay').value = [leadData.state_name, leadData.district_name].filter(Boolean).join(' / ') || '-';
        document.getElementById('convMetaDisplay').value = [leadData.product_name, leadData.volume_name, leadData.meeting_type].filter(Boolean).join(' · ') || '-';
        document.getElementById('convNotes').value = leadData.latest_note || '';

        if (leadData.assigned_user_id) {
            const ownerSel = document.getElementById('convOwnerId');
            if (ownerSel.querySelector('option[value="' + leadData.assigned_user_id + '"]')) {
                ownerSel.value = String(leadData.assigned_user_id);
            }
        }

        const defClose = new Date();
        defClose.setDate(defClose.getDate() + 14);
        document.getElementById('convCloseDate').value = defClose.toISOString().slice(0, 10);

        form.onsubmit = async function (e) {
            e.preventDefault();
            const btn = document.getElementById('btnConfirmConvert');
            btn.disabled = true;
            const payload = Object.fromEntries(new FormData(form).entries());
            const res = await Glopixcel.apiFetch('/api/leads/' + payload.lead_id + '/convert', {
                method: 'POST',
                body: JSON.stringify(payload)
            });
            btn.disabled = false;
            if (res.ok && res.data?.success) {
                modal.hide();
                Glopixcel.toast(res.data.message, 'success');
                if (typeof onSuccess === 'function') {
                    onSuccess(res.data.data);
                } else if (res.data.data?.deal?.id) {
                    window.location.href = '/deals/view/' + res.data.data.deal.id;
                }
            } else {
                if (res.data?.errors) Glopixcel.showFormErrors(form, res.data.errors);
                Glopixcel.toast(res.data?.message || 'Unable to convert lead.', 'error');
            }
        };

        modal.show();
    };
})();
</script>
