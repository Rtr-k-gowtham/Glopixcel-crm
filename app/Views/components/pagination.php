<?php if (! empty($pager)): ?>
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-2">
        <div class="glx-helper-text"><?= esc($summary ?? '') ?></div>
        <div><?= $pager ?></div>
    </div>
<?php endif; ?>
