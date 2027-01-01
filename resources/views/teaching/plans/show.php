<?php
$statusLabels = [
    'draft' => '○ Draft',
    'ready' => '★ Siap',
    'used' => '✓ Digunakan',
    'archived' => '▣ Arsip',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $e($plan['title']) ?></h1>
        <p class="page-subtitle">
            <?= !empty($plan['subject_name']) ? $e($plan['subject_name']) : 'Mapel belum dipilih' ?> ·
            <?= !empty($plan['class_name']) ? $e($plan['class_name']) : 'Kelas belum dipilih' ?>
            <?= !empty($plan['plan_date']) ? ' · Tanggal: ' . $e($plan['plan_date']) : '' ?>
        </p>
    </div>
    <div class="page-actions">
        <span class="badge badge-<?= $e($plan['status']) ?>">
            <?= $e($statusLabels[(string) $plan['status']] ?? (string) $plan['status']) ?>
        </span>
        <a href="/teaching/journals/create?lesson_plan_id=<?= (int) $plan['id'] ?>" class="btn btn-teaching btn-sm">+ Catat Jurnal</a>
        <a href="/teaching/plans/<?= (int) $plan['id'] ?>/edit" class="btn btn-sm">Edit</a>
        <form method="post" action="/teaching/plans/<?= (int) $plan['id'] ?>/duplicate" class="inline-form">
            <?= $csrfField ?>
            <button type="submit" class="btn btn-sm">Duplikasi Template</button>
        </form>
        <form method="post" action="/teaching/plans/<?= (int) $plan['id'] ?>/delete" class="inline-form" data-confirm="Hapus rencana pembelajaran ini?">
            <?= $csrfField ?>
            <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
        </form>
    </div>
</div>

<section class="card card-teaching">
    <div class="item-meta">
        <?php if (!empty($plan['period_label'])): ?>
            <span>Periode: <strong><?= $e($plan['period_label']) ?></strong></span>
        <?php endif; ?>
        <?php if (!empty($plan['schedule_weekday'])): ?>
            <span>Jadwal: <?= $e($weekdays[(int) $plan['schedule_weekday']] ?? '') ?> <?= $e($plan['schedule_start']) ?>–<?= $e($plan['schedule_end']) ?></span>
        <?php endif; ?>
        <?php if (!empty($plan['topic'])): ?>
            <span>Materi: <strong><?= $e($plan['topic']) ?></strong></span>
        <?php endif; ?>
    </div>

    <div class="form-stack mt-4">
        <div>
            <div class="form-label">Tujuan Pembelajaran</div>
            <p class="mt-2 mb-0"><?= !empty($plan['learning_objectives']) ? nl2br($e($plan['learning_objectives'])) : '<span class="text-muted">Belum diisi.</span>' ?></p>
        </div>

        <div>
            <div class="form-label">Aktivitas Pembelajaran</div>
            <p class="mt-2 mb-0"><?= !empty($plan['learning_activities']) ? nl2br($e($plan['learning_activities'])) : '<span class="text-muted">Belum diisi.</span>' ?></p>
        </div>

        <div>
            <div class="form-label">Sumber / Bahan Ajar</div>
            <p class="mt-2 mb-0"><?= !empty($plan['learning_materials']) ? nl2br($e($plan['learning_materials'])) : '<span class="text-muted">Belum diisi.</span>' ?></p>
        </div>

        <div>
            <div class="form-label">Rencana Asesmen</div>
            <p class="mt-2 mb-0"><?= !empty($plan['assessment_plan']) ? nl2br($e($plan['assessment_plan'])) : '<span class="text-muted">Belum diisi.</span>' ?></p>
        </div>

        <?php if (!empty($plan['reflection'])): ?>
            <div>
                <div class="form-label">Catatan / Refleksi</div>
                <p class="mt-2 mb-0"><?= nl2br($e($plan['reflection'])) ?></p>
            </div>
        <?php endif; ?>
    </div>
</section>

<div class="grid grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Lampiran Dokumen Privat (<?= count($attachments) ?>)</h2>
        </div>

        <?php if ($attachments === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada lampiran</div>
                <p class="text-muted mb-0">Unggah LKPD, slide, atau pilih dokumen Teaching dari arsip.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($attachments as $doc): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <div>
                                <div class="item-title"><?= $e($doc['original_name']) ?></div>
                                <div class="form-hint"><?= number_format(((int) $doc['size_bytes']) / 1024, 1) ?> KB</div>
                            </div>
                            <div class="item-actions">
                                <a href="/documents/<?= (int) $doc['id'] ?>/download" class="btn btn-sm">Unduh</a>
                                <form method="post" action="/teaching/plans/<?= (int) $plan['id'] ?>/documents/<?= (int) $doc['id'] ?>/detach" class="inline-form">
                                    <?= $csrfField ?>
                                    <button type="submit" class="btn btn-sm btn-danger">Lepas</button>
                                </form>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="/teaching/plans/<?= (int) $plan['id'] ?>/documents/upload" enctype="multipart/form-data" class="form-stack mt-4">
            <?= $csrfField ?>
            <div class="form-group">
                <label for="plan_upload_file" class="form-label">Unggah &amp; Lampirkan File Baru</label>
                <input type="file" id="plan_upload_file" name="document_file" class="form-control" required>
            </div>
            <div class="form-group">
                <input type="text" name="description" class="form-control" placeholder="Catatan lampiran (opsional)" maxlength="300">
            </div>
            <div>
                <button type="submit" class="btn btn-teaching btn-sm">Unggah &amp; Lampirkan</button>
            </div>
        </form>

        <?php if ($availableDocs !== []): ?>
            <form method="post" action="/teaching/plans/<?= (int) $plan['id'] ?>/documents/attach" class="filter-bar mt-3 mb-0">
                <?= $csrfField ?>
                <select name="document_id" class="form-control" aria-label="Pilih Dokumen dari Arsip" required>
                    <option value="">— Pilih dari Arsip Teaching —</option>
                    <?php foreach ($availableDocs as $doc): ?>
                        <option value="<?= (int) $doc['id'] ?>"><?= $e($doc['original_name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-sm">Lampirkan</button>
            </form>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Jurnal Pelaksanaan Terkait (<?= count($journals) ?>)</h2>
            <a href="/teaching/journals/create?lesson_plan_id=<?= (int) $plan['id'] ?>" class="btn btn-teaching btn-sm">+ Catat Jurnal</a>
        </div>

        <?php if ($journals === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada jurnal untuk rencana ini</div>
                <p class="text-muted mb-0">Setelah pembelajaran selesai, catat realisasi dan refleksi di jurnal.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($journals as $j): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <span class="item-title"><?= $e($j['actual_topic'] ?: 'Jurnal') ?></span>
                            <span class="badge badge-teaching"><?= $e($j['teaching_date']) ?></span>
                        </div>
                        <?php if (!empty($j['implementation_notes'])): ?>
                            <div class="form-hint">Pelaksanaan: <?= nl2br($e($j['implementation_notes'])) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($j['reflection'])): ?>
                            <div class="form-hint">Refleksi: <?= nl2br($e($j['reflection'])) ?></div>
                        <?php endif; ?>
                        <div class="item-actions mt-2">
                            <a href="/teaching/journals/<?= (int) $j['id'] ?>/edit" class="btn btn-sm">Edit Jurnal</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
