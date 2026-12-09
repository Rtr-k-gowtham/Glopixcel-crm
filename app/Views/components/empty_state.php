<div class="glx-empty-state">
    <i data-lucide="<?= esc($icon ?? 'inbox') ?>" style="width:28px;height:28px;color:var(--glx-text-muted);" class="mb-2"></i>
    <div class="fw-semibold" style="font-size:13px;color:var(--glx-text);"><?= esc($title ?? 'No records found') ?></div>
    <?php if (! empty($message)): ?>
        <div class="glx-helper-text mt-1"><?= esc($message) ?></div>
    <?php endif; ?>
</div>
