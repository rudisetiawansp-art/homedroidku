<div class="page-header">
    <div>
        <h1 class="page-title"><?= $mode === 'edit' ? 'Edit Agenda' : 'Tambah Agenda' ?></h1>
        <p class="page-subtitle">Waktu disimpan sebagai UTC dan ditampilkan dalam zona waktu <?= $e($appSettings['timezone']) ?>.</p>
    </div>
    <div class="page-actions">
        <a href="/calendar" class="btn">Kembali</a>
    </div>
</div>

<div class="card">
    <form method="post" action="<?= $e($action) ?>" class="form-stack">
        <?= $csrfField ?>

        <div class="form-group">
            <label for="title" class="form-label">Judul Agenda *</label>
            <input type="text" id="title" name="title" class="form-control" value="<?= $e($event['title'] ?? '') ?>" required maxlength="180">
            <?php if (!empty($errors['title'])): ?>
                <span class="form-error"><?= $e($errors['title']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="starts_at" class="form-label">Waktu Mulai *</label>
                <input type="datetime-local" id="starts_at" name="starts_at" class="form-control" value="<?= $e($event['starts_at_local'] ?? '') ?>" required>
                <?php if (!empty($errors['starts_at'])): ?>
                    <span class="form-error"><?= $e($errors['starts_at']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="ends_at" class="form-label">Waktu Selesai (Opsional)</label>
                <input type="datetime-local" id="ends_at" name="ends_at" class="form-control" value="<?= $e($event['ends_at_local'] ?? '') ?>">
                <?php if (!empty($errors['ends_at'])): ?>
                    <span class="form-error"><?= $e($errors['ends_at']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="checkbox-row">
            <input type="checkbox" id="all_day" name="all_day" value="1"<?= !empty($event['all_day']) ? ' checked' : '' ?>>
            <label for="all_day" class="form-label mb-0">Agenda seharian</label>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="module" class="form-label">Modul</label>
                <select id="module" name="module" class="form-control">
                    <?php foreach ($allowedModules as $mod): ?>
                        <option value="<?= $e($mod) ?>"<?= ($event['module'] ?? '') === $mod ? ' selected' : '' ?>>
                            <?= $e(ucfirst($mod)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['module'])): ?>
                    <span class="form-error"><?= $e($errors['module']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="visibility" class="form-label">Visibilitas</label>
                <select id="visibility" name="visibility" class="form-control">
                    <?php foreach ($allowedVisibilities as $vis): ?>
                        <option value="<?= $e($vis) ?>"<?= ($event['visibility'] ?? '') === $vis ? ' selected' : '' ?>>
                            <?= $vis === 'private' ? 'Privat (Owner saja)' : 'Bersama (Keluarga)' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['visibility'])): ?>
                    <span class="form-error"><?= $e($errors['visibility']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="location" class="form-label">Lokasi (Opsional)</label>
            <input type="text" id="location" name="location" class="form-control" value="<?= $e($event['location'] ?? '') ?>" maxlength="180">
            <?php if (!empty($errors['location'])): ?>
                <span class="form-error"><?= $e($errors['location']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="description" class="form-label">Deskripsi (Opsional)</label>
            <textarea id="description" name="description" class="form-control" maxlength="2000"><?= $e($event['description'] ?? '') ?></textarea>
            <?php if (!empty($errors['description'])): ?>
                <span class="form-error"><?= $e($errors['description']) ?></span>
            <?php endif; ?>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-primary"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Agenda' ?></button>
            <a href="/calendar" class="btn">Batal</a>
        </div>
    </form>
</div>
