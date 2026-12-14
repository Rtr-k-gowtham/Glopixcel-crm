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
?>
<aside class="glx-sidebar" id="glxSidebar">
    <div class="glx-sidebar-brand">
        <a href="/dashboard" class="glx-brand-link" title="Glopixcel CRM">
            <img src="/assets/images/glopixcel-logo-wordmark.png" alt="Glopixcel" class="glx-brand-wordmark">
            <img src="/assets/images/glopixcel-mark.png" alt="Glopixcel" class="glx-brand-mark">
        </a>
    </div>

    <nav class="glx-sidebar-nav" aria-label="Primary Navigation">
        <div class="glx-nav-group-label">Workspace</div>

        <a href="/dashboard" class="glx-nav-item <?= $path === '/dashboard' ? 'active' : '' ?>" title="Dashboard">
            <i data-lucide="layout-dashboard"></i>
            <span class="glx-nav-text">Dashboard</span>
        </a>

        <a href="/leads" class="glx-nav-item <?= str_starts_with($path, '/leads') ? 'active' : '' ?>" title="Lead Management">
            <i data-lucide="users"></i>
            <span class="glx-nav-text">Lead Management</span>
        </a>

        <a href="/deals" class="glx-nav-item <?= str_starts_with($path, '/deals') ? 'active' : '' ?>" title="Deals & Pipeline">
            <i data-lucide="briefcase"></i>
            <span class="glx-nav-text">Deals</span>
        </a>

        <a href="/follow-ups" class="glx-nav-item <?= str_starts_with($path, '/follow-ups') ? 'active' : '' ?>" title="Follow-ups">
            <i data-lucide="clock-4"></i>
            <span class="glx-nav-text">Follow-ups</span>
        </a>

        <a href="/meetings" class="glx-nav-item <?= str_starts_with($path, '/meetings') ? 'active' : '' ?>" title="Meetings">
            <i data-lucide="calendar"></i>
            <span class="glx-nav-text">Meetings</span>
        </a>

        <?php if ($canTmView): ?>
        <div class="glx-nav-group-label mt-2">Task Management</div>

        <a href="/tm/dashboard" class="glx-nav-item <?= str_starts_with($path, '/tm/dashboard') ? 'active' : '' ?>" title="TM Overview">
            <i data-lucide="activity"></i>
            <span class="glx-nav-text">Overview</span>
        </a>

        <div>
            <button type="button" class="glx-nav-item glx-nav-parent <?= $isTmWorkspace ? 'active' : '' ?>" data-bs-toggle="collapse" data-bs-target="#glxTmWorkspaceSub" aria-expanded="<?= $isTmWorkspace ? 'true' : 'false' ?>">
                <i data-lucide="inbox"></i>
                <span class="glx-nav-text">My Workspace</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isTmWorkspace ? 'show' : '' ?>" id="glxTmWorkspaceSub">
                <a href="/tm/workspace?tab=today" class="glx-nav-subitem">Today</a>
                <a href="/tm/workspace?tab=upcoming" class="glx-nav-subitem">Upcoming</a>
                <a href="/tm/workspace?tab=overdue" class="glx-nav-subitem">Overdue</a>
                <a href="/tm/workspace?tab=assigned_by_me" class="glx-nav-subitem">Assigned by Me</a>
                <a href="/tm/workspace?tab=following" class="glx-nav-subitem">Following</a>
            </div>
        </div>

        <div>
            <button type="button" class="glx-nav-item glx-nav-parent <?= $isTmProjects ? 'active' : '' ?>" data-bs-toggle="collapse" data-bs-target="#glxTmProjectsSub" aria-expanded="<?= $isTmProjects ? 'true' : 'false' ?>">
                <i data-lucide="folder-kanban"></i>
                <span class="glx-nav-text">Projects</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isTmProjects ? 'show' : '' ?>" id="glxTmProjectsSub">
                <a href="/projects" class="glx-nav-subitem <?= $path === '/projects' ? 'active' : '' ?>">All Projects</a>
                <a href="/projects?status=Active" class="glx-nav-subitem">Active Projects</a>
                <a href="/projects?status=Completed" class="glx-nav-subitem">Completed Projects</a>
                <a href="/milestones" class="glx-nav-subitem <?= $path === '/milestones' ? 'active' : '' ?>">Milestones</a>
            </div>
        </div>

        <div>
            <button type="button" class="glx-nav-item glx-nav-parent <?= $isTmTasks ? 'active' : '' ?>" data-bs-toggle="collapse" data-bs-target="#glxTmTasksSub" aria-expanded="<?= $isTmTasks ? 'true' : 'false' ?>">
                <i data-lucide="check-square"></i>
                <span class="glx-nav-text">Tasks</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isTmTasks ? 'show' : '' ?>" id="glxTmTasksSub">
                <a href="/tasks" class="glx-nav-subitem <?= $path === '/tasks' ? 'active' : '' ?>">All Tasks</a>
                <a href="/tasks?independent=1" class="glx-nav-subitem">Independent Tasks</a>
                <a href="/tasks?view=kanban" class="glx-nav-subitem">Kanban Board</a>
                <a href="/tm/recurrence" class="glx-nav-subitem <?= $path === '/tm/recurrence' ? 'active' : '' ?>">Recurring Tasks</a>
            </div>
        </div>

        <div>
            <button type="button" class="glx-nav-item glx-nav-parent <?= $isTmPlanning ? 'active' : '' ?>" data-bs-toggle="collapse" data-bs-target="#glxTmPlanningSub" aria-expanded="<?= $isTmPlanning ? 'true' : 'false' ?>">
                <i data-lucide="calendar-range"></i>
                <span class="glx-nav-text">Planning</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isTmPlanning ? 'show' : '' ?>" id="glxTmPlanningSub">
                <a href="/calendar" class="glx-nav-subitem <?= $path === '/calendar' ? 'active' : '' ?>">Calendar</a>
                <a href="/tm/gantt" class="glx-nav-subitem <?= $path === '/tm/gantt' ? 'active' : '' ?>">Gantt Chart</a>
                <a href="/tm/scheduler" class="glx-nav-subitem <?= $path === '/tm/scheduler' ? 'active' : '' ?>">Employee Scheduler</a>
                <a href="/workload" class="glx-nav-subitem <?= $path === '/workload' ? 'active' : '' ?>">Team Workload</a>
            </div>
        </div>

        <?php if ($canTmTs): ?>
        <div>
            <button type="button" class="glx-nav-item glx-nav-parent <?= $isTmTime ? 'active' : '' ?>" data-bs-toggle="collapse" data-bs-target="#glxTmTimeSub" aria-expanded="<?= $isTmTime ? 'true' : 'false' ?>">
                <i data-lucide="timer"></i>
                <span class="glx-nav-text">Time Tracking</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isTmTime ? 'show' : '' ?>" id="glxTmTimeSub">
                <a href="/tm/timesheets?scope=mine" class="glx-nav-subitem">My Timesheet</a>
                <a href="/tm/timesheets?scope=team" class="glx-nav-subitem">Team Timesheets</a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($canTmApprove): ?>
        <a href="/tm/approvals" class="glx-nav-item <?= str_starts_with($path, '/tm/approvals') ? 'active' : '' ?>" title="Approvals">
            <i data-lucide="check-circle"></i>
            <span class="glx-nav-text">Approvals</span>
        </a>
        <?php endif; ?>

        <a href="/tm/templates" class="glx-nav-item <?= str_starts_with($path, '/tm/templates') ? 'active' : '' ?>" title="Templates">
            <i data-lucide="copy-check"></i>
            <span class="glx-nav-text">Templates</span>
        </a>

        <?php if ($canTmAuto): ?>
        <a href="/tm/automation" class="glx-nav-item <?= str_starts_with($path, '/tm/automation') ? 'active' : '' ?>" title="Automation">
            <i data-lucide="zap"></i>
            <span class="glx-nav-text">Automation</span>
        </a>
        <?php endif; ?>

        <?php if ($canTmReports): ?>
        <a href="/tm/reports" class="glx-nav-item <?= str_starts_with($path, '/tm/reports') ? 'active' : '' ?>" title="TM Reports">
            <i data-lucide="pie-chart"></i>
            <span class="glx-nav-text">TM Reports</span>
        </a>
        <?php endif; ?>

        <?php if ($canTmSet): ?>
        <a href="/tm/settings" class="glx-nav-item <?= str_starts_with($path, '/tm/settings') ? 'active' : '' ?>" title="TM Settings">
            <i data-lucide="sliders"></i>
            <span class="glx-nav-text">TM Settings</span>
        </a>
        <?php endif; ?>

        <?php if ($canTmArchive): ?>
        <a href="/tm/archive" class="glx-nav-item <?= str_starts_with($path, '/tm/archive') ? 'active' : '' ?>" title="Archive">
            <i data-lucide="archive"></i>
            <span class="glx-nav-text">Archive</span>
        </a>
        <?php endif; ?>
        <?php endif; ?>

        <div class="glx-nav-group-label mt-2">Administration</div>

        <?php if ($canMasters): ?>
        <div>
            <button type="button"
                    class="glx-nav-item glx-nav-parent <?= $isMasters ? 'active' : '' ?>"
                    data-bs-toggle="collapse"
                    data-bs-target="#glxMastersSubmenu"
                    aria-expanded="<?= $isMasters ? 'true' : 'false' ?>"
                    title="Masters">
                <i data-lucide="layers"></i>
                <span class="glx-nav-text">Masters</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isMasters ? 'show' : '' ?>" id="glxMastersSubmenu">
                <a href="/masters/lead-types" class="glx-nav-subitem <?= $path === '/masters/lead-types' ? 'active' : '' ?>">Lead Type Master</a>
                <a href="/masters/volumes" class="glx-nav-subitem <?= $path === '/masters/volumes' ? 'active' : '' ?>">Volume Master</a>
                <a href="/masters/products" class="glx-nav-subitem <?= $path === '/masters/products' ? 'active' : '' ?>">Product Master</a>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($canImport): ?>
        <a href="/bulk-upload" class="glx-nav-item <?= (str_starts_with($path, '/bulk-upload') || str_starts_with($path, '/smart-import')) ? 'active' : '' ?>" title="Smart Import">
            <i data-lucide="upload-cloud"></i>
            <span class="glx-nav-text">Smart Import</span>
        </a>
        <?php endif; ?>

        <a href="/reports" class="glx-nav-item <?= str_starts_with($path, '/reports') ? 'active' : '' ?>" title="Reports">
            <i data-lucide="bar-chart-3"></i>
            <span class="glx-nav-text">Reports</span>
        </a>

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
