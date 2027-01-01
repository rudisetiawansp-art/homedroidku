<div class="page-header">
    <div>
        <h1 class="page-title">Pengaturan &amp; Backup</h1>
        <p class="page-subtitle">Khusus Owner. Rahasia/API key AI tidak disimpan di database ini.</p>
    </div>
</div>

<div class="grid grid-2">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Pengaturan Aplikasi</h2>
        </div>

        <form method="post" action="/settings" class="form-stack">
            <?= $csrfField ?>

            <div class="form-group">
                <label for="app_name" class="form-label">Nama Aplikasi *</label>
                <input type="text" id="app_name" name="app_name" class="form-control" value="<?= $e($settings['app_name'] ?? 'MyWork') ?>" required maxlength="80">
                <?php if (!empty($errors['app_name'])): ?>
                    <span class="form-error"><?= $e($errors['app_name']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="timezone" class="form-label">Zona Waktu Tampilan *</label>
                <input type="text" id="timezone" name="timezone" class="form-control" value="<?= $e($settings['timezone'] ?? 'Asia/Jakarta') ?>" required>
                <span class="form-hint">Contoh: Asia/Jakarta, Asia/Makassar, Asia/Jayapura. Database tetap menyimpan UTC.</span>
                <?php if (!empty($errors['timezone'])): ?>
                    <span class="form-error"><?= $e($errors['timezone']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="date_format" class="form-label">Format Tanggal</label>
                <select id="date_format" name="date_format" class="form-control">
                    <?php foreach ($allowedDateFormats as $fmt): ?>
                        <option value="<?= $e($fmt) ?>"<?= ($settings['date_format'] ?? '') === $fmt ? ' selected' : '' ?>>
                            <?= $e($fmt) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['date_format'])): ?>
                    <span class="form-error"><?= $e($errors['date_format']) ?></span>
                <?php endif; ?>
            </div>

            <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
        </form>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Backup Database &amp; Uploads</h2>
        </div>

        <p class="text-muted">
            Backup menggunakan <code>VACUUM INTO</code> (aman untuk SQLite WAL) dan mengarsipkan direktori <code>uploads</code> secara terpisah lengkap dengan checksum SHA-256.
        </p>

        <div class="alert alert-info">
            <strong>Backup terakhir:</strong>
            <?= !empty($settings['last_backup_at']) ? $e($formatDate((string) $settings['last_backup_at'], true)) : 'Belum pernah dijalankan' ?>
        </div>

        <form method="post" action="/settings/backup">
            <?= $csrfField ?>
            <button type="submit" class="btn btn-teaching">Jalankan Backup Sekarang</button>
        </form>

        <p class="form-hint mt-3 mb-0">
            CLI backup: <code>php bin/backup.php [folder_tujuan]</code><br>
            Uji restore: <code>php bin/restore.php &lt;folder_backup&gt; &lt;folder_uji&gt;</code>
        </p>
    </section>
</div>

<section class="card mt-4">
    <div class="card-header">
        <h2 class="card-title">Log Audit Terbaru</h2>
        <span class="form-hint">Maksimal 25 catatan terakhir</span>
    </div>

    <?php if ($recentAudits === []): ?>
        <div class="empty-state">
            <div class="empty-state-title">Belum ada catatan audit</div>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Aktor</th>
                        <th>Tindakan</th>
                        <th>Entitas</th>
                        <th>Hasil</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentAudits as $log): ?>
                        <tr>
                            <td><?= $e($formatDate((string) $log['created_at'], true)) ?></td>
                            <td><?= $e($log['actor_username'] ?? 'Sistem/Anonim') ?></td>
                            <td><code><?= $e($log['action']) ?></code></td>
                            <td><?= $e(($log['entity_type'] ?? '—') . ($log['entity_id'] !== null ? ' #' . $log['entity_id'] : '')) ?></td>
                            <td>
                                <span class="badge <?= $log['result'] === 'success' ? 'badge-done' : ($log['result'] === 'denied' ? 'badge-cancelled' : 'badge-open') ?>">
                                    <?= $e(strtoupper((string) $log['result'])) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
