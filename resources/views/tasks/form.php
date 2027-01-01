<div class="page-header">
    <div>
        <h1 class="page-title"><?= $mode === 'edit' ? 'Edit Tugas' : 'Tambah Tugas' ?></h1>
        <p class="page-subtitle">Semua input divalidasi di server.</p>
    </div>
    <div class="page-actions">
        <a href="/tasks" class="btn">Kembali</a>
    </div>
</div>

<div class="card">
    <form method="post" action="<?= $e($action) ?>" class="form-stack">
        <?= $csrfField ?>

        <div class="form-group">
            <label for="title" class="form-label">Judul Tugas *</label>
            <input type="text" id="title" name="title" class="form-control" value="<?= $e($task['title'] ?? '') ?>" required maxlength="180">
            <?php if (!empty($errors['title'])): ?>
                <span class="form-error"><?= $e($errors['title']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="due_at" class="form-label">Tenggat Waktu (Opsional)</label>
                <input type="datetime-local" id="due_at" name="due_at" class="form-control" value="<?= $e($task['due_at_local'] ?? '') ?>">
                <?php if (!empty($errors['due_at'])): ?>
                    <span class="form-error"><?= $e($errors['due_at']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="assigned_to" class="form-label">Penanggung Jawab (Opsional)</label>
                <select id="assigned_to" name="assigned_to" class="form-control">
                    <option value="">— Belum ditentukan —</option>
                    <?php foreach ($activeUsers as $u): ?>
                        <option value="<?= (int) $u['id'] ?>"<?= (string) ($task['assigned_to'] ?? '') === (string) $u['id'] ? ' selected' : '' ?>>
                            <?= $e($u['full_name']) ?> (<?= $e($u['username']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['assigned_to'])): ?>
                    <span class="form-error"><?= $e($errors['assigned_to']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="status" class="form-label">Status</label>
                <select id="status" name="status" class="form-control">
                    <option value="open"<?= ($task['status'] ?? '') === 'open' ? ' selected' : '' ?>>Terbuka</option>
                    <option value="in_progress"<?= ($task['status'] ?? '') === 'in_progress' ? ' selected' : '' ?>>Dikerjakan</option>
                    <option value="done"<?= ($task['status'] ?? '') === 'done' ? ' selected' : '' ?>>Selesai</option>
                    <option value="cancelled"<?= ($task['status'] ?? '') === 'cancelled' ? ' selected' : '' ?>>Dibatalkan</option>
                </select>
                <?php if (!empty($errors['status'])): ?>
                    <span class="form-error"><?= $e($errors['status']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="priority" class="form-label">Prioritas</label>
                <select id="priority" name="priority" class="form-control">
                    <option value="low"<?= ($task['priority'] ?? '') === 'low' ? ' selected' : '' ?>>Rendah</option>
                    <option value="normal"<?= ($task['priority'] ?? '') === 'normal' ? ' selected' : '' ?>>Normal</option>
                    <option value="high"<?= ($task['priority'] ?? '') === 'high' ? ' selected' : '' ?>>Tinggi</option>
                </select>
                <?php if (!empty($errors['priority'])): ?>
                    <span class="form-error"><?= $e($errors['priority']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="module" class="form-label">Modul</label>
                <select id="module" name="module" class="form-control">
                    <?php foreach ($allowedModules as $mod): ?>
                        <option value="<?= $e($mod) ?>"<?= ($task['module'] ?? '') === $mod ? ' selected' : '' ?>>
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
                        <option value="<?= $e($vis) ?>"<?= ($task['visibility'] ?? '') === $vis ? ' selected' : '' ?>>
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
            <label for="description" class="form-label">Deskripsi (Opsional)</label>
            <textarea id="description" name="description" class="form-control" maxlength="2000"><?= $e($task['description'] ?? '') ?></textarea>
            <?php if (!empty($errors['description'])): ?>
                <span class="form-error"><?= $e($errors['description']) ?></span>
            <?php endif; ?>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-primary"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Tugas' ?></button>
            <a href="/tasks" class="btn">Batal</a>
        </div>
    </form>
</div>
