# MyWork — Personal Teaching & Bakery Management (Tahap 1: Foundation)

MyWork adalah aplikasi web privat (modular monolith PHP + PDO SQLite) yang menggabungkan **Teaching Workspace** (khusus Owner) dan **Bakery Workspace** (kolaborasi Owner & anggota keluarga), dengan akses privat melalui Tailscale pada Homedroid.

## Status Implementasi
- **Tahap 1 — Foundation (Selesai)**:
  - Front controller `public/index.php`, router, konfigurasi berbasis environment variable, PDO SQLite (`PRAGMA foreign_keys = ON`, WAL), migration runner idempoten (`bin/migrate.php`).
  - Autentikasi (`password_hash` / `password_verify`), regenerasi session ID setelah login, inactivity timeout, proteksi CSRF pada seluruh mutasi, dan login rate limiting berbasis SQLite (`006_login_rate_limits.sql`).
  - Otorisasi backend default-deny: middleware `AuthMiddleware`, `OwnerOnlyMiddleware` (HTTP 403 untuk route Owner-only termasuk `/teaching*`, `/users*`, `/settings*`, `/documents`), serta policy backend untuk Agenda, Tugas, dan Dokumen.
  - Dashboard responsif mobile-first (>= 360 px) tanpa angka dummy, Agenda & Kalender CRUD, Tugas CRUD + ubah status, Dokumen Privat (disimpan di luar folder deployment dengan nama UUID & validasi MIME/magic-byte server-side), Manajemen Pengguna (Owner), Pengaturan & Log Audit, serta endpoint `/health` minimal.
  - Backup aman (`VACUUM INTO` + arsip `uploads.tar.gz` + checksum SHA-256) dan skrip restore terverifikasi (`bin/backup.php` & `bin/restore.php`).
- **Tahap 2 — Bakery Core (Selesai)**:
  - **Ringkasan Bakery** (`/bakery`) dan widget live Bakery di Dashboard utama (pesanan aktif, piutang, penerimaan kas bersih, pengambilan terdekat, antrean produksi).
  - **Pelanggan** (`/bakery/customers`): CRUD, pencarian, aktif/nonaktif, serta pembuatan pelanggan inline langsung dari formulir pesanan.
  - **Produk & Kategori** (`/bakery/products`): CRUD kategori & produk dengan harga integer Rupiah; perubahan katalog tidak mengubah snapshot transaksi lama.
  - **Pesanan Made-to-Order** (`/bakery/orders`): nomor pesanan otomatis unik, kuantitas fixed-point (`quantity_milli`), perhitungan subtotal & total di server, snapshot nama/satuan/harga item, edit draft, konfirmasi otomatis membuat antrean produksi, dan pembatalan dengan alasan wajib tanpa menghapus histori pembayaran.
  - **Pembayaran DP/Pelunasan & Void** (`/bakery/payments`): pencatatan atomik ke `order_payments` + ledger `cash_transactions`, pencegahan kelebihan bayar, serta void dengan jurnal pembalik kas.
  - **Antrean Produksi** (`/bakery/production`): progres kuantitas selesai, penanggung jawab, catatan, serta sinkronisasi otomatis status pesanan (`in_production` dan `ready`).
- **Tahap 3 — Teaching Planner (Selesai, khusus Owner)**:
  - **Ringkasan Teaching** (`/teaching`) & widget Teaching live khusus Owner di Dashboard utama (periode aktif, jadwal mengajar hari ini, status rencana pembelajaran).
  - **Master Data Akademik** (`/teaching/master`): tahun pelajaran & semester (1 periode aktif), mata pelajaran, dan kelas.
  - **Jadwal Mengajar** (`/teaching/schedules`): jadwal mingguan Senin–Minggu dengan validasi jam, filter periode, dan tombol cepat buat rencana pembelajaran dari jadwal.
  - **Perencanaan Pembelajaran** (`/teaching/plans`): CRUD rencana pembelajaran lengkap (tujuan, materi, aktivitas, sumber, asesmen, refleksi, status `draft`/`ready`/`used`/`archived`), pencarian cepat, duplikasi template, dan lampiran dokumen privat (`007_lesson_plan_documents.sql`).
  - **Jurnal Pelaksanaan** (`/teaching/journals`): catatan tanggal aktual, proses, hasil, refleksi, tertaut ke rencana pembelajaran (otomatis menandai rencana sebagai `used`).
  - **Arsip & Template** (`/teaching/archive`): arsip dokumen perangkat ajar privat Owner & template rencana pembelajaran.
  - **Isolasi Hak Akses**: seluruh route `/teaching*` dan lampiran dokumen Teaching dikunci ketat dengan `OwnerOnlyMiddleware` (HTTP 403 bagi Family Member).
