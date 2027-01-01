<div class="page-header">
    <div>
        <h1 class="page-title">Unggah Dokumen</h1>
        <p class="page-subtitle">Tipe yang diizinkan: PDF, PNG, JPG, WebP, TXT, CSV, MD, DOCX, XLSX, PPTX (maks 10 MB).</p>
    </div>
    <div class="page-actions">
        <a href="/documents" class="btn">Kembali</a>
    </div>
</div>

<div class="card">
    <form method="post" action="/documents/upload" enctype="multipart/form-data" class="form-stack">
        <?= $csrfField ?>

        <div class="form-group">
            <label for="document_file" class="form-label">Pilih File *</label>
            <input type="file" id="document_file" name="document_file" class="form-control" required>
            <span class="form-hint">Nama file fisik akan diacak (UUID) dan diverifikasi tipe MIME-nya di server.</span>
            <?php if (!empty($errors['document_file'])): ?>
                <span class="form-error"><?= $e($errors['document_file']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="module" class="form-label">Modul</label>
                <select id="module" name="module" class="form-control">
                    <option value="personal"<?= ($form['module'] ?? '') === 'personal' ? ' selected' : '' ?>>Personal (Privat)</option>
                    <option value="teaching"<?= ($form['module'] ?? '') === 'teaching' ? ' selected' : '' ?>>Teaching (Privat Owner)</option>
                    <option value="bakery"<?= ($form['module'] ?? '') === 'bakery' ? ' selected' : '' ?>>Bakery</option>
                    <option value="shared"<?= ($form['module'] ?? '') === 'shared' ? ' selected' : '' ?>>Shared</option>
                </select>
            </div>

            <div class="form-group">
                <label for="visibility" class="form-label">Visibilitas</label>
                <select id="visibility" name="visibility" class="form-control">
                    <option value="private"<?= ($form['visibility'] ?? '') === 'private' ? ' selected' : '' ?>>Privat (Owner saja)</option>
                    <option value="shared"<?= ($form['visibility'] ?? '') === 'shared' ? ' selected' : '' ?>>Bersama (khusus Bakery/Shared)</option>
                </select>
                <span class="form-hint">Dokumen Personal &amp; Teaching selalu dikunci sebagai Privat.</span>
            </div>
        </div>

        <div class="form-group">
            <label for="description" class="form-label">Catatan / Deskripsi (Opsional)</label>
            <textarea id="description" name="description" class="form-control" maxlength="1000"><?= $e($form['description'] ?? '') ?></textarea>
            <?php if (!empty($errors['description'])): ?>
                <span class="form-error"><?= $e($errors['description']) ?></span>
            <?php endif; ?>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-primary">Unggah ke Penyimpanan Privat</button>
            <a href="/documents" class="btn">Batal</a>
        </div>
    </form>
</div>
