<?php
$uri          = service('uri');
$path         = '/' . trim($uri->getPath(), '/');
$user         = crm_current_user();
$isMasters    = str_starts_with($path, '/masters');
$canImport    = $user?->can('crm.import') ?? false;
$canUsers     = $user?->can('users.manage') ?? false;
$canMasters   = $user?->can('masters.manage') ?? false;
$canMeetView  = $user?->can('meetings.view') ?? false;
$canMeetRep   = $user?->can('meetings.reports') ?? false;
$canMeetSet   = $user?->can('meetings.settings') ?? false;
$canTmView    = $user?->can('tm.view') ?? false;
$canTmApprove = $user?->can('tm.approve') ?? false;
$canTmReports = $user?->can('tm.reports') ?? false;
$canTmSet     = $user?->can('tm.settings') ?? false;
$canTmAuto    = $user?->can('tm.automation') ?? false;
$canTmArchive = $user?->can('tm.archive') ?? false;
$canTmTs      = $user?->can('tm.timesheets') ?? false;
$canHrView    = $user?->can('hr.view') ?? false;
$canHrEss     = $user?->can('hr.ess') ?? false;
$canHrPayroll = $user?->can('hr.payroll_process') ?? false;
$canHrConf    = $user?->can('hr.configure') ?? false;

$isTmProjects = str_starts_with($path, '/projects') || str_starts_with($path, '/milestones');
$isTmTasks    = str_starts_with($path, '/tasks') || str_starts_with($path, '/tm/recurrence');
$isTmPlanning = str_starts_with($path, '/calendar') || str_starts_with($path, '/tm/gantt') || str_starts_with($path, '/tm/scheduler') || str_starts_with($path, '/workload');
$isTmTime     = str_starts_with($path, '/tm/timesheets');
$isTmWorkspace= str_starts_with($path, '/tm/workspace');

