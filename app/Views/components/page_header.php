<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title"><?= esc($pageTitle ?? $title ?? '') ?></h1>
        <?php if (! empty($pageSubtitle)): ?>
            <p class="glx-page-subtitle"><?= esc($pageSubtitle) ?></p>
        <?php endif; ?>
    </div>
    <?php if (! empty($headerActions)): ?>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?= $headerActions ?>
        </div>
    <?php endif; ?>
</div>
