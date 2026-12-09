<div class="glx-card mb-3">
    <div class="glx-card-header">
        <div>
            <h2 class="glx-section-title"><?= esc($sectionTitle) ?></h2>
            <?php if (! empty($sectionSubtitle)): ?>
                <div class="glx-helper-text"><?= esc($sectionSubtitle) ?></div>
            <?php endif; ?>
        </div>
        <?php if (! empty($sectionBadge)): ?>
            <span class="glx-badge glx-badge-neutral"><?= esc($sectionBadge) ?></span>
        <?php endif; ?>
    </div>
    <div class="glx-card-body">
        <?= $content ?? '' ?>
    </div>
</div>
