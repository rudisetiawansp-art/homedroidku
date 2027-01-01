<div class="page-header">
    <div>
        <h1 class="page-title"><?= $mode === 'edit' ? 'Edit Pelanggan' : 'Tambah Pelanggan' ?></h1>
        <p class="page-subtitle">Simpan nomor kontak dan catatan preferensi pelanggan.</p>
    </div>
    <div class="page-actions">
        <a href="/bakery/customers" class="btn">Kembali</a>
    </div>
</div>

<div class="card">
    <form method="post" action="<?= $e($action) ?>" class="form-stack">
        <?= $csrfField ?>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="name" class="form-label">Nama Pelanggan *</label>
                <input type="text" id="name" name="name" class="form-control" value="<?= $e($customer['name'] ?? '') ?>" required maxlength="140">
                <?php if (!empty($errors['name'])): ?>
                    <span class="form-error"><?= $e($errors['name']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="phone" class="form-label">Nomor Kontak / WhatsApp</label>
                <input type="text" id="phone" name="phone" class="form-control" value="<?= $e($customer['phone'] ?? '') ?>" maxlength="40">
                <?php if (!empty($errors['phone'])): ?>
                    <span class="form-error"><?= $e($errors['phone']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="email" class="form-label">Email (Opsional)</label>
            <input type="email" id="email" name="email" class="form-control" value="<?= $e($customer['email'] ?? '') ?>" maxlength="140">
            <?php if (!empty($errors['email'])): ?>
                <span class="form-error"><?= $e($errors['email']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="address" class="form-label">Alamat (Opsional)</label>
            <textarea id="address" name="address" class="form-control" maxlength="400"><?= $e($customer['address'] ?? '') ?></textarea>
            <?php if (!empty($errors['address'])): ?>
                <span class="form-error"><?= $e($errors['address']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="notes" class="form-label">Catatan (Opsional)</label>
            <textarea id="notes" name="notes" class="form-control" maxlength="1000"><?= $e($customer['notes'] ?? '') ?></textarea>
            <?php if (!empty($errors['notes'])): ?>
                <span class="form-error"><?= $e($errors['notes']) ?></span>
            <?php endif; ?>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-bakery"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Pelanggan' ?></button>
            <a href="/bakery/customers" class="btn">Batal</a>
        </div>
    </form>
</div>
