<nav aria-label="breadcrumb">
    <ol class="glx-breadcrumb">
        <li><a href="/dashboard">Glopixcel CRM</a></li>
        <?php foreach (($breadcrumbs ?? []) as $crumb): ?>
            <li aria-hidden="true" style="color: var(--glx-text-muted);">/</li>
            <?php if (! empty($crumb['url'])): ?>
                <li><a href="<?= esc($crumb['url']) ?>"><?= esc($crumb['label']) ?></a></li>
            <?php else: ?>
                <li class="active"><?= esc($crumb['label']) ?></li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ol>
</nav>