- **Tahap 4 — Bakery Inventory & Finance (Selesai)**:
  - **Bahan & Stok** (`/bakery/ingredients`): saldo stok dihitung dari `SUM(stock_movements.quantity_delta_milli)` (ledger append-only), alert stok rendah, larangan stok negatif, serta penyesuaian/waste manual beralasan wajib.
  - **Resep Multi-Versi** (`/bakery/recipes`): versi resep otomatis (`v1`, `v2`, ...) per produk, aktivasi versi, dan estimasi HPP per batch/unit berdasarkan biaya bahan terakhir.
  - **Pembelian Bahan** (`/bakery/purchases`): draft & penerimaan barang (atomik mencatat `stock_movements` `purchase_in` + snapshot biaya), pembayaran bertahap + pencegahan kelebihan bayar + void dengan jurnal pembalik kas.
  - **Konsumsi Bahan Produksi** (`/bakery/production/{id}/consumption`): draft kebutuhan bahan otomatis dari resep aktif (diskalakan ke target produksi), konfirmasi atomik ke `production_consumptions` (snapshot HPP historis) + `stock_movements` (`production_out`), menolak stok negatif.
  - **Pengeluaran Operasional** (`/bakery/expenses`): dicatat terpisah dari pembelian bahan dan atomik masuk ke ledger kas keluar.
  - **Laporan & Arus Kas** (`/bakery/reports`): filter periode, pesanan per status & penjualan bruto, arus kas & ledger berdasarkan tanggal kas aktual (`occurred_at`), piutang pesanan, pembelian & hutang bahan, pengeluaran operasional, nilai stok bahan, dan estimasi HPP produksi tercatat.
- **Tahap 5 — AI Assistant, PWA, & Ekspor Laporan (Selesai)**:
  - **AI Assistant** (`/ai`): adapter backend (`gemini`, `openai`, `disabled`) dengan konfigurasi murni dari environment variable server (API key tidak pernah tersimpan di DB/HTML/JS/log), output **draft-only** (tidak mengubah data operasional otomatis), konteks Bakery dianonimkan tanpa PII pelanggan, Teaching AI dikunci khusus Owner (`403` bagi Family Member), rate limit per pengguna (`429`), logging metadata-only (`ai_usage_logs`), serta tahan gangguan saat provider AI tidak tersedia.
  - **Ekspor Laporan**: ekspor **CSV** (UTF-8 BOM + proteksi formula injection), **XLSX** murni PHP (OOXML standar tanpa dependensi `ext-zip`), dan tampilan **Cetak / Simpan PDF** (`/bakery/reports/print`) untuk Arus Kas, Pesanan, Stok Bahan, dan HPP Produksi.
  - **PWA & Draft Lokal**: Web App Manifest (`public/manifest.webmanifest`), Service Worker khusus aset statis (`public/sw.js` — tidak pernah meng-cache halaman privat/transaksi/dokumen), halaman `offline.html`, serta auto-draft lokal (`localStorage`) untuk formulir catatan non-sensitif (Rencana Pembelajaran, Jurnal, catatan AI).

## Dokumen Referensi
- [docs/PRD.md](docs/PRD.md) — Product Requirements Document v1.0.
- [docs/ERD.mmd](docs/ERD.mmd) — Entity Relationship Diagram (Mermaid).
- [specs/PHASE-1.md](specs/PHASE-1.md) — Spesifikasi implementasi Tahap 1.
- [specs/DEPLOY-HOMEDROID.md](specs/DEPLOY-HOMEDROID.md) — Panduan deployment Homedroid & Tailscale.
- [database/README.md](database/README.md) — Aturan database dan urutan migrasi.

## Menjalankan Secara Lokal

### 1. Verifikasi Runtime PHP & SQLite
```sh
php -v
php -r "var_export(PDO::getAvailableDrivers()); echo PHP_EOL;"
```
Pastikan PHP >= 8.2 dan driver `sqlite` tersedia.

### 2. Konfigurasi Environment
Salin `.env.example` menjadi `.env` dan sesuaikan `APP_STORAGE_PATH` serta `DB_PATH` (di produksi/Homedroid, arahkan ke direktori persisten **di luar** folder deployment/checkout):
```sh
cp .env.example .env
```

### 3. Jalankan Migrasi Database (Idempoten)
```sh
php bin/migrate.php
```

### 4. Buat Akun Owner Pertama (Sekali Jalan)
Aplikasi tidak menyediakan password default. Buat Owner pertama melalui CLI:
```sh
php bin/create-owner.php
```
Atau non-interaktif:
```sh
php bin/create-owner.php --name="Nama Owner" --username="owner" --password="PasswordKuat123!"
```

### 5. Jalankan Server Uji Lokal
```sh
php -S 127.0.0.1:8080 -t public public/router.php
```
Buka `http://127.0.0.1:8080/login`.

## Backup dan Uji Pemulihan (Restore)

### Membuat Backup
Dari menu **Pengaturan** (khusus Owner) atau lewat CLI:
```sh
php bin/backup.php
# atau ke media/direktori terpisah:
php bin/backup.php /mnt/backup-eksternal/mywork
```
Backup menghasilkan satu folder bertanggal berisi:
- `mywork.sqlite` (hasil `VACUUM INTO`, aman saat SQLite WAL aktif)
- `uploads.tar.gz` (jika ada file unggahan)
- `manifest.json` (metadata & checksum SHA-256)

### Menguji / Melakukan Restore
```sh
php bin/restore.php /path/ke/mywork_backup_YYYYMMDD_HHMMSS /path/direktori_uji_restore
```
Skrip restore otomatis memverifikasi checksum SHA-256, menjalankan `PRAGMA integrity_check`, `PRAGMA foreign_key_check`, serta mengekstrak arsip `uploads.tar.gz`.

## Menjalankan Acceptance Tests
```sh
php tests/Phase1AcceptanceTest.php
php tests/Phase2AcceptanceTest.php
php tests/Phase3AcceptanceTest.php
php tests/Phase4AcceptanceTest.php
php tests/Phase5AcceptanceTest.php
```
