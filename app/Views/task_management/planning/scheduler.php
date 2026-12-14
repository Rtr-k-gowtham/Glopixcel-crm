<?= $this->extend('layouts/app') ?>

<?= $this->section('content') ?>
<div class="glx-page-header">
    <div>
        <h1 class="glx-page-title">Employee Scheduler</h1>
        <p class="glx-page-subtitle">Resource allocation grid with holiday, leave &amp; capacity warnings</p>
    </div>
    <form method="get" class="d-flex gap-2 align-items-center">
        <input type="date" name="start_date" class="form-control form-control-sm" value="<?= esc($startDate) ?>">
        <input type="date" name="end_date" class="form-control form-control-sm" value="<?= esc($endDate) ?>">
        <select name="department_id" class="form-select form-select-sm">
            <option value="">All Departments</option>
            <?php foreach ($departments as $d): ?>
                <option value="<?= (int) $d['id'] ?>" <?= (string) ($deptId ?? '') === (string) $d['id'] ? 'selected' : '' ?>><?= esc($d['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Load</button>
    </form>
</div>

<?php
$days = [];
$cur = strtotime($startDate);
$endTs = strtotime($endDate);
while ($cur <= $endTs && count($days) < 14) {
    $days[] = date('Y-m-d', $cur);
    $cur = strtotime('+1 day', $cur);
}
$holidayMap = array_column($holidays, 'name', 'holiday_date');
?>

<div class="glx-card">
    <div class="glx-table-wrap">
        <table class="table table-bordered align-middle mb-0" style="font-size:11.5px;">
            <thead>
                <tr>
                    <th style="min-width:190px;">Employee &amp; Capacity</th>
                    <?php foreach ($days as $d): ?>
                        <th class="text-center" style="min-width:125px;">
                            <?= date('D, d M', strtotime($d)) ?>
                            <?php if (isset($holidayMap[$d])): ?><div class="text-danger" style="font-size:10px;"><?= esc($holidayMap[$d]) ?></div><?php endif; ?>
                        </th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($workload as $emp):
                    $uid = (int) $emp['user_id'];
                    $empLeaves = array_filter($leaves, static fn ($l) => (int) $l['user_id'] === $uid);
                ?>
                <tr>
                    <td>
                        <div class="fw-semibold"><?= esc($emp['name']) ?></div>
                        <div class="glx-helper-text"><?= esc($emp['department_name']) ?> · <?= esc((string) $emp['workload_pct']) ?>%</div>
                    </td>
                    <?php foreach ($days as $d):
                        $onLeave = false;
                        foreach ($empLeaves as $lv) {
                            if ($d >= $lv['start_date'] && $d <= $lv['end_date']) { $onLeave = true; break; }
                        }
                        $dayTasks = array_filter($tasks, static function ($t) use ($uid, $d): bool {
                            if ((int) ($t['primary_assignee_id'] ?? 0) !== $uid) return false;
                            $s = $t['planned_start_date'] ?: $t['due_date'];
                            $e = $t['due_date'] ?: $s;
                            return $s && $d >= $s && $d <= $e;
                        });
                    ?>
                    <td class="align-top p-1 <?= $onLeave ? 'bg-warning-subtle' : '' ?>">
                        <?php if ($onLeave): ?><span class="glx-badge glx-badge-warning mb-1">On Leave</span><?php endif; ?>
                        <?php foreach ($dayTasks as $dt): ?>
                        <a href="/tasks/<?= (int) $dt['id'] ?>" class="d-block p-1 mb-1 rounded text-decoration-none" style="background:var(--glx-primary-light);color:var(--glx-primary);font-size:11px;">
                            <strong><?= esc($dt['task_code']) ?></strong> <?= esc(mb_strimwidth($dt['title'], 0, 22, '...')) ?>
                        </a>
                        <?php endforeach; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->endSection() ?>
