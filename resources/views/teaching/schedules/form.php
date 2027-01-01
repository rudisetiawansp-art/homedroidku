<div class="page-header">
    <div>
        <h1 class="page-title"><?= $mode === 'edit' ? 'Edit Jadwal Mengajar' : 'Tambah Jadwal Mengajar' ?></h1>
        <p class="page-subtitle">Jam selesai harus lebih besar dari jam mulai.</p>
    </div>
    <div class="page-actions">
        <a href="/teaching/schedules" class="btn">Kembali</a>
    </div>
</div>

<?php if ($subjects === [] || $classes === []): ?>
    <div class="alert alert-warning">
        Pastikan minimal satu Mata Pelajaran dan satu Kelas sudah dibuat di <a href="/teaching/master">Periode, Mapel &amp; Kelas</a>.
    </div>
<?php endif; ?>

<div class="card">
    <form method="post" action="<?= $e($action) ?>" class="form-stack">
        <?= $csrfField ?>

        <div class="form-group">
            <label for="academic_period_id" class="form-label">Periode Akademik (Opsional)</label>
            <select id="academic_period_id" name="academic_period_id" class="form-control">
                <option value="">— Tanpa Periode Spesifik —</option>
                <?php foreach ($periods as $p): ?>
                    <option value="<?= (int) $p['id'] ?>"<?= (string) ($schedule['academic_period_id'] ?? '') === (string) $p['id'] ? ' selected' : '' ?>>
                        <?= $e($p['label']) ?><?= (int) $p['is_active'] === 1 ? ' (Aktif)' : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (!empty($errors['academic_period_id'])): ?>
                <span class="form-error"><?= $e($errors['academic_period_id']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="subject_id" class="form-label">Mata Pelajaran *</label>
                <select id="subject_id" name="subject_id" class="form-control" required>
                    <option value="">— Pilih Mapel —</option>
                    <?php foreach ($subjects as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"<?= (string) ($schedule['subject_id'] ?? '') === (string) $s['id'] ? ' selected' : '' ?>>
                            <?= $e($s['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['subject_id'])): ?>
                    <span class="form-error"><?= $e($errors['subject_id']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="class_id" class="form-label">Kelas *</label>
                <select id="class_id" name="class_id" class="form-control" required>
                    <option value="">— Pilih Kelas —</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= (string) ($schedule['class_id'] ?? '') === (string) $c['id'] ? ' selected' : '' ?>>
                            <?= $e($c['name']) ?><?= !empty($c['academic_year']) ? ' (' . $e($c['academic_year']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['class_id'])): ?>
                    <span class="form-error"><?= $e($errors['class_id']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="weekday" class="form-label">Hari *</label>
                <select id="weekday" name="weekday" class="form-control" required>
                    <?php foreach ($weekdays as $num => $name): ?>
                        <option value="<?= $num ?>"<?= (string) ($schedule['weekday'] ?? '1') === (string) $num ? ' selected' : '' ?>>
                            <?= $e($name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="start_time" class="form-label">Jam Mulai *</label>
                    <input type="time" id="start_time" name="start_time" class="form-control" value="<?= $e($schedule['start_time'] ?? '') ?>" required>
                    <?php if (!empty($errors['start_time'])): ?>
                        <span class="form-error"><?= $e($errors['start_time']) ?></span>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label for="end_time" class="form-label">Jam Selesai *</label>
                    <input type="time" id="end_time" name="end_time" class="form-control" value="<?= $e($schedule['end_time'] ?? '') ?>" required>
                    <?php if (!empty($errors['end_time'])): ?>
                        <span class="form-error"><?= $e($errors['end_time']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="form-group">
            <label for="room" class="form-label">Ruang (Opsional)</label>
            <input type="text" id="room" name="room" class="form-control" value="<?= $e($schedule['room'] ?? '') ?>" placeholder="Contoh: R. 12 / Lab IPA" maxlength="80">
        </div>

        <div class="form-group">
            <label for="notes" class="form-label">Catatan (Opsional)</label>
            <textarea id="notes" name="notes" class="form-control" maxlength="500"><?= $e($schedule['notes'] ?? '') ?></textarea>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-teaching"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Jadwal' ?></button>
            <a href="/teaching/schedules" class="btn">Batal</a>
        </div>
    </form>
</div>
