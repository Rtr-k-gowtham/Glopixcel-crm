<?php
$mPath = '/' . trim(service('uri')->getPath(), '/');
$mUser = crm_current_user();
?>
<ul class="nav glx-tabs mb-3 px-2 pt-1 bg-white border rounded">
    <li class="nav-item">
        <a class="nav-link <?= ($mPath === '/meetings' || $mPath === '/meetings/list') ? 'active' : '' ?>" href="/meetings">All Meetings</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $mPath === '/meetings/dashboard' ? 'active' : '' ?>" href="/meetings/dashboard">Overview</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $mPath === '/meetings/calendar' ? 'active' : '' ?>" href="/meetings/calendar">Calendar</a>
    </li>
    <?php if ($mUser?->can('meetings.reports')): ?>
    <li class="nav-item">
        <a class="nav-link <?= $mPath === '/meetings/reports' ? 'active' : '' ?>" href="/meetings/reports">Reports</a>
    </li>
    <?php endif; ?>
    <?php if ($mUser?->can('meetings.settings')): ?>
    <li class="nav-item">
        <a class="nav-link <?= $mPath === '/automation/meetings' ? 'active' : '' ?>" href="/automation/meetings">Automation</a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= ($mPath === '/integrations/google-meet' || $mPath === '/meetings/settings') ? 'active' : '' ?>" href="/integrations/google-meet">Google Meet &amp; WA Settings</a>
    </li>
    <?php endif; ?>
</ul>
