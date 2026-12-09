<div class="offcanvas offcanvas-end glx-offcanvas-compact" tabindex="-1" id="<?= esc($drawerId) ?>" aria-labelledby="<?= esc($drawerId) ?>Label">
    <div class="offcanvas-header border-bottom py-2 px-3">
        <h5 class="offcanvas-title glx-section-title" id="<?= esc($drawerId) ?>Label"><?= esc($drawerTitle ?? '') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body p-3">
        <?= $drawerBody ?? '' ?>
    </div>
</div>
