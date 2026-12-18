<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#9224CC">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="csrf-token-name" content="<?= esc(csrf_token()) ?>">
    <meta name="csrf-token-hash" content="<?= esc(csrf_hash()) ?>">
    <title><?= esc($title ?? 'Glopixcel CRM') ?> — Glopixcel CRM</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/assets/images/pwa-icon-192.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="/assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/vendor/datatables/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="/assets/vendor/select2/select2.min.css">
    <link rel="stylesheet" href="/assets/vendor/select2/select2-bootstrap-5-theme.min.css">
    <link rel="stylesheet" href="/assets/vendor/flatpickr/flatpickr.min.css">
    <link rel="stylesheet" href="/assets/vendor/sweetalert2/sweetalert2.min.css">

    <link rel="stylesheet" href="/assets/css/variables.css">
    <link rel="stylesheet" href="/assets/css/enterprise.css">
    <link rel="stylesheet" href="/assets/css/components.css?v=<?= @filemtime(FCPATH . 'assets/css/components.css') ?: '1' ?>">
    <link rel="stylesheet" href="/assets/css/responsive.css">
    <?= $this->renderSection('styles') ?>
</head>
<body>
<script>
    if (localStorage.getItem('glx_sidebar_collapsed') === '1' && window.innerWidth >= 992) {
        document.body.classList.add('sidebar-collapsed');
    }
</script>

<div class="glx-shell">
    <?= $this->include('components/sidebar') ?>
    <div class="glx-sidebar-backdrop" id="glxSidebarBackdrop"></div>

    <div class="glx-main-wrap">
        <?= $this->include('components/topbar') ?>

        <main class="glx-content">
            <?php if (session()->getFlashdata('success')): ?>
                <div class="alert alert-success py-2 px-3 mb-3 d-flex align-items-center justify-content-between" style="font-size:12.5px;">
                    <span><?= esc((string) session()->getFlashdata('success')) ?></span>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            <?php if (session()->getFlashdata('error')): ?>
                <div class="alert alert-danger py-2 px-3 mb-3 d-flex align-items-center justify-content-between" style="font-size:12.5px;">
                    <span><?= esc((string) session()->getFlashdata('error')) ?></span>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?= $this->renderSection('content') ?>
        </main>
    </div>
</div>

<?= $this->include('components/toast_container') ?>
<?php if (crm_current_user()?->can('tm.create')): ?>
    <?= $this->include('components/tm_quick_task_drawer') ?>
<?php endif; ?>

<script src="/assets/vendor/jquery/jquery.min.js"></script>
<script src="/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="/assets/vendor/datatables/dataTables.min.js"></script>
<script src="/assets/vendor/datatables/dataTables.bootstrap5.min.js"></script>
<script src="/assets/vendor/select2/select2.min.js"></script>
<script src="/assets/vendor/flatpickr/flatpickr.min.js"></script>
<script src="/assets/vendor/sweetalert2/sweetalert2.all.min.js"></script>
<script src="/assets/vendor/chartjs/chart.umd.min.js"></script>
<script src="/assets/vendor/fullcalendar/index.global.min.js"></script>
<script src="/assets/vendor/sortablejs/Sortable.min.js"></script>
<script src="/assets/vendor/lucide/lucide.min.js"></script>
<script src="/assets/js/app.js?v=<?= @filemtime(FCPATH . 'assets/js/app.js') ?: '1' ?>"></script>
<script src="/assets/js/tm-app.js?v=<?= @filemtime(FCPATH . 'assets/js/tm-app.js') ?: '1' ?>"></script>
<?= $this->renderSection('scripts') ?>
</body>
</html>
