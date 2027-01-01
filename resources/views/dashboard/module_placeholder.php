<div class="page-header">
    <div>
        <h1 class="page-title"><?= $e($heading) ?></h1>
        <p class="page-subtitle"><?= $e($nextPhase) ?></p>
    </div>
    <div class="page-actions">
        <a href="/" class="btn">Kembali ke Beranda</a>
    </div>
</div>

<div class="card <?= ($moduleType ?? '') === 'teaching' ? 'card-teaching' : 'card-bakery' ?>">
    <p><?= $e($description) ?></p>
    <p class="form-hint mb-0">
        Tahap 1 (Foundation) berfokus pada fondasi autentikasi, otorisasi backend, agenda, tugas, dokumen privat, pengguna, pengaturan, audit log, dan backup/restore.
    </p>
</div>
