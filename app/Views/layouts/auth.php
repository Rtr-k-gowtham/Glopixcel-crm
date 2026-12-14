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
    <title><?= esc($title ?? 'Glopixcel CRM') ?></title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/assets/images/pwa-icon-192.png">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="/assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/css/variables.css">
    <link rel="stylesheet" href="/assets/css/enterprise.css">
    <link rel="stylesheet" href="/assets/css/components.css">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100" style="background-color: var(--glx-bg); padding: 20px;">
    <div style="width: 100%; max-width: 380px;">
        <div class="text-center mb-3">
            <img src="/assets/images/glopixcel-logo-wordmark.png" alt="Glopixcel" style="height: 30px; width: auto;">
        </div>
        <div class="glx-card">
            <div class="glx-card-body p-4">
                <?= $this->renderSection('content') ?>
            </div>
        </div>
        <div class="text-center mt-3 glx-helper-text">
            &copy; <?= date('Y') ?> Glopixcel CRM. Enterprise Customer Relationship Platform.
        </div>
    </div>

    <script src="/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
    <script src="/assets/vendor/lucide/lucide.min.js"></script>
    <script>
        if (window.lucide) lucide.createIcons();
    </script>
</body>
</html>
