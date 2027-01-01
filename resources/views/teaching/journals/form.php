<div class="page-header">
    <div>
        <h1 class="page-title"><?= $mode === 'edit' ? 'Edit Jurnal Mengajar' : 'Catat Jurnal Mengajar' ?></h1>
        <p class="page-subtitle">Dokumentasikan pelaksanaan aktual, hasil belajar, dan refleksi kelas (tanpa data pribadi siswa).</p>
    </div>
    <div class="page-actions">
        <a href="/teaching/journals" class="btn">Kembali</a>
    </div>
</div>

<div class="card">
    <form method="post" action="<?= $e($action) ?>" class="form-stack" data-local-draft="teaching_journal_<?= $e($mode) ?>">
        <?= $csrfField ?>

        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="teaching_date" class="form-label">Tanggal Pelaksanaan Aktual *</label>
                <input type="date" id="teaching_date" name="teaching_date" class="form-control" value="<?= $e($journal['teaching_date'] ?? '') ?>" required>
                <?php if (!empty($errors['teaching_date'])): ?>
                    <span class="form-error"><?= $e($errors['teaching_date']) ?></span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="lesson_plan_id" class="form-label">Tautkan ke Rencana Pembelajaran (Opsional)</label>
                <select id="lesson_plan_id" name="lesson_plan_id" class="form-control">
                    <option value="">— Tanpa Tautan Rencana —</option>
                    <?php foreach ($plans as $lp): ?>
                        <option value="<?= (int) $lp['id'] ?>"<?= (string) ($journal['lesson_plan_id'] ?? '') === (string) $lp['id'] ? ' selected' : '' ?>>
                            <?= $e($lp['title']) ?><?= !empty($lp['plan_date']) ? ' (' . $e($lp['plan_date']) . ')' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (!empty($errors['lesson_plan_id'])): ?>
                    <span class="form-error"><?= $e($errors['lesson_plan_id']) ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-group">
            <label for="actual_topic" class="form-label">Topik / Materi Aktual *</label>
            <input type="text" id="actual_topic" name="actual_topic" class="form-control" value="<?= $e($journal['actual_topic'] ?? '') ?>" required maxlength="250">
            <?php if (!empty($errors['actual_topic'])): ?>
                <span class="form-error"><?= $e($errors['actual_topic']) ?></span>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="implementation_notes" class="form-label">Catatan Proses Pelaksanaan</label>
            <textarea id="implementation_notes" name="implementation_notes" class="form-control" maxlength="5000"><?= $e($journal['implementation_notes'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label for="learning_outcomes" class="form-label">Hasil Pembelajaran / Capaian Umum</label>
            <textarea id="learning_outcomes" name="learning_outcomes" class="form-control" maxlength="4000"><?= $e($journal['learning_outcomes'] ?? '') ?></textarea>
        </div>

        <div class="form-group">
            <label for="reflection" class="form-label">Refleksi &amp; Tindak Lanjut</label>
            <textarea id="reflection" name="reflection" class="form-control" maxlength="4000"><?= $e($journal['reflection'] ?? '') ?></textarea>
        </div>

        <?php if ($mode === 'create'): ?>
            <div class="checkbox-row">
                <input type="checkbox" id="mark_plan_used" name="mark_plan_used" value="1"<?= ($journal['mark_plan_used'] ?? '1') === '1' ? ' checked' : '' ?>>
                <label for="mark_plan_used" class="form-label mb-0">Otomatis tandai rencana pembelajaran terkait sebagai "Digunakan (Used)"</label>
            </div>
        <?php endif; ?>

        <div class="page-actions">
            <button type="submit" class="btn btn-teaching"><?= $mode === 'edit' ? 'Simpan Perubahan' : 'Simpan Jurnal' ?></button>
            <button type="button" class="btn btn-sm" data-clear-draft="teaching_journal_<?= $e($mode) ?>">Hapus Draft Lokal</button>
            <a href="/teaching/journals" class="btn">Batal</a>
            <span class="form-hint" data-draft-status></span>
        </div>
    </form>
</div>
