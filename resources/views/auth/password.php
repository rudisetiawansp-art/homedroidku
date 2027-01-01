<div class="page-header">
    <div>
        <h1 class="page-title">Ubah Password</h1>
        <p class="page-subtitle">Gunakan minimal 8 karakter yang sulit ditebak.</p>
    </div>
</div>

<div class="card">
    <form method="post" action="/profile/password" class="form-stack">
        <?= $csrfField ?>

        <div class="form-group">
            <label for="current_password" class="form-label">Password Saat Ini</label>
            <input type="password" id="current_password" name="current_password" class="form-control" required autocomplete="current-password">
            <?php if (!empty($errors['current_password'])): ?>
                <span class="form-error"><?= $e($errors['current_password']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="new_password" class="form-label">Password Baru</label>
                <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8" autocomplete="new-password">
                <?php if (!empty($errors['new_password'])): ?>
                    <span class="form-error"><?= $e($errors['new_password']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="confirm_password" class="form-label">Konfirmasi Password Baru</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="8" autocomplete="new-password">
                <?php if (!empty($errors['confirm_password'])): ?>
                    <span class="form-error"><?= $e($errors['confirm_password']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-primary">Simpan Password Baru</button>
            <a href="/" class="btn">Batal</a>
        </div>
    </form>
</div>
