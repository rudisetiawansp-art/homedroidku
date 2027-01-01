<div class="page-header">
    <div>
        <h1 class="page-title">Dokumen Privat</h1>
        <p class="page-subtitle">File disimpan di luar folder deployment dan hanya disajikan lewat controller berotorisasi.</p>
    </div>
    <div class="page-actions">
        <a href="/documents/upload" class="btn btn-primary">+ Unggah Dokumen</a>
    </div>
</div>

<form method="get" action="/documents" class="filter-bar">
    <input type="search" name="q" class="form-control" placeholder="Cari nama file atau catatan..." value="<?= $e($searchQuery ?? '') ?>">
    <select name="module" class="form-control" aria-label="Filter Modul">
        <option value="">Semua Kategori</option>
        <option value="personal"<?= ($moduleFilter ?? '') === 'personal' ? ' selected' : '' ?>>Personal</option>
        <option value="teaching"<?= ($moduleFilter ?? '') === 'teaching' ? ' selected' : '' ?>>Teaching</option>
        <option value="bakery"<?= ($moduleFilter ?? '') === 'bakery' ? ' selected' : '' ?>>Bakery</option>
        <option value="shared"<?= ($moduleFilter ?? '') === 'shared' ? ' selected' : '' ?>>Shared</option>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if (($moduleFilter ?? '') !== '' || ($searchQuery ?? '') !== ''): ?>
        <a href="/documents" class="btn">Reset</a>
    <?php endif; ?>
</form>

<?php if ($documents === []): ?>
    <div class="card">
        <div class="empty-state">
            <div class="empty-state-title">Belum ada dokumen tersimpan</div>
            <p class="text-muted">Unggah perangkat ajar, template, atau dokumen penting ke penyimpanan privat.</p>
            <a href="/documents/upload" class="btn btn-primary mt-2">+ Unggah Dokumen</a>
        </div>
    </div>
<?php else: ?>
    <div class="card table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Nama File</th>
                    <th>Modul &amp; Akses</th>
                    <th>Ukuran</th>
                    <th>Diunggah</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($documents as $doc): ?>
                    <tr>
                        <td>
                            <div class="item-title"><?= $e($doc['original_name']) ?></div>
                            <div class="form-hint"><?= $e($doc['mime_type']) ?></div>
                            <?php if (!empty($doc['description'])): ?>
                                <div class="form-hint"><?= $e($doc['description']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge badge-<?= $e($doc['module'] === 'personal' ? 'general' : $doc['module']) ?>">
                                <?= $e(ucfirst((string) $doc['module'])) ?>
                            </span>
                            <span class="badge badge-<?= $e($doc['visibility']) ?>">
                                <?= $doc['visibility'] === 'private' ? '🔒 Privat' : '👥 Bersama' ?>
                            </span>
                        </td>
                        <td><?= number_format(((int) $doc['size_bytes']) / 1024, 1) ?> KB</td>
                        <td><?= $e($formatDate((string) $doc['created_at'], true)) ?></td>
                        <td>
                            <div class="item-actions">
                                <a href="/documents/<?= (int) $doc['id'] ?>/download" class="btn btn-sm">Unduh</a>
                                <form method="post" action="/documents/<?= (int) $doc['id'] ?>/delete" class="inline-form" data-confirm="Hapus dokumen ini secara permanen?">
                                    <?= $csrfField ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
