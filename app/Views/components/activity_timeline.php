<?php if (empty($activities)): ?>
    <?= view('components/empty_state', ['icon' => 'history', 'title' => 'No activity recorded yet', 'message' => 'Actions taken on this record will appear chronologically.']) ?>
<?php else: ?>
    <ul class="glx-timeline">
        <?php foreach ($activities as $act): ?>
            <li class="glx-timeline-item">
                <span class="glx-timeline-dot"></span>
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div style="font-size:12.5px; color: var(--glx-text);"><?= esc($act['description']) ?></div>
                    <span class="glx-helper-text text-nowrap"><?= esc(crm_format_date($act['created_at'] ?? null, 'd M, h:i A')) ?></span>
                </div>
                <div class="glx-helper-text">
                    By <?= esc($act['user_name'] ?? 'System') ?> &middot; <?= esc(ucfirst((string) ($act['module'] ?? 'crm'))) ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
