<!-- Close Won Confirmation Modal -->
<div class="modal fade glx-modal-compact" id="closeWonModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title text-success">Close Deal as Won</h5>
                    <div class="glx-helper-text" id="closeWonLabel"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="closeWonForm">
                <input type="hidden" name="deal_id" id="wonDealId">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Final Closed Deal Value (&#8377;) <span class="text-danger">*</span></label>
                        <input type="number" name="final_deal_value" id="wonFinalValue" class="form-control" min="0" step="0.01" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Actual Close Date <span class="text-danger">*</span></label>
                        <input type="date" name="actual_close_date" id="wonCloseDate" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">PO / Reference Number</label>
                        <input type="text" name="po_number" class="form-control" placeholder="e.g. PO-2026-104">
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Advance Payment Received (&#8377;)</label>
                        <input type="number" name="advance_amount" class="form-control" min="0" step="0.01" value="0">
                    </div>
                    <div class="alert alert-success py-2 px-2 mt-2 mb-0" style="font-size:11.5px;">
                        Confirming will lock this deal and automatically generate a <strong>Sales Order</strong> for billing.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Confirm Closed Won</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Close Lost Modal -->
<div class="modal fade glx-modal-compact" id="closeLostModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title text-danger">Mark Deal as Closed Lost</h5>
                    <div class="glx-helper-text" id="closeLostLabel"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="closeLostForm">
                <input type="hidden" name="deal_id" id="lostDealId">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Loss Reason <span class="text-danger">*</span></label>
                        <select name="loss_reason" class="form-select" required>
                            <option value="">Select reason...</option>
                            <option value="Price Too High">Price Too High</option>
                            <option value="Competitor Chosen">Competitor Chosen</option>
                            <option value="Budget Delayed">Budget Delayed</option>
                            <option value="No Response">No Response</option>
                            <option value="Requirements Mismatch">Requirements Mismatch</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label class="form-label">Loss Notes</label>
                        <textarea name="loss_notes" class="form-control" style="min-height:70px;" placeholder="Optional context or competitor details..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Confirm Closed Lost</button>
                </div>
            </form>
        </div>
    </div>
</div>
