<?php
$statusLabels = [
    'open' => '○ Terbuka',
    'in_progress' => '● Dikerjakan',
    'done' => '✓ Selesai',
    'cancelled' => '✕ Dibatalkan',
];
$priorityLabels = [
    'high' => '↑ Tinggi',
    'normal' => '• Normal',
    'low' => '↓ Rendah',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Tugas</h1>
        <p class="page-subtitle">
            <?= $isOwner ? 'Daftar tugas pribadi dan tugas bersama keluarga.' : 'Daftar tugas bersama keluarga.' ?>
        </p>
    </div>
    <div class="page-actions">
        <a href="/tasks/create" class="btn btn-primary">+ Tambah Tugas</a>
    </div>
</div>

<form method="get" action="/tasks" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari tugas..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="status" class="form-control" aria-label="Filter Status">
        <option value="">Semua Status</option>
        <?php foreach ($statusLabels as $key => $label): ?>
            <option value="<?= $e($key) ?>"<?= ($statusFilter ?? '') === $key ? ' selected' : '' ?>><?= $e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="module" class="form-control" aria-label="Filter Modul">
        <option value="">Semua Modul</option>
        <?php foreach ($allowedModules as $mod): ?>
            <option value="<?= $e($mod) ?>"<?= ($moduleFilter ?? '') === $mod ? ' selected' : '' ?>><?= $e(ucfirst($mod)) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($statusFilter ?? '') !== '' || ($moduleFilter ?? '') !== '' || ($searchQuery ?? '') !== ''): ?>
        <a href="/tasks" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($tasks === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada tugas</div>
            <p class="text-muted">Catat daftar pekerjaan agar tidak ada tugas harian yang terlewat.</p>
            <a href="/tasks/create" class="btn btn-primary mt-2">+ Tambah Tugas</a>
        </div>
    </div>
<?php else: ?>
    <div class="item-list">
        <?php foreach ($tasks as $task): ?>
            <article class="card">
                <div class="item-card-top">
                    <div>
                        <div class="item-title"><?= $e($task['title']) ?></div>
                        <div class="item-meta mt-2">
                            <?php if (!empty($task['due_at'])): ?>
                                <span>Tenggat: <?= $e($formatDate((string) $task['due_at'], true)) ?></span>
                            <?php else: ?>
                                <span>Tanpa tenggat</span>
                            <?php endif; ?>
                            <span>Pembuat: <?= $e($task['creator_name']) ?></span>
                            <?php if (!empty($task['assignee_name'])): ?>
                                <span>PJ: <?= $e($task['assignee_name']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="item-actions">
                        <span class="badge badge-<?= $e($task['status']) ?>">
                            <?= $e($statusLabels[(string) $task['status']] ?? (string) $task['status']) ?>
                        </span>
                        <span class="badge badge-<?= $e($task['priority']) ?>">
                            <?= $e($priorityLabels[(string) $task['priority']] ?? (string) $task['priority']) ?>
                        </span>
                        <span class="badge badge-<?= $e($task['module']) ?>"><?= $e(ucfirst((string) $task['module'])) ?></span>
                        <span class="badge badge-<?= $e($task['visibility']) ?>">
                            <?= $task['visibility'] === 'private' ? '🔒 Privat' : '👥 Bersama' ?>
                        </span>
                    </div>
                </div>

                <?php if (!empty($task['description'])): ?>
                    <p class="text-muted mt-2 mb-0"><?= nl2br($e($task['description'])) ?></p>
                <?php endif; ?>

                <div class="item-actions mt-3">
                    <form method="post" action="/tasks/<?= (int) $task['id'] ?>/status" class="inline-form">
                        <?= $csrfField ?>
                        <select name="status" class="form-control" data-auto-submit="true" aria-label="Ubah status tugas">
                            <?php foreach ($statusLabels as $key => $label): ?>
                                <option value="<?= $e($key) ?>"<?= $task['status'] === $key ? ' selected' : '' ?>><?= $e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-sm">Ubah</button>
                    </form>
                    <a href="/tasks/<?= (int) $task['id'] ?>/edit" class="btn btn-sm">Edit</a>
                    <form method="post" action="/tasks/<?= (int) $task['id'] ?>/delete" class="inline-form" data-confirm="Hapus tugas ini?">
                        <?= $csrfField ?>
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
