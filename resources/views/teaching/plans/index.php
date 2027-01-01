<?php
$statusLabels = [
    'draft' => '○ Draft',
    'ready' => '★ Siap',
    'used' => '✓ Digunakan',
    'archived' => '▣ Arsip',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Perencanaan Pembelajaran</h1>
        <p class="page-subtitle">Susun tujuan, materi, aktivitas, sumber, dan rencana asesmen untuk setiap sesi mengajar.</p>
    </div>
    <div class="page-actions">
        <a href="/teaching/plans/create" class="btn btn-teaching">+ Buat Rencana</a>
    </div>
</div>

<form method="get" action="/teaching/plans" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari judul, materi, tujuan..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="status" class="form-control" aria-label="Filter Status">
        <option value="">Semua Status</option>
        <?php foreach ($statusLabels as $k => $lbl): ?>
            <option value="<?= $e($k) ?>"<?= ($statusFilter ?? '') === $k ? ' selected' : '' ?>><?= $e($lbl) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="subject_id" class="form-control" aria-label="Filter Mapel">
        <option value="">Semua Mapel</option>
        <?php foreach ($subjects as $s): ?>
            <option value="<?= (int) $s['id'] ?>"<?= (string) ($subjectFilter ?? '') === (string) $s['id'] ? ' selected' : '' ?>><?= $e($s['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="class_id" class="form-control" aria-label="Filter Kelas">
        <option value="">Semua Kelas</option>
        <?php foreach ($classes as $c): ?>
            <option value="<?= (int) $c['id'] ?>"<?= (string) ($classFilter ?? '') === (string) $c['id'] ? ' selected' : '' ?>><?= $e($c['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($statusFilter ?? '') !== '' || ($subjectFilter ?? '') !== '' || ($classFilter ?? '') !== '' || ($periodFilter ?? '') !== ''): ?>
        <a href="/teaching/plans" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($plans === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada rencana pembelajaran</div>
            <p class="text-muted">Buat rencana pembelajaran pertama Anda dan lampirkan dokumen perangkat ajar jika perlu.</p>
            <a href="/teaching/plans/create" class="btn btn-teaching mt-2">+ Buat Rencana</a>
        </div>
    </div>
<?php else: ?>
    <div class="item-list">
        <?php foreach ($plans as $lp): ?>
            <article class="card">
                <div class="item-card-top">
                    <div>
                        <a href="/teaching/plans/<?= (int) $lp['id'] ?>" class="item-title"><?= $e($lp['title']) ?></a>
                        <div class="item-meta mt-2">
                            <?php if (!empty($lp['plan_date'])): ?>
                                <span>Tanggal: <strong><?= $e($lp['plan_date']) ?></strong></span>
                            <?php endif; ?>
                            <?php if (!empty($lp['subject_name'])): ?>
                                <span>Mapel: <?= $e($lp['subject_name']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($lp['class_name'])): ?>
                                <span>Kelas: <?= $e($lp['class_name']) ?></span>
                            <?php endif; ?>
                            <span>Lampiran: <?= (int) $lp['attachment_count'] ?></span>
                            <span>Jurnal: <?= (int) $lp['journal_count'] ?></span>
                        </div>
                    </div>
                    <span class="badge badge-<?= $e($lp['status']) ?>">
                        <?= $e($statusLabels[(string) $lp['status']] ?? (string) $lp['status']) ?>
                    </span>
                </div>

                <?php if (!empty($lp['topic'])): ?>
                    <div class="form-hint mt-2">Materi / Topik: <?= $e($lp['topic']) ?></div>
                <?php endif; ?>

                <div class="item-actions mt-3">
                    <a href="/teaching/plans/<?= (int) $lp['id'] ?>" class="btn btn-teaching btn-sm">Detail &amp; Lampiran</a>
                    <a href="/teaching/plans/<?= (int) $lp['id'] ?>/edit" class="btn btn-sm">Edit</a>
                    <a href="/teaching/journals/create?lesson_plan_id=<?= (int) $lp['id'] ?>" class="btn btn-sm">+ Catat Jurnal</a>
                    <form method="post" action="/teaching/plans/<?= (int) $lp['id'] ?>/duplicate" class="inline-form">
                        <?= $csrfField ?>
                        <button type="submit" class="btn btn-sm">Duplikasi</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
