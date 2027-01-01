<?php
$planStatusLabels = [
    'draft' => '○ Draft',
    'ready' => '★ Siap',
    'used' => '✓ Digunakan',
    'archived' => '▣ Arsip',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Teaching Workspace</h1>
        <p class="page-subtitle">
            Khusus Owner ·
            <?= $activePeriod !== null ? 'Periode aktif: ' . $e($activePeriod['label']) : 'Belum ada periode akademik aktif.' ?>
        </p>
    </div>
    <div class="page-actions">
        <a href="/teaching/plans/create" class="btn btn-teaching">+ Rencana Pembelajaran</a>
        <a href="/teaching/journals/create" class="btn">+ Jurnal</a>
        <a href="/teaching/master" class="btn">Periode, Mapel &amp; Kelas</a>
    </div>
</div>

<div class="grid grid-2 grid-3">
    <section class="card card-teaching">
        <div class="kpi-label">Jadwal Hari Ini (<?= $e($todayLabel) ?>)</div>
        <div class="kpi-value"><?= count($todaySchedules) ?></div>
        <div class="form-hint"><a href="/teaching/schedules">Lihat jadwal mingguan →</a></div>
    </section>

    <section class="card card-teaching">
        <div class="kpi-label">Rencana Pembelajaran</div>
        <div class="kpi-value"><?= (int) $planCounts['total'] ?></div>
        <div class="form-hint">
            Siap: <?= (int) $planCounts['ready'] ?> · Draft: <?= (int) $planCounts['draft'] ?> · Digunakan: <?= (int) $planCounts['used'] ?>
        </div>
    </section>

    <section class="card card-teaching">
        <div class="kpi-label">Jurnal &amp; Arsip Perangkat Ajar</div>
        <div class="kpi-value"><?= (int) $journalCount ?> / <?= (int) $teachingDocCount ?></div>
        <div class="form-hint">Mapel aktif: <?= (int) $subjectCount ?> · Kelas aktif: <?= (int) $classCount ?></div>
    </section>
</div>

<section class="card card-teaching mt-4">
    <div class="card-header">
        <h2 class="card-title">Jadwal Mengajar — <?= $e($todayLabel) ?></h2>
        <a href="/teaching/schedules/create" class="btn btn-sm">+ Tambah Jadwal</a>
    </div>

    <?php if ($todaySchedules === []): ?>
        <div class="empty-state">
            <div class="empty-state-title">Tidak ada jadwal mengajar hari <?= $e($todayLabel) ?></div>
            <p class="text-muted mb-0">Atur mata pelajaran, kelas, dan jadwal mingguan agar sesi harian tampil otomatis di sini.</p>
        </div>
    <?php else: ?>
        <div class="item-list">
            <?php foreach ($todaySchedules as $sc): ?>
                <article class="item-card">
                    <div class="item-card-top">
                        <div>
                            <div class="item-title"><?= $e($sc['subject_name']) ?> — <?= $e($sc['class_name']) ?></div>
                            <div class="item-meta mt-2">
                                <span>Jam: <strong><?= $e($sc['start_time']) ?>–<?= $e($sc['end_time']) ?></strong></span>
                                <?php if (!empty($sc['room'])): ?>
                                    <span>Ruang: <?= $e($sc['room']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <a href="/teaching/plans/create?schedule_id=<?= (int) $sc['id'] ?>" class="btn btn-teaching btn-sm">+ Buat Rencana</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="grid grid-2 mt-4">
    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Rencana Pembelajaran Terbaru</h2>
            <a href="/teaching/plans" class="btn btn-sm">Semua Rencana</a>
        </div>

        <?php if ($recentPlans === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada rencana pembelajaran</div>
                <p class="text-muted mb-0">Susun tujuan, materi, aktivitas, dan asesmen agar mudah dicari ulang.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($recentPlans as $lp): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <a href="/teaching/plans/<?= (int) $lp['id'] ?>" class="item-title"><?= $e($lp['title']) ?></a>
                            <span class="badge badge-<?= $e($lp['status']) ?>">
                                <?= $e($planStatusLabels[(string) $lp['status']] ?? (string) $lp['status']) ?>
                            </span>
                        </div>
                        <div class="item-meta">
                            <?php if (!empty($lp['plan_date'])): ?>
                                <span>Tanggal: <?= $e($lp['plan_date']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($lp['subject_name'])): ?>
                                <span><?= $e($lp['subject_name']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($lp['class_name'])): ?>
                                <span><?= $e($lp['class_name']) ?></span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-header">
            <h2 class="card-title">Jurnal Pelaksanaan Terbaru</h2>
            <a href="/teaching/journals" class="btn btn-sm">Semua Jurnal</a>
        </div>

        <?php if ($recentJournals === []): ?>
            <div class="empty-state">
                <div class="empty-state-title">Belum ada jurnal mengajar</div>
                <p class="text-muted mb-0">Catat pelaksanaan, hasil belajar, dan refleksi setelah selesai mengajar.</p>
            </div>
        <?php else: ?>
            <div class="item-list">
                <?php foreach ($recentJournals as $j): ?>
                    <article class="item-card">
                        <div class="item-card-top">
                            <span class="item-title"><?= $e($j['actual_topic'] ?: 'Jurnal ' . $j['teaching_date']) ?></span>
                            <span class="badge badge-teaching"><?= $e($j['teaching_date']) ?></span>
                        </div>
                        <?php if (!empty($j['plan_title'])): ?>
                            <div class="form-hint">Rencana: <?= $e($j['plan_title']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($j['reflection'])): ?>
                            <div class="form-hint"><?= $e(mb_substr((string) $j['reflection'], 0, 140)) ?></div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>
