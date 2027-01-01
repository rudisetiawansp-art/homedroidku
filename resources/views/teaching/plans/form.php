<div class="page-header">
    <div>
        <h1 class="page-title"><?= $mode === 'edit' ? 'Edit Rencana Pembelajaran' : 'Buat Rencana Pembelajaran' ?></h1>
        <p class="page-subtitle">Hindari mencantumkan data pribadi siswa; simpan fokus pada tujuan, materi, aktivitas, dan asesmen.</p>
    </div>
    <div class="page-actions">
        <a href="<?= $mode === 'edit' ? '/teaching/plans/' . (int) ($plan['id'] ?? 0) : '/teaching/plans' ?>" class="btn">Kembali</a>
    </div>
</div>

<div class="card">
    <form method="post" action="<?= $e($action) ?>" class="form-stack" data-local-draft="lesson_plan_<?= $e($mode) ?>">
        <?= $csrfField ?>

        <div class="form-group">
            <label for="title" class="form-label">Judul Rencana Pembelajaran *</label>
            <input type="text" id="title" name="title" class="form-control" value="<?= $e($plan['title'] ?? '') ?>" placeholder="Contoh: Pertemuan 3 — Persamaan Linear Satu Variabel" required maxlength="200">
            <?php if (!empty($errors['title'])): ?>
                <span class="form-error"><?= $e($errors['title']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="plan_date" class="form-label">Tanggal Rencana (Opsional)</label>
                <input type="date" id="plan_date" name="plan_date" class="form-control" value="<?= $e($plan['plan_date'] ?? '') ?>">
                <?php if (!empty($errors['plan_date'])): ?>
                    <span class="form-error"><?= $e($errors['plan_date']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="status" class="form-label">Status</label>
                <select id="status" name="status" class="form-control">
                    <option value="draft"<?= ($plan['status'] ?? 'draft') === 'draft' ? ' selected' : '' ?>>Draft</option>
                    <option value="ready"<?= ($plan['status'] ?? '') === 'ready' ? ' selected' : '' ?>>Siap Digunakan (Ready)</option>
                    <option value="used"<?= ($plan['status'] ?? '') === 'used' ? ' selected' : '' ?>>Sudah Digunakan (Used)</option>
                    <option value="archived"<?= ($plan['status'] ?? '') === 'archived' ? ' selected' : '' ?>>Arsip</option>
                </select>
            </div>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="teaching_schedule_id" class="form-label">Tautkan ke Jadwal Mengajar (Opsional)</label>
                <select id="teaching_schedule_id" name="teaching_schedule_id" class="form-control">
                    <option value="">— Tanpa Tautan Jadwal —</option>
                    <?php foreach ($schedules as $sc): ?>
                        <option value="<?= (int) $sc['id'] ?>"<?= (string) ($plan['teaching_schedule_id'] ?? '') === (string) $sc['id'] ? ' selected' : '' ?>>
                            <?= $e($weekdays[(int) $sc['weekday']] ?? '') ?> <?= $e($sc['start_time']) ?>–<?= $e($sc['end_time']) ?> · <?= $e($sc['subject_name']) ?> (<?= $e($sc['class_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <span class="form-hint">Jika dipilih, periode/mapel/kelas kosong akan otomatis diisi dari jadwal.</span>
            </div>

            <div class="form-group">
                <label for="academic_period_id" class="form-label">Periode Akademik</label>
                <select id="academic_period_id" name="academic_period_id" class="form-control">
                    <option value="">— Pilih Periode —</option>
                    <?php foreach ($periods as $p): ?>
                        <option value="<?= (int) $p['id'] ?>"<?= (string) ($plan['academic_period_id'] ?? '') === (string) $p['id'] ? ' selected' : '' ?>>
                            <?= $e($p['label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="subject_id" class="form-label">Mata Pelajaran</label>
                <select id="subject_id" name="subject_id" class="form-control">
                    <option value="">— Pilih Mapel —</option>
                    <?php foreach ($subjects as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"<?= (string) ($plan['subject_id'] ?? '') === (string) $s['id'] ? ' selected' : '' ?>>
                            <?= $e($s['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="class_id" class="form-label">Kelas</label>
                <select id="class_id" name="class_id" class="form-control">
                    <option value="">— Pilih Kelas —</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= (string) ($plan['class_id'] ?? '') === (string) $c['id'] ? ' selected' : '' ?>>
                            <?= $e($c['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="form-group">
            <label for="topic" class="form-label">Materi / Topik Utama</label>
            <input type="text" id="topic" name="topic" class="form-control" value="<?= $e($plan['topic'] ?? '') ?>" maxlength="250">
        </div>

        <div class="form-group">
            <label for="learning_objectives" class="form-label">Tujuan Pembelajaran</label>
            <textarea id="learning_objectives" name="learning_objectives" class="form-control" maxlength="4000"><?= $e($plan['learning_objectives'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label for="learning_activities" class="form-label">Aktivitas Pembelajaran (Pendahuluan, Inti, Penutup)</label>
            <textarea id="learning_activities" name="learning_activities" class="form-control" maxlength="6000"><?= $e($plan['learning_activities'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label for="learning_materials" class="form-label">Sumber / Bahan Ajar</label>
            <textarea id="learning_materials" name="learning_materials" class="form-control" maxlength="4000"><?= $e($plan['learning_materials'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label for="assessment_plan" class="form-label">Rencana Asesmen</label>
            <textarea id="assessment_plan" name="assessment_plan" class="form-control" maxlength="4000"><?= $e($plan['assessment_plan'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label for="reflection" class="form-label">Catatan / Refleksi Awal (Opsional)</label>
            <textarea id="reflection" name="reflection" class="form-control" maxlength="4000"><?= $e($plan['reflection'] ?? '') ?></textarea>
        </div>

        <div class="page-actions">
            <button type="submit" class="btn btn-teaching"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Rencana' ?></button>
            <button type="button" class="btn btn-sm" data-clear-draft="lesson_plan_<?= $e($mode) ?>">Hapus Draft Lokal</button>
            <a href="/teaching/plans" class="btn">Batal</a>
            <span class="form-hint" data-draft-status></span>
        </div>
    </form>
</div>
