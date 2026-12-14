<?php $user = crm_current_user(); ?>
<header class="glx-topbar">
    <div class="glx-topbar-left">
        <button type="button" class="glx-icon-btn" id="glxSidebarToggle" title="Toggle Sidebar" aria-label="Toggle Sidebar">
            <i data-lucide="panel-left"></i>
        </button>

        <?= $this->include('components/breadcrumb') ?>
    </div>

    <div class="glx-topbar-right">
        <?php if ($user?->can('tm.create')): ?>
        <button type="button" class="btn btn-primary btn-sm px-2" style="height:30px;font-size:12px;" data-bs-toggle="offcanvas" data-bs-target="#tmQuickTaskDrawer" title="Quick Create Task (Shift+N)">
            <i data-lucide="plus"></i> <span class="d-none d-lg-inline">Quick Task</span>
        </button>
        <?php endif; ?>

        <div class="glx-global-search">
            <i data-lucide="search" class="glx-global-search-icon"></i>
            <input type="text"
                   id="glxGlobalSearchInput"
                   class="glx-global-search-input"
                   placeholder="Search leads, tasks, projects..."
                   autocomplete="off">
            <div class="glx-search-results" id="glxGlobalSearchResults"></div>
        </div>

        <div class="dropdown">
            <button type="button" class="glx-icon-btn" id="glxNotifBtn" data-bs-toggle="dropdown" aria-expanded="false" title="Notifications">
                <i data-lucide="bell"></i>
                <span class="glx-notif-dot d-none" id="glxNotifDot"></span>
            </button>
            <div class="dropdown-menu dropdown-menu-end p-0" style="width: 310px;" id="glxNotifDropdown">
                <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                    <span class="fw-semibold" style="font-size:12px;">Notifications</span>
                    <button type="button" class="btn btn-link btn-xs p-0 text-decoration-none" id="glxMarkNotifsRead" style="font-size:11px;">Mark all read</button>
                </div>
                <div id="glxNotifList" style="max-height: 280px; overflow-y: auto;">
                    <div class="p-3 text-center glx-helper-text">Loading...</div>
                </div>
            </div>
        </div>

        <div class="dropdown">
            <button type="button"
                    class="btn btn-outline-secondary px-2"
                    style="height:32px; gap:6px;"
                    data-bs-toggle="dropdown"
                    aria-expanded="false">
                <span class="glx-avatar" style="width:22px;height:22px;font-size:10px;"><?= esc($user?->getInitials() ?? 'U') ?></span>
                <span class="d-none d-md-inline" style="font-size:12px;"><?= esc($user?->getDisplayName() ?? 'User') ?></span>
                <i data-lucide="chevron-down" style="width:13px;height:13px;"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li class="px-2 py-1 border-bottom mb-1">
                    <div class="fw-semibold" style="font-size:12px;"><?= esc($user?->getDisplayName() ?? '') ?></div>
                    <div class="glx-helper-text"><?= esc($user?->email ?? '') ?></div>
                </li>
                <li><a class="dropdown-item" href="/profile"><i data-lucide="user"></i> My Profile</a></li>
                <?php if ($user?->can('masters.manage')): ?>
                <li><a class="dropdown-item" href="/settings"><i data-lucide="settings"></i> CRM Settings</a></li>
                <?php endif; ?>
                <li><hr class="dropdown-divider my-1"></li>
                <li><a class="dropdown-item text-danger" href="/logout"><i data-lucide="log-out"></i> Sign Out</a></li>
            </ul>
        </div>
    </div>
</header>
