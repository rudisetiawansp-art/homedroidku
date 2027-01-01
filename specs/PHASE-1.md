# Spesifikasi Implementasi Tahap 1 — Foundation

## 1. Sasaran Tahap 1

Membangun fondasi aplikasi yang aman, dapat diakses keluarga, dan siap menerima modul Bakery serta Teaching pada tahap berikutnya. Tahap ini belum mencakup operasional pesanan, inventory, atau AI produksi.

## 2. Fitur yang wajib selesai

### 2.1 Bootstrap aplikasi
- Front controller `public/index.php`.
- Router sederhana dengan route method/path.
- Config dari environment variable.
- PDO SQLite connection factory.
- Migration runner yang mencatat versi migrasi.
- Error handler: detail hanya pada development; pesan generik pada production.

### 2.2 Autentikasi
- Login menggunakan username dan password.
- Logout via POST + CSRF.
- `password_hash(PASSWORD_DEFAULT)` dan `password_verify()`.
- Regenerate session ID setelah login.
- Session inactivity timeout.
- Rate limit login berbasis tabel/penyimpanan sederhana atau middleware.
- Owner pertama dibuat melalui CLI command/installer sekali jalan; jangan menyediakan password default permanen.
- Owner dapat membuat Family Member pada layar Pengguna.

### 2.3 Otorisasi
- Role: `owner` dan `family_member`.
- Middleware `requireAuth` untuk semua halaman privat.
- Middleware `requireOwner` untuk modul Teaching, pengguna, dan pengaturan.
- Policy backend untuk `calendar_events` dan `tasks`:
  - Owner dapat melihat private/shared.
  - Family Member hanya dapat melihat shared atau item yang dibuat sendiri jika aturan itu disepakati; baseline aman: Family Member hanya shared.
- Semua endpoint file memeriksa owner/scope sebelum mengirim file.

### 2.4 Dashboard
- Owner melihat widget ringkas Teaching dan Bakery.
- Family Member hanya melihat agenda/tugas bersama dan widget Bakery yang tersedia di fase selanjutnya.
- Empty state yang jelas saat belum ada data.
- Jangan menampilkan angka dummy sebagai data nyata.

### 2.5 Agenda dan tugas
- CRUD agenda: title, description, start/end, module, visibility.
- CRUD tugas: title, description, due date, status, module, visibility.
- Nilai `visibility=private` untuk data Owner; `shared` untuk kolaborasi keluarga.
- Validasi tanggal dan status di server.

### 2.6 Audit dan pengaturan
- Audit login berhasil/gagal (tanpa password), logout, create/update/delete logis, dan perubahan role.
- Pengaturan dasar: nama aplikasi, timezone, format tanggal.
- Rahasia provider AI belum dikelola lewat UI pada fase ini.

### 2.7 Dokumen
- Simpan metadata dokumen pada database.
- File disimpan di `APP_STORAGE_PATH/uploads`, bukan di folder deployment.
- Nama file fisik berupa UUID/random; nama asli hanya menjadi metadata.
- Batasi tipe dan ukuran file; verifikasi MIME dari server.
- File tidak boleh diakses langsung lewat web server; sajikan melalui controller berotorisasi.

### 2.8 Backup
- Perintah CLI untuk backup SQLite dengan mekanisme aman (SQLite backup API atau `VACUUM INTO` jika tersedia; jangan menyalin file WAL aktif secara naif).
- Arsip folder uploads secara terpisah.
- Backup ke direktori lain atau media lain.
- Tampilkan waktu backup terakhir.
- Dokumentasikan langkah restore dan lakukan uji restore sebelum rilis.

## 3. Route yang disediakan

