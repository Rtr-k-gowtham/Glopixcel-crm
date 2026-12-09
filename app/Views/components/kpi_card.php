<div class="glx-kpi-card">
    <div class="glx-kpi-top">
        <span class="glx-kpi-label"><?= esc($label) ?></span>
        <span class="glx-kpi-icon" style="background-color: <?= esc($iconBg ?? '#F5EDFC') ?>; color: <?= esc($iconColor ?? '#9224CC') ?>;">
            <i data-lucide="<?= esc($icon ?? 'activity') ?>"></i>
        </span>
    </div>
    <div class="d-flex align-items-baseline justify-content-between">
        <span class="glx-kpi-value" <?= ! empty($id) ? 'id="' . esc($id) . '"' : '' ?>><?= esc((string) ($value ?? 0)) ?></span>
        <?php if (! empty($sub)): ?>
            <span class="glx-kpi-sub"><?= esc($sub) ?></span>
        <?php endif; ?>
    </div>
</div>
