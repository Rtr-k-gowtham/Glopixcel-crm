<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Gantt Timeline</h1>
        <p class="glx-page-subtitle">Visual project, milestone, task dates, progress bars &amp; dependencies</p>
    </div>
    <form method="get" class="d-flex gap-2 align-items-center">
        <select name="project_id" class="form-select form-select-sm" style="width:220px;" onchange="this.form.submit()">
            <option value="">All Projects</option>
            <?php foreach ($projects as $p): ?>
                <option value="<?= (int) $p['id'] ?>" <?= (string) ($projectId ?? '') === (string) $p['id'] ? 'selected' : '' ?>><?= esc($p['project_code'] . ' · ' . $p['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="btn-group btn-group-sm" role="group">
            <button type="button" class="btn btn-outline-secondary active" onclick="tmSetGanttZoom('day', this)">Day</button>
            <button type="button" class="btn btn-outline-secondary" onclick="tmSetGanttZoom('week', this)">Week</button>
            <button type="button" class="btn btn-outline-secondary" onclick="tmSetGanttZoom('month', this)">Month</button>
        </div>
    </form>
</div>

<?php
$dates = [];
$minTs = time();
$maxTs = strtotime('+14 days');
foreach ($ganttTasks as $gt) {
    if (! empty($gt['planned_start_date'])) $minTs = min($minTs, strtotime($gt['planned_start_date']));
    if (! empty($gt['due_date'])) $maxTs = max($maxTs, strtotime($gt['due_date']));
}
$totalDays = max(14, min(45, (int) ceil(($maxTs - $minTs) / 86400) + 2));
for ($i = 0; $i < $totalDays; $i++) {
    $dates[] = date('Y-m-d', strtotime("+{$i} days", $minTs));
}
?>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-bordered align-middle mb-0" id="tmGanttTable" style="font-size:11.5px;">
            <thead>
                <tr>
                    <th style="min-width:250px;position:sticky;left:0;background:#fff;z-index:2;">Task / Project</th>
                    <th style="min-width:110px;">Assignee</th>
                    <?php foreach ($dates as $d): ?>
                        <th class="text-center text-nowrap tm-gantt-col" style="min-width:34px;"><?= date('d M', strtotime($d)) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($ganttTasks as $gt):
                    $st = $gt['planned_start_date'] ?: ($gt['due_date'] ?: date('Y-m-d'));
                    $en = $gt['due_date'] ?: $st;
                ?>
                <tr>
                    <td style="position:sticky;left:0;background:#fff;z-index:1;">
                        <a href="/tasks/<?= (int) $gt['id'] ?>" class="fw-semibold text-decoration-none"><?= esc($gt['task_code']) ?></a>
                        <span class="ms-1"><?= esc($gt['title']) ?></span>
                    </td>
                    <td class="text-nowrap"><?= esc($gt['assignee_name'] ?: '-') ?></td>
                    <?php foreach ($dates as $d):
                        $inBar = ($d >= $st && $d <= $en);
                        $barColor = $gt['status'] === 'Completed' ? '#16A34A' : ($gt['is_overdue'] ? '#DC2626' : '#9224CC');
                    ?>
                    <td class="p-0 text-center tm-gantt-col" title="<?= esc($gt['task_code'] . ': ' . $st . ' -> ' . $en . ' (' . $gt['progress_percent'] . '%)') ?>">
                        <?php if ($inBar): ?>
                            <div style="height:18px;background:<?= $barColor ?>;opacity:0.85;"></div>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
function tmSetGanttZoom(mode, btn) {
    $(btn).siblings().removeClass('active');
    $(btn).addClass('active');
    const w = mode === 'day' ? '44px' : (mode === 'week' ? '26px' : '16px');
    document.querySelectorAll('.tm-gantt-col').forEach(el => { el.style.minWidth = w; });
}
</script>
<?= $this->endSection() ?>