| Method | Route | Akses |
|---|---|---|
| GET | `/login` | Publik |
| POST | `/login` | Publik + CSRF/login throttle |
| POST | `/logout` | Auth |
| GET | `/` | Auth |
| GET | `/calendar` | Auth |
| GET/POST | `/calendar/create` | Auth |
| GET/POST | `/calendar/{id}/edit` | Owner atau shared policy |
| GET | `/tasks` | Auth |
| GET/POST | `/tasks/create` | Auth |
| GET | `/documents` | Owner |
| GET/POST | `/documents/upload` | Owner |
| GET | `/documents/{id}/download` | Owner/policy |
| GET | `/users` | Owner |
| POST | `/users` | Owner |
| POST | `/users/{id}/status` | Owner |
| GET | `/settings` | Owner |
| POST | `/settings` | Owner + CSRF |
| GET | `/health` | Internal/limited; no sensitive config |

Route Bakery dan Teaching yang sesungguhnya ditambahkan pada tahap 2 dan 3.

## 4. Tampilan

### Desktop
- Sidebar kiri.
- Header berisi pencarian, agenda singkat, profil.
- Area konten dengan kartu dashboard.

### Mobile
- Header ringkas.
- Bottom navigation untuk Beranda, Agenda, Tugas, Bakery (ketika aktif), Profil.
- Form menggunakan layout satu kolom.
- Tombol aksi utama mudah dijangkau.

### Identitas visual
- Basis netral dan ringan.
- Teaching menggunakan aksen hijau.
- Bakery menggunakan aksen hangat krem/cokelat.
- Warna status memiliki arti konsisten; jangan bergantung pada warna saja.

## 5. Struktur Kode yang disarankan

```text
mywork/
├── app/
│   ├── Core/                 # Router, DB, Auth, CSRF, validation
│   ├── Middleware/           # Auth, OwnerOnly, RateLimit
│   ├── Modules/
│   │   ├── Dashboard/
│   │   ├── Calendar/
│   │   ├── Tasks/
│   │   ├── Documents/
│   │   └── Users/
│   └── Shared/
├── config/
├── database/
│   ├── migrations/
│   └── seeds/
├── public/
│   ├── index.php
│   └── assets/
├── resources/views/
├── routes/
├── bin/                      # migrate, create-owner, backup
├── tests/
├── composer.json
└── README.md
```

## 6. Environment Variables

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=Asia/Jakarta
APP_BASE_URL=http://127.0.0.1:PORT
APP_STORAGE_PATH=/persistent/path/mywork
DB_PATH=/persistent/path/mywork/mywork.sqlite
SESSION_NAME=mywork_session
SESSION_LIFETIME=7200
```

`PORT` mengikuti variabel yang diberikan Homedroid. Jangan mengasumsikan nomor port tetap.

## 7. Acceptance Tests

1. Owner dapat login dan logout.
2. Family Member dapat login dan logout.
3. Password tidak pernah disimpan sebagai plaintext.
4. Session ID berubah setelah login.
5. Family Member menerima HTTP 403 saat memanggil route Owner-only secara langsung.
6. Family Member tidak dapat mengunduh dokumen privat Owner dengan menebak ID.
7. Shared event/task terlihat pada dua akun yang berwenang.
8. Private event/task tidak terlihat oleh Family Member.
9. CSRF token hilang/salah menolak operasi mutasi.
10. Login berulang yang gagal terkena pembatasan.
11. Upload file dengan MIME/ekstensi tidak diizinkan ditolak.
12. File tersimpan di luar direktori kode/deployment.
13. Backup dapat dipulihkan dan hasil restore bisa dibuka.
14. Restart/redeploy aplikasi tidak menghilangkan database dan uploads.
15. Aplikasi tetap dapat dipakai dari tailnet setelah perangkat client berpindah jaringan.

## 8. Definition of Done

- Semua acceptance tests lulus.
- Tidak ada route privat tanpa middleware/policy.
- Tidak ada secret di repository atau frontend.
- Migration runner idempotent pada database yang sudah termigrasi.
- Backup dan restore diuji.
- File log tidak membocorkan password, token, API key, atau data pelanggan yang tidak diperlukan.
- README deployment dan pemulihan tersedia.
