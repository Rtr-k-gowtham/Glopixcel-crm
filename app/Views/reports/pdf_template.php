<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #25252D; margin: 16px; }
    .header { display: flex; justify-content: space-between; border-bottom: 2px solid #9224CC; padding-bottom: 8px; margin-bottom: 12px; }
    .title { font-size: 15px; font-weight: bold; color: #25252D; margin: 4px 0 0; }
    .meta { font-size: 9px; color: #64748B; margin-top: 3px; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th { background-color: #9224CC; color: #FFFFFF; text-align: left; padding: 6px 7px; font-size: 9.5px; }
    td { border-bottom: 1px solid #E2E8F0; padding: 5px 7px; font-size: 9px; }
    tr:nth-child(even) td { background-color: #F8F9FC; }
</style>
</head>
<body>
<div class="header">
    <?php if (! empty($logoBase64)): ?>
        <img src="<?= $logoBase64 ?>" alt="Glopixcel" style="height:22px;">
    <?php endif; ?>
    <div class="title"><?= esc($title) ?></div>
    <div class="meta">
        Generated: <?= esc($generated) ?> |
        Date Range: <?= esc($meta['date_from'] ?: 'All') ?> to <?= esc($meta['date_to'] ?: 'All') ?> |
        Total Rows: <?= (int) ($meta['count'] ?? count($rows)) ?>
    </div>
</div>

<table>
    <thead>
        <tr>
            <?php foreach ($headers as $h): ?>
                <th><?= esc($h) ?></th>
            <?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($rows)): ?>
            <tr><td colspan="<?= count($headers) ?>" style="text-align:center;">No records found.</td></tr>
        <?php else: ?>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <?php foreach ($row as $cell): ?>
                        <td><?= esc((string) $cell) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>
</body>
</html>
