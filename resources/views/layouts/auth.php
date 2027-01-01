<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#264653">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/svg+xml" href="/assets/icons/icon.svg">
    <title><?= $e($title ?? 'MyWork') ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-card">
        <div class="auth-header">
            <div class="brand-mark" aria-hidden="true">MW</div>
            <div class="brand-title"><?= $e($appSettings['app_name'] ?? 'MyWork') ?></div>
            <div class="brand-sub">Ruang Kerja Privat — Teaching &amp; Bakery</div>
        </div>

        <?php foreach (($flashes ?? []) as $flash): ?>
            <div class="alert alert-<?= $e($flash['type']) ?>" role="status">
                <?= $e($flash['message']) ?>
            </div>
        <?php endforeach; ?>

        <?= $content ?>
    </div>
</div>
<script src="/assets/js/app.js" defer></script>
</body>
</html>
