<div class="page-header">
    <div>
        <h1 class="page-title">Jadwal Mengajar</h1>
        <p class="page-subtitle">Susunan sesi mengajar mingguan (Senin–Minggu) khusus Owner.</p>
    </div>
    <div class="page-actions">
        <a href="/teaching/schedules/create" class="btn btn-teaching">+ Tambah Jadwal</a>
        <a href="/teaching/master" class="btn">Atur Mapel &amp; Kelas</a>
    </div>
</div>

<form method="get" action="/teaching/schedules" class="filter-bar">
    <select name="period_id" class="form-control" aria-label="Filter Periode">
        <option value="">Semua Periode Akademik</option>
        <?php foreach ($periods as $p): ?>
            <option value="<?= (int) $p['id'] ?>"<?= (string) ($periodFilter ?? '') === (string) $p['id'] ? ' selected' : '' ?>>
                <?= $e($p['label']) ?><?= (int) $p['is_active'] === 1 ? ' (Aktif)' : '' ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($periodFilter ?? '') !== ''): ?>
        <a href="/teaching/schedules" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($totalCount === 0): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada jadwal mengajar</div>
            <p class="text-muted">Tambahkan mata pelajaran dan kelas di menu Master, lalu buat jadwal mingguan Anda.</p>
            <a href="/teaching/schedules/create" class="btn btn-teaching mt-2">+ Tambah Jadwal</a>
        </div>
    </div>
<?php else: ?>
    <div class="grid grid-2">
        <?php foreach ($groupedSchedules as $dayGroup): ?>
            <?php if ($dayGroup['items'] === []) continue; ?>
            <section class="card card-teaching">
                <div class="card-header">
                    <h2 class="card-title"><?= $e($dayGroup['name']) ?></h2>
                    <span class="badge badge-teaching"><?= count($dayGroup['items']) ?> sesi</span>
                </div>
                <div class="item-list">
                    <?php foreach ($dayGroup['items'] as $sc): ?>
                        <article class="item-card">
                            <div class="item-card-top">
                                <div>
                                    <div class="item-title"><?= $e($sc['subject_name']) ?> — <?= $e($sc['class_name']) ?></div>
                                    <div class="item-meta mt-2">
                                        <span><strong><?= $e($sc['start_time']) ?>–<?= $e($sc['end_time']) ?></strong></span>
                                        <?php if (!empty($sc['room'])): ?>
                                            <span>Ruang: <?= $e($sc['room']) ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($sc['period_label'])): ?>
                                            <span><?= $e($sc['period_label']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="badge <?= (int) $sc['is_active'] === 1 ? 'badge-done' : 'badge-cancelled' ?>">
                                    <?= (int) $sc['is_active'] === 1 ? '✓ Aktif' : '✕ Nonaktif' ?>
                                </span>
                            </div>
                            <?php if (!empty($sc['notes'])): ?>
                                <div class="form-hint"><?= $e($sc['notes']) ?></div>
                            <?php endif; ?>
                            <div class="item-actions mt-2">
                                <a href="/teaching/plans/create?schedule_id=<?= (int) $sc['id'] ?>" class="btn btn-teaching btn-sm">+ Rencana</a>
                                <a href="/teaching/schedules/<?= (int) $sc['id'] ?>/edit" class="btn btn-sm">Edit</a>
                                <form method="post" action="/teaching/schedules/<?= (int) $sc['id'] ?>/status" class="inline-form">
                                    <?= $csrfField ?>
                                    <button type="submit" class="btn btn-sm"><?= (int) $sc['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                </form>
                                <form method="post" action="/teaching/schedules/<?= (int) $sc['id'] ?>/delete" class="inline-form" data-confirm="Hapus jadwal ini?">
                                    <?= $csrfField ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
