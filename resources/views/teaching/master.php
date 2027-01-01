<div class="page-header">
    <div>
        <h1 class="page-title">Periode, Mapel &amp; Kelas</h1>
        <p class="page-subtitle">Siapkan master data akademik sebelum menyusun jadwal dan rencana pembelajaran.</p>
    </div>
    <div class="page-actions">
        <a href="/teaching/schedules" class="btn btn-teaching">Jadwal Mengajar</a>
        <a href="/teaching" class="btn">Ringkasan</a>
    </div>
</div>

<section class="card card-teaching">
    <div class="card-header">
        <h2 class="card-title">Tahun Pelajaran &amp; Semester (<?= count($periods) ?>)</h2>
    </div>

    <form method="post" action="/teaching/periods" class="form-stack">
        <?= $csrfField ?>
        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="label" class="form-label">Label Periode *</label>
                <input type="text" id="label" name="label" class="form-control" placeholder="Contoh: TA 2026/2027 Semester Genap" required maxlength="120">
            </div>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="academic_year" class="form-label">Tahun Pelajaran *</label>
                    <input type="text" id="academic_year" name="academic_year" class="form-control" placeholder="2026/2027" required maxlength="30">
                </div>
                <div class="form-group">
                    <label for="semester" class="form-label">Semester *</label>
                    <select id="semester" name="semester" class="form-control">
                        <option value="ganjil">Ganjil</option>
                        <option value="genap">Genap</option>
                        <option value="antara">Antara</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="form-row form-row-2">
            <div class="form-group">
                <label for="starts_on" class="form-label">Tanggal Mulai (Opsional)</label>
                <input type="date" id="starts_on" name="starts_on" class="form-control">
            </div>
            <div class="form-group">
                <label for="ends_on" class="form-label">Tanggal Selesai (Opsional)</label>
                <input type="date" id="ends_on" name="ends_on" class="form-control">
            </div>
        </div>
        <div class="checkbox-row">
            <input type="checkbox" id="is_active" name="is_active" value="1" checked>
            <label for="is_active" class="form-label mb-0">Jadikan periode akademik aktif</label>
        </div>
        <div>
            <button type="submit" class="btn btn-teaching btn-sm">Tambah Periode</button>
        </div>
    </form>

    <?php if ($periods !== []): ?>
        <div class="item-list mt-4">
            <?php foreach ($periods as $p): ?>
                <article class="item-card">
                    <div class="item-card-top">
                        <div>
                            <div class="item-title"><?= $e($p['label']) ?></div>
                            <div class="item-meta">
                                <span><?= $e($p['academic_year']) ?> · Semester <?= $e(ucfirst((string) $p['semester'])) ?></span>
                                <?php if (!empty($p['starts_on']) || !empty($p['ends_on'])): ?>
                                    <span><?= $e($p['starts_on'] ?? '—') ?> s.d. <?= $e($p['ends_on'] ?? '—') ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="item-actions">
                            <?php if ((int) $p['is_active'] === 1): ?>
                                <span class="badge badge-teaching">★ Aktif</span>
                            <?php else: ?>
                                <form method="post" action="/teaching/periods/<?= (int) $p['id'] ?>/activate" class="inline-form">
                                    <?= $csrfField ?>
                                    <button type="submit" class="btn btn-sm">Aktifkan</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="grid grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Mata Pelajaran (<?= count($subjects) ?>)</h2>
        </div>

        <form method="post" action="/teaching/subjects" class="form-stack">
            <?= $csrfField ?>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="subject_name" class="form-label">Nama Mapel *</label>
                    <input type="text" id="subject_name" name="name" class="form-control" placeholder="Contoh: Matematika" required maxlength="120">
                </div>
                <div class="form-group">
                    <label for="subject_code" class="form-label">Kode (Opsional)</label>
                    <input type="text" id="subject_code" name="code" class="form-control" placeholder="MTK" maxlength="30">
                </div>
            </div>
            <div>
                <button type="submit" class="btn btn-teaching btn-sm">Tambah Mapel</button>
            </div>
        </form>

        <div class="item-list mt-4">
            <?php if ($subjects === []): ?>
                <div class="empty-state">
                    <div class="empty-state-title">Belum ada mata pelajaran</div>
                </div>
            <?php else: ?>
                <?php foreach ($subjects as $s): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <div>
                                <div class="item-title"><?= $e($s['name']) ?></div>
                                <?php if (!empty($s['code'])): ?>
                                    <div class="form-hint">Kode: <code><?= $e($s['code']) ?></code></div>
                                <?php endif; ?>
                            </div>
                            <div class="item-actions">
                                <span class="badge <?= (int) $s['is_active'] === 1 ? 'badge-done' : 'badge-cancelled' ?>">
                                    <?= (int) $s['is_active'] === 1 ? '✓ Aktif' : '✕ Nonaktif' ?>
                                </span>
                                <form method="post" action="/teaching/subjects/<?= (int) $s['id'] ?>/status" class="inline-form">
                                    <?= $csrfField ?>
                                    <button type="submit" class="btn btn-sm"><?= (int) $s['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Kelas (<?= count($classes) ?>)</h2>
        </div>

        <form method="post" action="/teaching/classes" class="form-stack">
            <?= $csrfField ?>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="class_name" class="form-label">Nama Kelas *</label>
                    <input type="text" id="class_name" name="name" class="form-control" placeholder="Contoh: VII-A" required maxlength="80">
                </div>
                <div class="form-group">
                    <label for="grade_level" class="form-label">Tingkat (Opsional)</label>
                    <input type="text" id="grade_level" name="grade_level" class="form-control" placeholder="Kelas 7" maxlength="30">
                </div>
            </div>
            <div class="form-row form-row-2">
                <div class="form-group">
                    <label for="class_year" class="form-label">Tahun Pelajaran</label>
                    <input type="text" id="class_year" name="academic_year" class="form-control" placeholder="2026/2027" maxlength="30">
                </div>
                <div class="form-group">
                    <label for="class_notes" class="form-label">Catatan (Opsional)</label>
                    <input type="text" id="class_notes" name="notes" class="form-control" maxlength="300">
                </div>
            </div>
            <div>
                <button type="submit" class="btn btn-teaching btn-sm">Tambah Kelas</button>
            </div>
        </form>

        <div class="item-list mt-4">
            <?php if ($classes === []): ?>
                <div class="empty-state">
                    <div class="empty-state-title">Belum ada kelas</div>
                </div>
            <?php else: ?>
                <?php foreach ($classes as $c): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <div>
                                <div class="item-title"><?= $e($c['name']) ?></div>
                                <div class="form-hint">
                                    <?= $e(trim(($c['grade_level'] ?? '') . ' ' . ($c['academic_year'] ?? ''))) ?: '—' ?>
                                </div>
                            </div>
                            <div class="item-actions">
                                <span class="badge <?= (int) $c['is_active'] === 1 ? 'badge-done' : 'badge-cancelled' ?>">
                                    <?= (int) $c['is_active'] === 1 ? '✓ Aktif' : '✕ Nonaktif' ?>
                                </span>
                                <form method="post" action="/teaching/classes/<?= (int) $c['id'] ?>/status" class="inline-form">
                                    <?= $csrfField ?>
                                    <button type="submit" class="btn btn-sm"><?= (int) $c['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
</div>
