<?php
$uri          = service('uri');
$path         = '/' . trim($uri->getPath(), '/');
$user         = crm_current_user();
$isMasters    = str_starts_with($path, '/masters');
$canImport    = $user?->can('crm.import') ?? false;
$canUsers     = $user?->can('users.manage') ?? false;
$canMasters   = $user?->can('masters.manage') ?? false;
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
