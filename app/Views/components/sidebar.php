<?php
$uri          = service('uri');
$path         = '/' . trim($uri->getPath(), '/');
$user         = crm_current_user();
$isMasters    = str_starts_with($path, '/masters');
$canImport    = $user?->can('crm.import') ?? false;
$canUsers     = $user?->can('users.manage') ?? false;
$canMasters   = $user?->can('masters.manage') ?? false;
$canTmView    = $user?->can('tm.view') ?? false;
$canTmApprove = $user?->can('tm.approve') ?? false;
$canTmReports = $user?->can('tm.reports') ?? false;
$canTmSet     = $user?->can('tm.settings') ?? false;
$canTmAuto    = $user?->can('tm.automation') ?? false;
$canTmArchive = $user?->can('tm.archive') ?? false;
$canTmTs      = $user?->can('tm.timesheets') ?? false;
$isTmProjects = str_starts_with($path, '/projects') || str_starts_with($path, '/milestones');
$isTmTasks    = str_starts_with($path, '/tasks') || str_starts_with($path, '/tm/recurrence');
$isTmPlanning = str_starts_with($path, '/calendar') || str_starts_with($path, '/tm/gantt') || str_starts_with($path, '/tm/scheduler') || str_starts_with($path, '/workload');
$isTmTime     = str_starts_with($path, '/tm/timesheets');
$isTmWorkspace= str_starts_with($path, '/tm/workspace');
$isTmSection  = str_starts_with($path, '/tm') || $isTmProjects || $isTmTasks || $isTmPlanning;
$isCrmSection = ! $isTmSection && ! str_starts_with($path, '/users') && ! str_starts_with($path, '/integrations') && ! str_starts_with($path, '/settings');
?>
<aside class="glx-sidebar" id="glxSidebar">
    <div class="glx-sidebar-brand">
        <a href="/dashboard" class="glx-brand-link" title="Glopixcel CRM">
            <img src="/assets/images/glopixcel-logo-wordmark.png" alt="Glopixcel" class="glx-brand-wordmark">
            <img src="/assets/images/glopixcel-mark.png" alt="Glopixcel" class="glx-brand-mark">
        </a>
    </div>

    <nav class="glx-sidebar-nav" aria-label="Primary Navigation">
        <!-- 1. CRM Module -->
        <div class="glx-nav-group-label">1. CRM Module</div>
        <div>
            <button type="button"
                    class="glx-nav-item glx-nav-parent <?= $isCrmSection ? 'active' : '' ?>"
                    data-bs-toggle="collapse"
                    data-bs-target="#glxCrmModuleSub"
                    aria-expanded="<?= $isCrmSection ? 'true' : 'false' ?>"
                    title="CRM Module">
                <i data-lucide="users"></i>
                <span class="glx-nav-text">CRM Module</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isCrmSection ? 'show' : '' ?>" id="glxCrmModuleSub">
                <a href="/dashboard" class="glx-nav-subitem <?= $path === '/dashboard' ? 'active' : '' ?>">Dashboard</a>
                <a href="/leads" class="glx-nav-subitem <?= str_starts_with($path, '/leads') ? 'active' : '' ?>">Lead Management</a>
                <a href="/deals" class="glx-nav-subitem <?= str_starts_with($path, '/deals') ? 'active' : '' ?>">Deals &amp; Pipeline</a>
                <a href="/follow-ups" class="glx-nav-subitem <?= str_starts_with($path, '/follow-ups') ? 'active' : '' ?>">Follow-ups</a>
                <a href="/meetings" class="glx-nav-subitem <?= str_starts_with($path, '/meetings') ? 'active' : '' ?>">Meetings</a>
                <?php if ($canImport): ?>
                <a href="/bulk-upload" class="glx-nav-subitem <?= (str_starts_with($path, '/bulk-upload') || str_starts_with($path, '/smart-import')) ? 'active' : '' ?>">Smart Import</a>
                <?php endif; ?>
                <a href="/reports" class="glx-nav-subitem <?= str_starts_with($path, '/reports') ? 'active' : '' ?>">CRM Reports</a>
                <?php if ($canMasters): ?>
                <a href="/masters/lead-types" class="glx-nav-subitem <?= $path === '/masters/lead-types' ? 'active' : '' ?>">Lead Type Master</a>
                <a href="/masters/volumes" class="glx-nav-subitem <?= $path === '/masters/volumes' ? 'active' : '' ?>">Volume Master</a>
                <a href="/masters/products" class="glx-nav-subitem <?= $path === '/masters/products' ? 'active' : '' ?>">Product Master</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- 2. Task Management -->
        <?php if ($canTmView): ?>
        <div class="glx-nav-group-label mt-2">2. Task Management</div>
        <div>
            <button type="button"
                    class="glx-nav-item glx-nav-parent <?= $isTmSection ? 'active' : '' ?>"
                    data-bs-toggle="collapse"
                    data-bs-target="#glxTmModuleSub"
                    aria-expanded="<?= $isTmSection ? 'true' : 'false' ?>"
                    title="Task Management">
                <i data-lucide="check-square"></i>
                <span class="glx-nav-text">Task Management</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isTmSection ? 'show' : '' ?>" id="glxTmModuleSub">
                <a href="/tm/dashboard" class="glx-nav-subitem <?= str_starts_with($path, '/tm/dashboard') ? 'active' : '' ?>">Overview</a>
                <a href="/tm/workspace?tab=today" class="glx-nav-subitem <?= $isTmWorkspace ? 'active' : '' ?>">My Workspace</a>
                <a href="/projects" class="glx-nav-subitem <?= str_starts_with($path, '/projects') ? 'active' : '' ?>">Projects</a>
                <a href="/milestones" class="glx-nav-subitem <?= str_starts_with($path, '/milestones') ? 'active' : '' ?>">Milestones</a>
                <a href="/tasks" class="glx-nav-subitem <?= $path === '/tasks' ? 'active' : '' ?>">All Tasks</a>
                <a href="/tasks?view=kanban" class="glx-nav-subitem">Task Kanban</a>
                <a href="/tm/recurrence" class="glx-nav-subitem <?= str_starts_with($path, '/tm/recurrence') ? 'active' : '' ?>">Recurring Tasks</a>
                <a href="/calendar" class="glx-nav-subitem <?= str_starts_with($path, '/calendar') ? 'active' : '' ?>">Calendar</a>
                <a href="/tm/gantt" class="glx-nav-subitem <?= str_starts_with($path, '/tm/gantt') ? 'active' : '' ?>">Gantt Chart</a>
                <a href="/tm/scheduler" class="glx-nav-subitem <?= str_starts_with($path, '/tm/scheduler') ? 'active' : '' ?>">Employee Scheduler</a>
                <a href="/workload" class="glx-nav-subitem <?= str_starts_with($path, '/workload') ? 'active' : '' ?>">Team Workload</a>
                <?php if ($canTmTs): ?>
                <a href="/tm/timesheets?scope=mine" class="glx-nav-subitem <?= $isTmTime ? 'active' : '' ?>">Timesheets</a>
                <?php endif; ?>
                <?php if ($canTmApprove): ?>
                <a href="/tm/approvals" class="glx-nav-subitem <?= str_starts_with($path, '/tm/approvals') ? 'active' : '' ?>">Approvals</a>
                <?php endif; ?>
                <a href="/tm/templates" class="glx-nav-subitem <?= str_starts_with($path, '/tm/templates') ? 'active' : '' ?>">Templates</a>
                <?php if ($canTmAuto): ?>
                <a href="/tm/automation" class="glx-nav-subitem <?= str_starts_with($path, '/tm/automation') ? 'active' : '' ?>">Automation</a>
                <?php endif; ?>
                <?php if ($canTmReports): ?>
                <a href="/tm/reports" class="glx-nav-subitem <?= str_starts_with($path, '/tm/reports') ? 'active' : '' ?>">TM Reports</a>
                <?php endif; ?>
                <?php if ($canTmSet): ?>
                <a href="/tm/settings" class="glx-nav-subitem <?= str_starts_with($path, '/tm/settings') ? 'active' : '' ?>">TM Settings</a>
                <?php endif; ?>
                <?php if ($canTmArchive): ?>
                <a href="/tm/archive" class="glx-nav-subitem <?= str_starts_with($path, '/tm/archive') ? 'active' : '' ?>">Archive</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- System & Administration -->
        <div class="glx-nav-group-label mt-2">Administration</div>

        <?php if ($canUsers): ?>
        <a href="/users" class="glx-nav-item <?= str_starts_with($path, '/users') ? 'active' : '' ?>" title="User Management">
            <i data-lucide="shield-check"></i>
            <span class="glx-nav-text">User Management</span>
        </a>
        <?php endif; ?>

        <?php if ($canMasters): ?>
        <a href="/integrations" class="glx-nav-item <?= str_starts_with($path, '/integrations') ? 'active' : '' ?>" title="Integrations">
            <i data-lucide="plug"></i>
            <span class="glx-nav-text">Integrations</span>
        </a>
        <a href="/settings" class="glx-nav-item <?= str_starts_with($path, '/settings') ? 'active' : '' ?>" title="Settings">
            <i data-lucide="settings"></i>
            <span class="glx-nav-text">Settings</span>
        </a>
        <?php endif; ?>
    </nav>

    <div class="glx-sidebar-footer">
        <a href="/profile" class="glx-sidebar-user mb-1" title="My Profile">
            <span class="glx-avatar"><?= esc($user?->getInitials() ?? 'U') ?></span>
            <div class="glx-sidebar-user-meta">
                <div class="glx-sidebar-user-name"><?= esc($user?->getDisplayName() ?? 'User') ?></div>
                <div class="glx-sidebar-user-role"><?= esc($user?->getPrimaryRoleTitle() ?? '') ?></div>
            </div>
        </a>
        <a href="/logout" class="glx-nav-item text-danger" style="height:30px;" title="Sign Out">
            <i data-lucide="log-out"></i>
            <span class="glx-nav-text glx-logout-label">Logout</span>
        </a>
    </div>
</aside>