$isAnalyticsSection = str_starts_with($path, '/reports') || str_starts_with($path, '/tm/reports') || str_starts_with($path, '/hr/reports');
$isSettingsSection  = $isMasters || str_starts_with($path, '/users') || str_starts_with($path, '/integrations') || str_starts_with($path, '/settings') || str_starts_with($path, '/automation/meetings') || str_starts_with($path, '/bulk-upload') || str_starts_with($path, '/smart-import') || str_starts_with($path, '/tm/settings') || str_starts_with($path, '/tm/templates') || str_starts_with($path, '/tm/automation') || str_starts_with($path, '/tm/archive') || str_starts_with($path, '/hr/settings');
$isMeetingsSection  = ! $isSettingsSection && str_starts_with($path, '/meetings');
$isHrSection        = ! $isAnalyticsSection && ! $isSettingsSection && ! $isMeetingsSection && str_starts_with($path, '/hr');
$isTmSection        = ! $isAnalyticsSection && ! $isSettingsSection && ! $isMeetingsSection && ! $isHrSection && (str_starts_with($path, '/tm') || $isTmProjects || $isTmTasks || $isTmPlanning);
$isCrmSection       = ! $isTmSection && ! $isHrSection && ! $isMeetingsSection && ! $isAnalyticsSection && ! $isSettingsSection;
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
        <div class="glx-nav-group-label">Modules</div>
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
                <a href="/clients" class="glx-nav-subitem <?= str_starts_with($path, '/clients') ? 'active' : '' ?>">Client Master</a>
                <a href="/quotations" class="glx-nav-subitem <?= str_starts_with($path, '/quotations') ? 'active' : '' ?>">Quotations</a>
                <a href="/sales" class="glx-nav-subitem <?= str_starts_with($path, '/sales') ? 'active' : '' ?>">Sales Orders</a>
                <a href="/invoices" class="glx-nav-subitem <?= str_starts_with($path, '/invoices') ? 'active' : '' ?>">Invoices</a>
                <a href="/follow-ups" class="glx-nav-subitem <?= str_starts_with($path, '/follow-ups') ? 'active' : '' ?>">Follow-ups</a>
            </div>
        </div>

        <!-- 2. Meetings & Google Meet Automation -->
        <?php if ($canMeetView || crm_current_user()?->can('crm.view')): ?>
        <div>
            <button type="button"
                    class="glx-nav-item glx-nav-parent <?= $isMeetingsSection ? 'active' : '' ?>"
                    data-bs-toggle="collapse"
                    data-bs-target="#glxMeetingsSub"
                    aria-expanded="<?= $isMeetingsSection ? 'true' : 'false' ?>"
                    title="Meetings & Google Meet">
                <i data-lucide="video"></i>
                <span class="glx-nav-text">Meetings</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isMeetingsSection ? 'show' : '' ?>" id="glxMeetingsSub">
                <a href="/meetings/dashboard" class="glx-nav-subitem <?= $path === '/meetings/dashboard' ? 'active' : '' ?>">Dashboard</a>
                <a href="/meetings/list?scope=all" class="glx-nav-subitem <?= ($path === '/meetings/list' || $path === '/meetings') ? 'active' : '' ?>">All Meetings</a>
                <a href="/meetings/list?scope=mine" class="glx-nav-subitem">My Meetings</a>
                <a href="/meetings/list?scope=today" class="glx-nav-subitem">Today's Meetings</a>
                <a href="/meetings/list?scope=upcoming" class="glx-nav-subitem">Upcoming Meetings</a>
                <a href="/meetings/calendar" class="glx-nav-subitem <?= $path === '/meetings/calendar' ? 'active' : '' ?>">Meeting Calendar</a>
                <a href="/meetings/list?scope=completed" class="glx-nav-subitem">Completed Meetings</a>
                <a href="/meetings/list?scope=cancelled" class="glx-nav-subitem">Cancelled Meetings</a>
                <?php if ($canMeetRep): ?>
                <a href="/meetings/reports" class="glx-nav-subitem <?= $path === '/meetings/reports' ? 'active' : '' ?>">Meeting Reports</a>
                <?php endif; ?>
                <?php if ($canMeetSet): ?>
                <a href="/integrations/google-meet" class="glx-nav-subitem">Meeting Settings</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- 2. Task Management -->
        <?php if ($canTmView): ?>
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
                <a href="/tasks" class="glx-nav-subitem <?= $path === '/tasks' ? 'active' : '' ?>">All Tasks &amp; Kanban</a>
                <a href="/tm/recurrence" class="glx-nav-subitem <?= str_starts_with($path, '/tm/recurrence') ? 'active' : '' ?>">Recurring Tasks</a>
                <a href="/calendar" class="glx-nav-subitem <?= (str_starts_with($path, '/calendar') || str_starts_with($path, '/tm/gantt')) ? 'active' : '' ?>">Calendar &amp; Gantt</a>
                <a href="/tm/scheduler" class="glx-nav-subitem <?= str_starts_with($path, '/tm/scheduler') ? 'active' : '' ?>">Employee Scheduler</a>
                <a href="/workload" class="glx-nav-subitem <?= str_starts_with($path, '/workload') ? 'active' : '' ?>">Team Workload</a>
                <?php if ($canTmTs): ?>
                <a href="/tm/timesheets?scope=mine" class="glx-nav-subitem <?= $isTmTime ? 'active' : '' ?>">Timesheets</a>
                <?php endif; ?>
                <?php if ($canTmApprove): ?>
                <a href="/tm/approvals" class="glx-nav-subitem <?= str_starts_with($path, '/tm/approvals') ? 'active' : '' ?>">Approvals</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- 3. HR Management -->
        <?php if ($canHrView || $canHrEss): ?>
        <div>
            <button type="button"
                    class="glx-nav-item glx-nav-parent <?= $isHrSection ? 'active' : '' ?>"
                    data-bs-toggle="collapse"
                    data-bs-target="#glxHrModuleSub"
                    aria-expanded="<?= $isHrSection ? 'true' : 'false' ?>"
                    title="HR Management">
                <i data-lucide="id-card"></i>
                <span class="glx-nav-text">HR Management</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isHrSection ? 'show' : '' ?>" id="glxHrModuleSub">
                <?php if ($canHrEss): ?>
                <a href="/hr/ess" class="glx-nav-subitem <?= str_starts_with($path, '/hr/ess') ? 'active' : '' ?>">Self-Service (ESS)</a>
                <?php endif; ?>
                <?php if ($canHrView): ?>
                <a href="/hr/dashboard" class="glx-nav-subitem <?= ($path === '/hr' || $path === '/hr/dashboard') ? 'active' : '' ?>">HR Dashboard</a>
                <a href="/hr/employees" class="glx-nav-subitem <?= str_starts_with($path, '/hr/employees') ? 'active' : '' ?>">Employees</a>
                <a href="/hr/documents" class="glx-nav-subitem <?= str_starts_with($path, '/hr/documents') ? 'active' : '' ?>">Documents</a>
                <a href="/hr/exit" class="glx-nav-subitem <?= str_starts_with($path, '/hr/exit') ? 'active' : '' ?>">Employee Exit</a>
                <a href="/hr/onboarding" class="glx-nav-subitem <?= str_starts_with($path, '/hr/onboarding') ? 'active' : '' ?>">Onboarding</a>
                <a href="/hr/probation" class="glx-nav-subitem <?= str_starts_with($path, '/hr/probation') ? 'active' : '' ?>">Probation</a>
                <a href="/hr/attendance/daily" class="glx-nav-subitem <?= str_starts_with($path, '/hr/attendance/daily') ? 'active' : '' ?>">Daily Attendance</a>
                <a href="/hr/attendance/monthly" class="glx-nav-subitem <?= str_starts_with($path, '/hr/attendance/monthly') ? 'active' : '' ?>">Monthly Matrix</a>
                <a href="/hr/attendance/regularization" class="glx-nav-subitem <?= str_starts_with($path, '/hr/attendance/regularization') ? 'active' : '' ?>">Regularization</a>
                <a href="/hr/attendance/shifts" class="glx-nav-subitem <?= str_starts_with($path, '/hr/attendance/shifts') ? 'active' : '' ?>">Shifts &amp; Allocation</a>
                <a href="/hr/leave" class="glx-nav-subitem <?= $path === '/hr/leave' ? 'active' : '' ?>">Leave Requests</a>
                <a href="/hr/leave/balances" class="glx-nav-subitem <?= str_starts_with($path, '/hr/leave/balances') ? 'active' : '' ?>">Leave Balances</a>
                <?php endif; ?>
                <?php if ($canHrEss): ?>
                <a href="/hr/leave/calendar" class="glx-nav-subitem <?= str_starts_with($path, '/hr/leave/calendar') ? 'active' : '' ?>">Leave Calendar &amp; Comp-Off</a>
                <a href="/hr/holidays" class="glx-nav-subitem <?= str_starts_with($path, '/hr/holidays') ? 'active' : '' ?>">Holidays</a>
                <?php endif; ?>
                <?php if ($canHrPayroll): ?>
                <a href="/hr/payroll" class="glx-nav-subitem <?= $path === '/hr/payroll' ? 'active' : '' ?>">Payroll Runs</a>
                <a href="/hr/payroll/components" class="glx-nav-subitem <?= str_starts_with($path, '/hr/payroll/components') ? 'active' : '' ?>">Salary Setup</a>
                <a href="/hr/payroll/loans" class="glx-nav-subitem <?= str_starts_with($path, '/hr/payroll/loans') ? 'active' : '' ?>">Loans &amp; Advances</a>
                <?php endif; ?>
                <?php if ($canHrEss): ?>
                <a href="/hr/payroll/payslips" class="glx-nav-subitem <?= str_starts_with($path, '/hr/payroll/payslips') ? 'active' : '' ?>">Payslips</a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- 3. Analytics & Reports -->
        <div class="glx-nav-group-label mt-2">Analytics</div>
        <div>
            <button type="button"
                    class="glx-nav-item glx-nav-parent <?= $isAnalyticsSection ? 'active' : '' ?>"
                    data-bs-toggle="collapse"
                    data-bs-target="#glxAnalyticsSub"
                    aria-expanded="<?= $isAnalyticsSection ? 'true' : 'false' ?>"
                    title="Analytics &amp; Reports">
                <i data-lucide="bar-chart-3"></i>
                <span class="glx-nav-text">Analytics &amp; Reports</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isAnalyticsSection ? 'show' : '' ?>" id="glxAnalyticsSub">
                <a href="/reports" class="glx-nav-subitem <?= str_starts_with($path, '/reports') ? 'active' : '' ?>">CRM Reports</a>
                <?php if ($canTmReports): ?>
                <a href="/tm/reports" class="glx-nav-subitem <?= str_starts_with($path, '/tm/reports') ? 'active' : '' ?>">Task &amp; Project Reports</a>
                <?php endif; ?>
                <?php if ($canHrView): ?>
                <a href="/hr/reports" class="glx-nav-subitem <?= str_starts_with($path, '/hr/reports') ? 'active' : '' ?>">HR Reports</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- 4. All Settings & Masters -->
        <?php if ($canMasters || $canUsers || $canTmSet || $canImport): ?>
        <div class="glx-nav-group-label mt-2">Settings</div>
        <div>
            <button type="button"
                    class="glx-nav-item glx-nav-parent <?= $isSettingsSection ? 'active' : '' ?>"
                    data-bs-toggle="collapse"
                    data-bs-target="#glxSettingsSub"
                    aria-expanded="<?= $isSettingsSection ? 'true' : 'false' ?>"
                    title="All Settings">
                <i data-lucide="settings"></i>
                <span class="glx-nav-text">All Settings</span>
                <i data-lucide="chevron-right" class="glx-nav-chevron"></i>
            </button>
            <div class="collapse glx-nav-submenu <?= $isSettingsSection ? 'show' : '' ?>" id="glxSettingsSub">
                <?php if ($canMasters): ?>
                <a href="/masters/lists" class="glx-nav-subitem <?= $path === '/masters/lists' ? 'active' : '' ?>">List Master</a>
                <a href="/masters/lead-types" class="glx-nav-subitem <?= $path === '/masters/lead-types' ? 'active' : '' ?>">Lead Type Master</a>
                <a href="/masters/volumes" class="glx-nav-subitem <?= $path === '/masters/volumes' ? 'active' : '' ?>">Volume Master</a>
                <a href="/masters/products" class="glx-nav-subitem <?= $path === '/masters/products' ? 'active' : '' ?>">Product Master</a>
                <?php endif; ?>
                <?php if ($canUsers): ?>
                <a href="/users" class="glx-nav-subitem <?= str_starts_with($path, '/users') ? 'active' : '' ?>">User Management</a>
                <?php endif; ?>
                <?php if ($canMasters): ?>
                <a href="/integrations" class="glx-nav-subitem <?= $path === '/integrations' ? 'active' : '' ?>">Integrations</a>
                <a href="/integrations/google-meet" class="glx-nav-subitem <?= str_starts_with($path, '/integrations/google-meet') ? 'active' : '' ?>">Google Meet &amp; WA</a>
                <a href="/settings" class="glx-nav-subitem <?= str_starts_with($path, '/settings') ? 'active' : '' ?>">CRM Settings</a>
                <?php endif; ?>
                <?php if ($canMeetSet): ?>
                <a href="/automation/meetings" class="glx-nav-subitem <?= str_starts_with($path, '/automation/meetings') ? 'active' : '' ?>">Meeting Automation</a>
                <?php endif; ?>
                <?php if ($canImport): ?>
                <a href="/bulk-upload" class="glx-nav-subitem <?= (str_starts_with($path, '/bulk-upload') || str_starts_with($path, '/smart-import')) ? 'active' : '' ?>">Smart Import</a>
                <?php endif; ?>
                <?php if ($canTmSet): ?>
                <a href="/tm/settings" class="glx-nav-subitem <?= str_starts_with($path, '/tm/settings') ? 'active' : '' ?>">Task Mgmt Settings</a>
                <?php endif; ?>
                <?php if ($canHrConf): ?>
                <a href="/hr/masters" class="glx-nav-subitem <?= str_starts_with($path, '/hr/masters') ? 'active' : '' ?>">HR Masters</a>
                <a href="/hr/onboarding/templates" class="glx-nav-subitem <?= str_starts_with($path, '/hr/onboarding/templates') ? 'active' : '' ?>">Onboarding Templates</a>
                <a href="/hr/settings" class="glx-nav-subitem <?= str_starts_with($path, '/hr/settings') ? 'active' : '' ?>">HR Settings &amp; Import</a>
                <?php endif; ?>
                <a href="/tm/templates" class="glx-nav-subitem <?= str_starts_with($path, '/tm/templates') ? 'active' : '' ?>">Templates</a>
                <?php if ($canTmAuto): ?>
                <a href="/tm/automation" class="glx-nav-subitem <?= str_starts_with($path, '/tm/automation') ? 'active' : '' ?>">Automation</a>
                <?php endif; ?>
                <?php if ($canTmArchive): ?>
                <a href="/tm/archive" class="glx-nav-subitem <?= str_starts_with($path, '/tm/archive') ? 'active' : '' ?>">Archive</a>
                <?php endif; ?>
            </div>
        </div>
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
