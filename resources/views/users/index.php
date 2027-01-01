<div class="page-header">
    <div>
        <h1 class="page-title">Manajemen Pengguna</h1>
        <p class="page-subtitle">Khusus Owner. Setiap anggota keluarga menggunakan akun individual (bukan akun bersama).</p>
    </div>
</div>

<div class="grid grid-2">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Tambah Akun Baru</h2>
        </div>

        <form method="post" action="/users" class="form-stack">
            <?= $csrfField ?>

            <div class="form-group">
                <label for="full_name" class="form-label">Nama Lengkap *</label>
                <input type="text" id="full_name" name="full_name" class="form-control" value="<?= $e($form['full_name'] ?? '') ?>" required maxlength="120">
                <?php if (!empty($errors['full_name'])): ?>
                    <span class="form-error"><?= $e($errors['full_name']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="username" class="form-label">Username *</label>
                <input type="text" id="username" name="username" class="form-control" value="<?= $e($form['username'] ?? '') ?>" required maxlength="32">
                <?php if (!empty($errors['username'])): ?>
                    <span class="form-error"><?= $e($errors['username']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="password" class="form-label">Password Sementara (min 8 karakter) *</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8" autocomplete="new-password">
                <span class="form-hint">Pengguna akan diminta mengganti password saat pertama kali login.</span>
                <?php if (!empty($errors['password'])): ?>
                    <span class="form-error"><?= $e($errors['password']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="role" class="form-label">Peran</label>
                <select id="role" name="role" class="form-control">
                    <option value="family_member"<?= ($form['role'] ?? '') === 'family_member' ? ' selected' : '' ?>>Family Member (Bakery &amp; Bersama)</option>
                    <option value="owner"<?= ($form['role'] ?? '') === 'owner' ? ' selected' : '' ?>>Owner (Akses Penuh)</option>
                </select>
                <?php if (!empty($errors['role'])): ?>
                    <span class="form-error"><?= $e($errors['role']) ?></span>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary">Buat Akun</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Daftar Akun (<?= count($users) ?>)</h2>
        </div>

        <div class="item-list">
            <?php foreach ($users as $u): ?>
                <article class="item-card">
                    <div class="item-card-top">
                        <div>
                            <div class="item-title"><?= $e($u['full_name']) ?></div>
                            <div class="form-hint">@<?= $e($u['username']) ?></div>
                        </div>
                        <div class="item-actions">
                            <span class="badge <?= $u['role'] === 'owner' ? 'badge-teaching' : 'badge-bakery' ?>">
                                <?= $u['role'] === 'owner' ? 'Owner' : 'Family Member' ?>
                            </span>
                            <span class="badge <?= (int) $u['is_active'] === 1 ? 'badge-done' : 'badge-cancelled' ?>">
                                <?= (int) $u['is_active'] === 1 ? '✓ Aktif' : '✕ Nonaktif' ?>
                            </span>
                        </div>
                    </div>

                    <div class="item-meta">
                        <span>Login terakhir: <?= $u['last_login_at'] ? $e($formatDate((string) $u['last_login_at'], true)) : 'Belum pernah' ?></span>
                    </div>

                    <?php if ((int) $u['id'] !== (int) ($currentUser['id'] ?? 0)): ?>
                        <div class="item-actions mt-2">
                            <form method="post" action="/users/<?= (int) $u['id'] ?>/status" class="inline-form">
                                <?= $csrfField ?>
                                <button type="submit" class="btn btn-sm">
                                    <?= (int) $u['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                </button>
                            </form>

                            <form method="post" action="/users/<?= (int) $u['id'] ?>/reset-password" class="inline-form">
                                <?= $csrfField ?>
                                <input type="password" name="new_password" class="form-control" placeholder="Password baru (min 8)" minlength="8" required>
                                <button type="submit" class="btn btn-sm">Reset</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</div>
