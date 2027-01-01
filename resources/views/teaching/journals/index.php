<div class="page-header">
    <div>
        <h1 class="page-title">Jurnal Pelaksanaan Mengajar</h1>
        <p class="page-subtitle">Catatan realisasi pembelajaran, hasil belajar, dan refleksi setelah kelas selesai.</p>
    </div>
    <div class="page-actions">
        <a href="/teaching/journals/create" class="btn btn-teaching">+ Catat Jurnal</a>
    </div>
</div>

<form method="get" action="/teaching/journals" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari topik, catatan proses, refleksi..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="lesson_plan_id" class="form-control" aria-label="Filter Rencana">
        <option value="">Semua Rencana Pembelajaran</option>
        <?php foreach ($plans as $lp): ?>
            <option value="<?= (int) $lp['id'] ?>"<?= (string) ($planFilter ?? '') === (string) $lp['id'] ? ' selected' : '' ?>>
                <?= $e($lp['title']) ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($searchQuery ?? '') !== '' || ($planFilter ?? '') !== ''): ?>
        <a href="/teaching/journals" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($journals === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada jurnal mengajar</div>
            <p class="text-muted">Catat proses dan refleksi setelah selesai mengajar.</p>
            <a href="/teaching/journals/create" class="btn btn-teaching mt-2">+ Catat Jurnal Pertama</a>
        </div>
    </div>
<?php else: ?>
    <div class="item-list">
        <?php foreach ($journals as $j): ?>
            <article class="card">
                <div class="item-card-top">
                    <div>
                        <div class="item-title"><?= $e($j['actual_topic'] ?: 'Jurnal Pelaksanaan') ?></div>
                        <div class="item-meta mt-2">
                            <span>Tanggal: <strong><?= $e($j['teaching_date']) ?></strong></span>
                            <?php if (!empty($j['plan_title'])): ?>
                                <span>Rencana: <a href="/teaching/plans/<?= (int) $j['lesson_plan_id'] ?>"><?= $e($j['plan_title']) ?></a></span>
                            <?php endif; ?>
                            <?php if (!empty($j['subject_name'])): ?>
                                <span><?= $e($j['subject_name']) ?><?= !empty($j['class_name']) ? ' · ' . $e($j['class_name']) : '' ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="badge badge-teaching"><?= $e($j['teaching_date']) ?></span>
                </div>

                <?php if (!empty($j['implementation_notes'])): ?>
                    <p class="text-muted mt-2 mb-0"><strong>Catatan Proses:</strong> <?= nl2br($e($j['implementation_notes'])) ?></p>
                <?php endif; ?>
                <?php if (!empty($j['learning_outcomes'])): ?>
                    <p class="text-muted mt-2 mb-0"><strong>Hasil:</strong> <?= nl2br($e($j['learning_outcomes'])) ?></p>
                <?php endif; ?>
                <?php if (!empty($j['reflection'])): ?>
                    <p class="text-muted mt-2 mb-0"><strong>Refleksi:</strong> <?= nl2br($e($j['reflection'])) ?></p>
                <?php endif; ?>

                <div class="item-actions mt-3">
                    <a href="/teaching/journals/<?= (int) $j['id'] ?>/edit" class="btn btn-sm">Edit</a>
                    <form method="post" action="/teaching/journals/<?= (int) $j['id'] ?>/delete" class="inline-form" data-confirm="Hapus jurnal ini?">
                        <?= $csrfField ?>
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
