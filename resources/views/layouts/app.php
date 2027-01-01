<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#264653">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/svg+xml" href="/assets/icons/icon.svg">
    <title><?= $e($title ?? 'MyWork') ?> — <?= $e($appSettings['app_name'] ?? 'MyWork') ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" aria-label="Navigasi Utama">
        <div class="brand">
            <span class="brand-mark" aria-hidden="true">MW</span>
            <div>
                <div class="brand-title"><?= $e($appSettings['app_name'] ?? 'MyWork') ?></div>
                <div class="brand-sub"><?= $isOwner ? 'Teaching &amp; Bakery' : 'Bakery Keluarga' ?></div>
            </div>
        </div>

        <?php
        $sections = [
            'utama' => 'Utama',
            'teaching' => 'Teaching',
            'bakery' => 'Bakery',
            'admin' => 'Administrasi',
        ];
        $activeKey = (string) ($activeNav ?? '');
        foreach ($sections as $secKey => $secLabel):
            $secItems = array_values(array_filter(
                $sidebarItems ?? [],
                static fn (array $item): bool => ($item['section'] ?? '') === $secKey
            ));
            if ($secItems === []) {
                continue;
            }
        ?>
            <div class="nav-section-label"><?= $e($secLabel) ?></div>
            <ul class="nav-list">
                <?php foreach ($secItems as $item):
                    $isActive = $activeKey === $item['key'];
                    $extraClass = str_starts_with($item['key'], 'teaching')
                        ? ' nav-teaching'
                        : (str_starts_with($item['key'], 'bakery') ? ' nav-bakery' : '');
                ?>
                    <li>
                        <a class="nav-link<?= $extraClass ?><?= $isActive ? ' is-active' : '' ?>" href="<?= $e($item['href']) ?>">
                            <span><?= $e($item['label']) ?></span>
                            <?php if (!empty($item['badge'])): ?>
                                <span class="nav-pill"><?= $e($item['badge']) ?></span>
                            <?php endif; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endforeach; ?>

        <div class="sidebar-footer">
            <a class="nav-link<?= $activeKey === 'profile' ? ' is-active' : '' ?>" href="/profile/password">Ubah Password</a>
            <form method="post" action="/logout" class="mt-2">
                <?= $csrfField ?>
                <button type="submit" class="btn btn-block">Keluar</button>
            </form>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <a href="/" class="topbar-mobile-brand">
                <span class="brand-mark" aria-hidden="true">MW</span>
                <span><?= $e($appSettings['app_name'] ?? 'MyWork') ?></span>
            </a>

            <form method="get" action="/tasks" class="topbar-search" role="search">
                <input type="search" name="q" placeholder="Cari tugas..." aria-label="Cari tugas">
            </form>

            <div class="topbar-actions">
                <a href="/calendar" class="btn btn-sm">Agenda</a>
                <?php if (is_array($currentUser)): ?>
                    <a href="/profile/password" class="user-chip" title="Ubah Password">
                        <span><?= $e($currentUser['full_name']) ?></span>
                        <span class="user-role<?= ($currentUser['role'] ?? '') === 'family_member' ? ' role-family' : '' ?>">
                            <?= ($currentUser['role'] ?? '') === 'owner' ? 'Owner' : 'Keluarga' ?>
                        </span>
                    </a>
                <?php endif; ?>
                <form method="post" action="/logout" class="inline-form">
                    <?= $csrfField ?>
                    <button type="submit" class="btn btn-sm">Keluar</button>
                </form>
            </div>
        </header>

        <main class="content">
            <?php foreach (($flashes ?? []) as $flash): ?>
                <div class="alert alert-<?= $e($flash['type']) ?>" role="status">
                    <?= $e($flash['message']) ?>
                </div>
            <?php endforeach; ?>

            <?= $content ?>
        </main>
    </div>
</div>

<?php if (!empty($mobileBottomItems)): ?>
<nav class="mobile-nav" aria-label="Navigasi Bawah">
    <?php foreach ($mobileBottomItems as $item): ?>
        <a class="mobile-nav-item<?= ($activeNav ?? '') === $item['key'] ? ' is-active' : '' ?>" href="<?= $e($item['href']) ?>">
            <span><?= $e($item['label']) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<script src="/assets/js/app.js" defer></script>
</body>
</html>
