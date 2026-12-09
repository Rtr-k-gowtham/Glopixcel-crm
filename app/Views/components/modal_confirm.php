<div class="modal fade glx-modal-compact" id="<?= esc($modalId ?? 'glxConfirmModal') ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= esc($modalTitle ?? 'Confirm Action') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-0" style="font-size:13px;"><?= esc($modalBody ?? 'Are you sure you want to proceed?') ?></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" id="<?= esc($confirmBtnId ?? 'glxConfirmModalBtn') ?>">Confirm</button>
            </div>
        </div>
    </div>
</div>
