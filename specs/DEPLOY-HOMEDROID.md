# Deployment MyWork pada Homedroid

## 1. Prasyarat
- Homedroid berjalan dan fitur Web Hosting / App Deployment aktif.
- Runtime PHP >= 8.2 dengan ekstensi `pdo_sqlite` (wajib), `json`, `mbstring`, `session`, `Phar`, `zlib`.
- Direktori persisten **di luar folder checkout/deployment** yang dapat ditulis oleh proses aplikasi (mis. `/data/mywork-persistent` atau direktori persisten yang disediakan Homedroid).
- Port aplikasi mengikuti variabel `$PORT` dari Homedroid.
- Perangkat ponsel server memiliki daya, ventilasi, dan koneksi internet stabil.

## 2. Uji Kompatibilitas Runtime di Homedroid
Sebelum membuka akses pengguna, jalankan di shell Homedroid:

```sh
php -v
php -m | grep -iE 'pdo|sqlite|phar|zlib'
php -r 'var_export(PDO::getAvailableDrivers()); echo PHP_EOL;'
php bin/check-homedroid.php
```

Pastikan `bin/check-homedroid.php` melaporkan `SIAP DEPLOY` dan **tidak ada peringatan** bahwa `APP_STORAGE_PATH` masih berada di dalam folder deployment.

Uji persistensi: buat file uji di `APP_STORAGE_PATH`, lakukan restart/redeploy aplikasi di Homedroid, dan pastikan file uji tetap ada.

## 3. Konfigurasi Deployment di Homedroid
- **Source**: repository Git privat (jangan pernah commit `.env`, `storage/`, `*.sqlite`, atau API key).
- **Runtime**: PHP 8.2+.
- **Build command** (opsional bila Composer tersedia — aplikasi tetap bisa berjalan tanpa Composer karena sudah memiliki PSR-4 fallback autoloader di `app/bootstrap.php`):
  ```sh
  composer install --no-dev --optimize-autoloader
  ```
- **Start command**:
  - Jika memakai web server/runtime Homedroid (Nginx/Apache/PHP-FPM): arahkan **Document Root** ke `public/` (file `public/.htaccess` sudah tersedia untuk Apache/LiteSpeed) dan jalankan `php bin/migrate.php` saat deploy.
  - Jika memakai perintah start langsung dengan `$PORT`:
    ```sh
    sh bin/start-homedroid.sh
    ```
    (skrip ini otomatis menjalankan `php bin/migrate.php` secara idempoten lalu menjalankan PHP server pada `0.0.0.0:$PORT` dengan docroot `public/` dan router `public/router.php`).
- **Environment Variables** (lihat template `.env.homedroid.example`):
  - `APP_ENV=production`
  - `APP_DEBUG=false`
  - `APP_TIMEZONE=Asia/Jakarta`
  - `APP_STORAGE_PATH=/path/persisten/mywork`
  - `DB_PATH=/path/persisten/mywork/mywork.sqlite`
  - `SESSION_NAME=mywork_session`
  - `SESSION_LIFETIME=7200`
  - Opsional AI: `AI_PROVIDER=gemini`, `AI_API_KEY=...`, `AI_MODEL=gemini-2.5-flash`

## 4. Inisialisasi Awal (Sekali Saja Setelah Deploy Pertama)
1. Jalankan migrasi (idempoten):
   ```sh
   php bin/migrate.php
   ```
2. Buat akun **Owner** pertama (tidak ada password default):
   ```sh
   php bin/create-owner.php
   ```
3. Verifikasi endpoint kesehatan:
   ```sh
   curl -s http://127.0.0.1:$PORT/health
   ```
   Harus mengembalikan `{"status":"ok","database":"ok",...}`.
4. Login sebagai Owner, lalu buat akun individual **Family Member** dari menu **Pengguna** (`/users`).

## 5. Akses Jarak Jauh Privat via Tailscale
- Aktifkan modul **Tailscale** pada Homedroid.
- Hubungkan ponsel server dan perangkat keluarga ke tailnet yang sama.
- Batasi anggota tailnet hanya pada Owner dan keluarga yang berhak mengakses MyWork.
- Aktifkan **HTTPS Tailscale Serve** bila tersedia (cookie sesi otomatis menambahkan flag `Secure` ketika `APP_BASE_URL` atau header proxy memakai `https://`).
- **Jangan** memublikasikan aplikasi lewat Tailscale Funnel atau Cloudflare Tunnel publik.
- Uji **Acceptance Test #15**: buka MyWork dari ponsel client di Wi-Fi, pindah ke jaringan seluler, pastikan akses tailnet dan sesi tetap berjalan lancar.

## 6. Update, Backup, dan Uji Restore
Sebelum setiap update/redeploy:
1. Buat backup aman (`VACUUM INTO` + `uploads.tar.gz` + SHA-256):
   ```sh
   php bin/backup.php /path/backup-terpisah/mywork
   ```
2. Uji pemulihan ke direktori uji:
   ```sh
   php bin/restore.php /path/backup-terpisah/mywork/mywork_backup_YYYYMMDD_HHMMSS /tmp/mywork_restore_test
   ```
3. Deploy kode baru (manual deploy atau CI runner di jaringan privat — jangan mengandalkan GitHub webhook publik ke server Tailscale privat).
4. Jalankan `php bin/migrate.php`, cek `/health`, dan smoke test login + data utama.

## 7. Operasional Perangkat
- Matikan pembatasan baterai (Battery Optimization) untuk Homedroid dan Tailscale di Android agar tidak dimatikan sistem saat layar mati.
- Pantau suhu, daya, dan ruang penyimpanan ponsel server.
- Salin folder backup secara berkala ke perangkat/media terpisah dan lakukan uji restore rutin.
