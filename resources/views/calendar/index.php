<div class="page-header">
    <div>
        <h1 class="page-title">Agenda &amp; Kalender</h1>
        <p class="page-subtitle">
            <?= $isOwner ? 'Menampilkan agenda pribadi dan agenda bersama keluarga.' : 'Menampilkan agenda bersama keluarga.' ?>
        </p>
    </div>
    <div class="page-actions">
        <a href="/calendar/create" class="btn btn-primary">+ Tambah Agenda</a>
    </div>
</div>

<form method="get" action="/calendar" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari judul, deskripsi, atau lokasi..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="module" class="form-control" aria-label="Filter Modul">
        <option value="">Semua Modul</option>
        <?php foreach ($allowedModules as $mod): ?>
            <option value="<?= $e($mod) ?>"<?= ($moduleFilter ?? '') === $mod ? ' selected' : '' ?>>
                <?= $e(ucfirst($mod)) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($moduleFilter ?? '') !== '' || ($searchQuery ?? '') !== ''): ?>
        <a href="/calendar" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($events === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada agenda</div>
            <p class="text-muted">Buat agenda pertama Anda untuk menjadwalkan kegiatan harian atau keluarga.</p>
            <a href="/calendar/create" class="btn btn-primary mt-2">+ Tambah Agenda</a>
        </div>
    </div>
<?php else: ?>
    <div class="item-list">
        <?php foreach ($events as $ev): ?>
            <article class="card">
                <div class="item-card-top">
                    <div>
                        <div class="item-title"><?= $e($ev['title']) ?></div>
                        <div class="item-meta mt-2">
                            <span>Mulai: <?= $e($formatDate((string) $ev['starts_at'], !(bool) $ev['all_day'])) ?></span>
                            <?php if (!empty($ev['ends_at'])): ?>
                                <span>Selesai: <?= $e($formatDate((string) $ev['ends_at'], !(bool) $ev['all_day'])) ?></span>
                            <?php endif; ?>
                            <?php if ((int) $ev['all_day'] === 1): ?>
                                <span>Seharian</span>
                            <?php endif; ?>
                            <?php if (!empty($ev['location'])): ?>
                                <span>Lokasi: <?= $e($ev['location']) ?></span>
                            <?php endif; ?>
                            <span>Pembuat: <?= $e($ev['creator_name']) ?></span>
                        </div>
                    </div>
                    <div class="item-actions">
                        <span class="badge badge-<?= $e($ev['module']) ?>"><?= $e(ucfirst((string) $ev['module'])) ?></span>
                        <span class="badge badge-<?= $e($ev['visibility']) ?>">
                            <?= $ev['visibility'] === 'private' ? '🔒 Privat' : '👥 Bersama' ?>
                        </span>
                    </div>
                </div>

                <?php if (!empty($ev['description'])): ?>
                    <p class="text-muted mt-2 mb-0"><?= nl2br($e($ev['description'])) ?></p>
                <?php endif; ?>

                <div class="item-actions mt-3">
                    <a href="/calendar/<?= (int) $ev['id'] ?>/edit" class="btn btn-sm">Edit</a>
                    <form method="post" action="/calendar/<?= (int) $ev['id'] ?>/delete" class="inline-form" data-confirm="Hapus agenda ini?">
                        <?= $csrfField ?>
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
