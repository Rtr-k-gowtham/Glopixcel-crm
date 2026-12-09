<?php
$label = (string) ($label ?? '');
$color = (string) ($color ?? '');
$variant = (string) ($variant ?? 'neutral');
$style = '';
if ($color !== '') {
    $style = sprintf('background-color: %1$s18; color: %1$s; border: 1px solid %1$s44;', esc($color));
}
?>
<span class="glx-badge <?= $style === '' ? 'glx-badge-' . esc($variant) : '' ?>" <?= $style !== '' ? 'style="' . $style . '"' : '' ?>>
    <?= esc($label) ?>
</span>
