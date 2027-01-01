<?php if (!empty($error)): ?>
    <div class="alert alert-error" role="alert"><?= $e($error) ?></div>
<?php endif; ?>

<?php if (isset($hasOwner) && !$hasOwner): ?>
    <div class="alert alert-warning">
        Akun Owner pertama belum dibuat. Jalankan perintah CLI:
        <code>php bin/create-owner.php</code> pada server.
    </div>
<?php endif; ?>

<form method="post" action="/login" class="form-stack" autocomplete="on">
    <?= $csrfField ?>

    <div class="form-group">
        <label for="username" class="form-label">Username</label>
        <input
            type="text"
            id="username"
            name="username"
            class="form-control"
            value="<?= $e($username ?? '') ?>"
            required
            autofocus
            autocomplete="username"
        >
    </div>

    <div class="form-group">
        <label for="password" class="form-label">Password</label>
        <input
            type="password"
            id="password"
            name="password"
            class="form-control"
            required
            autocomplete="current-password"
        >
    </div>

    <button type="submit" class="btn btn-primary btn-block">Masuk</button>
</form>

<p class="form-hint mt-3 mb-0">
    Akses privat hanya untuk Owner dan anggota keluarga terdaftar melalui jaringan Tailscale.
</p>
