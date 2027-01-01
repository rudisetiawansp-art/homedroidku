<div class="page-header">
    <div>
        <h1 class="page-title">Arsip &amp; Template Perangkat Ajar</h1>
        <p class="page-subtitle">Semua berkas perangkat ajar dikunci privat untuk Owner dan disimpan di luar folder deployment.</p>
    </div>
    <div class="page-actions">
        <a href="/teaching/plans/create" class="btn btn-teaching">+ Rencana Baru</a>
    </div>
</div>

<form method="get" action="/teaching/archive" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari berkas perangkat ajar atau template rencana..." value="<?= $e($searchQuery ?? '') ?>">
    <button type="submit" class="btn">Cari</button>
    <?php if (($searchQuery ?? '') !== ''): ?>
        <a href="/teaching/archive" class="btn">Reset</a>
    <?php endif; ?>
</form>

<div class="grid grid-2">
    <section class="card card-teaching">
        <div class="card-header">
            <h2 class="card-title">Arsip Dokumen Teaching (<?= count($documents) ?>)</h2>
        </div>

        <form method="post" action="/teaching/archive/upload" enctype="multipart/form-data" class="form-stack">
            <?= $csrfField ?>
            <div class="form-group">
                <label for="archive_file" class="form-label">Unggah Perangkat Ajar Privat</label>
                <input type="file" id="archive_file" name="document_file" class="form-control" required>
                <span class="form-hint">PDF, DOCX, XLSX, PPTX, PNG, JPG, TXT, MD (maks 10 MB).</span>
            </div>
            <div class="form-group">
                <label for="archive_desc" class="form-label">Keterangan (Opsional)</label>
                <input type="text" id="archive_desc" name="description" class="form-control" placeholder="Mis. Silabus, LKPD Bab 3, Rubrik Penilaian" maxlength="500">
            </div>
            <div>
                <button type="submit" class="btn btn-teaching btn-sm">Unggah ke Arsip Privat</button>
            </div>
        </form>

        <div class="item-list mt-4">
            <?php if ($documents === []): ?>
                <div class="empty-state">
                    <div class="empty-state-title">Belum ada dokumen perangkat ajar</div>
                    <p class="text-muted mb-0">Unggah RPP, LKPD, modul ajar, atau rubrik agar mudah ditemukan kembali.</p>
                </div>
            <?php else: ?>
                <?php foreach ($documents as $doc): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <div>
                                <div class="item-title"><?= $e($doc['original_name']) ?></div>
                                <div class="form-hint">
                                    <?= number_format(((int) $doc['size_bytes']) / 1024, 1) ?> KB ·
                                    <?= $e($formatDate((string) $doc['created_at'], true)) ?>
                                </div>
                                <?php if (!empty($doc['description'])): ?>
                                    <div class="form-hint"><?= $e($doc['description']) ?></div>
                                <?php endif; ?>
                            </div>
                            <div class="item-actions">
                                <a href="/documents/<?= (int) $doc['id'] ?>/download" class="btn btn-sm">Unduh</a>
                                <form method="post" action="/documents/<?= (int) $doc['id'] ?>/delete" class="inline-form" data-confirm="Hapus berkas ini secara permanen?">
                                    <?= $csrfField ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Template Rencana Pembelajaran (<?= count($plans) ?>)</h2>
        </div>

        <?php if ($plans === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada template rencana</div>
                <p class="text-muted mb-0">Rencana yang sudah dibuat bisa diduplikasi sebagai template untuk kelas/semester berikutnya.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($plans as $lp): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <div>
                                <a href="/teaching/plans/<?= (int) $lp['id'] ?>" class="item-title"><?= $e($lp['title']) ?></a>
                                <div class="form-hint">
                                    <?= $e(trim(($lp['subject_name'] ?? '') . ' · ' . ($lp['class_name'] ?? ''), ' ·')) ?: 'Umum' ?>
                                    <?= !empty($lp['topic']) ? ' — ' . $e($lp['topic']) : '' ?>
                                </div>
                            </div>
                            <form method="post" action="/teaching/plans/<?= (int) $lp['id'] ?>/duplicate" class="inline-form">
                                <?= $csrfField ?>
                                <button type="submit" class="btn btn-teaching btn-sm">Duplikasi Template</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
