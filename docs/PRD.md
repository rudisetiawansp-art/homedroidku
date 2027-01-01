# Product Requirements Document (PRD)
## MyWork — Personal Teaching & Bakery Management

**Versi:** 1.0  
**Status:** Baseline pengembangan  
**Platform:** Web responsif / PWA  
**Deployment target:** Homedroid  
**Bahasa:** Indonesia  
**Zona waktu:** Asia/Jakarta  
**Model akses:** Privat, jarak jauh melalui Tailscale

---

## 1. Ringkasan Produk

MyWork adalah aplikasi web privat yang menggabungkan dua ruang kerja dalam satu sistem:

1. **Teaching Workspace** untuk membantu Owner mengelola perencanaan pembelajaran, jadwal mengajar, jurnal, agenda, dan arsip perangkat ajar.
2. **Bakery Workspace** untuk mengelola toko kue berbasis pesanan khusus (*made-to-order*), mulai dari pelanggan, produk, pesanan, DP/pelunasan, produksi, resep, stok bahan, pembelian, pengeluaran, sampai laporan.

Aplikasi digunakan oleh Owner dan anggota keluarga. Anggota keluarga memiliki akun terpisah dan dapat mengelola seluruh operasional Bakery. Modul Teaching dan dokumen pribadi Owner tetap tertutup bagi anggota keluarga.

AI disediakan sebagai kemampuan pendukung pada kedua ruang kerja, tetapi semua proses inti tetap berjalan tanpa AI.

## 2. Masalah yang Diselesaikan

- Data pesanan, tanggal pengambilan, catatan pelanggan, dan pembayaran rawan tersebar di chat atau catatan terpisah.
- Pemilik dan keluarga membutuhkan satu sumber data yang sama untuk melihat status pesanan.
- Stok bahan dan pemakaian bahan perlu ditelusuri agar HPP tidak hanya berupa perkiraan.
- Pekerjaan guru membutuhkan tempat yang konsisten untuk menyimpan jadwal, rencana pembelajaran, jurnal, dan dokumen.
- Pengguna membutuhkan akses dari luar rumah tanpa menjadikan aplikasi sebagai situs publik.

## 3. Tujuan Produk dan Indikator Keberhasilan

### Tujuan
- Menjadi pusat operasional harian pribadi dan toko kue keluarga.
- Menurunkan risiko pesanan terlambat atau pembayaran terlewat.
- Memiliki histori transaksi dan stok yang bisa diaudit.
- Mempercepat pencarian arsip pembelajaran.
- Menyediakan akses keluarga yang aman dan terpisah dari data pribadi Owner.

### Indikator keberhasilan awal
- Semua pesanan aktif tercatat dengan nomor pesanan, tanggal pengambilan, rincian item, dan status.
- Setiap penerimaan pembayaran tercatat dan saldo tagihan dapat dihitung dari histori pembayaran.
- Setiap perubahan stok menghasilkan histori pergerakan stok.
- Owner dapat membuat dan menemukan kembali rencana pembelajaran.
- Family Member tidak dapat membuka route, file, atau API Teaching Workspace.
- Backup database dan berkas berhasil dipulihkan melalui uji restore.

## 4. Persona dan Hak Akses

### Owner
- Akses penuh ke Dashboard, Teaching, Bakery, AI, pengguna, konfigurasi, audit, dan backup.
- Satu-satunya peran yang dapat mengelola data Teaching.
- Dapat mengundang, mengaktifkan, menonaktifkan, dan mengatur ulang akun anggota keluarga.

### Family Member
- Akun individual, bukan akun bersama.
- Akses penuh ke operasional Bakery: pelanggan, katalog, pesanan, pembayaran, produksi, resep, bahan, pembelian, stok, pengeluaran, dan laporan.
- Tidak memiliki akses ke Teaching, arsip pribadi Owner, manajemen pengguna, pengaturan sistem, atau rahasia AI.

### Prinsip otorisasi
- Default deny: route/API tidak boleh terbuka kecuali diizinkan eksplisit.
- Pemeriksaan hak akses wajib dilakukan di backend, bukan hanya menyembunyikan menu di frontend.
- File privat harus diperiksa izinnya sebelum disajikan.
- Audit log mencatat aktor, tindakan, entitas, waktu, dan metadata yang aman.

## 5. Struktur Modul

### 5.1 Dashboard
- Ringkasan agenda hari ini.
- Tugas pribadi dan tugas bersama.
- Pesanan yang mendekati tanggal pengambilan.
- Pesanan yang belum lunas.
- Produksi yang belum selesai.
- Ringkasan kas dan stok rendah (untuk pengguna Bakery).
- Widget Teaching hanya ditampilkan kepada Owner.

### 5.2 Teaching Workspace
- Tahun pelajaran dan semester.
- Mata pelajaran dan kelas.
- Jadwal mengajar.
- Perencanaan pembelajaran: tanggal, materi, tujuan, aktivitas, sumber/bahan, rencana asesmen, status.
- Jurnal pelaksanaan: tanggal aktual, catatan proses, hasil/refleksi.
- Arsip dokumen dan template.
- Agenda dan tugas pribadi.

**Batasan v1:** tidak membangun presensi siswa, rapor, CBT, pengelolaan nilai sekolah, atau integrasi sistem sekolah.

### 5.3 Bakery Workspace — Made-to-Order

#### Pelanggan
- Nama, nomor kontak, catatan, dan waktu dibuat.
- Data pelanggan dipakai ulang untuk pesanan berikutnya.

#### Produk dan kategori
- Nama produk, SKU opsional, kategori, deskripsi, harga aktif, status aktif.
- Harga dan nama yang tampil pada transaksi disalin ke `order_items` sebagai snapshot agar riwayat lama tidak berubah saat katalog diedit.

#### Pesanan
- Nomor pesanan otomatis dan unik.
- Pelanggan, tanggal pesan, tanggal/jam pengambilan, catatan, status, pembuat.
- Banyak item dalam satu pesanan.
- Harga satuan dan subtotal tersimpan sebagai snapshot.
- Pesanan yang sudah mempunyai pembayaran tidak boleh dihapus permanen; gunakan pembatalan dan catatan alasan.

Status pesanan: `draft`, `confirmed`, `in_production`, `ready`, `completed`, `cancelled`.

#### Pembayaran
- Mendukung DP dan pelunasan bertahap.
- Setiap pembayaran adalah baris terpisah.
- Sisa tagihan dihitung dari total pesanan dikurangi total pembayaran yang valid.
- Metode: cash, transfer, QRIS, other.
- Pembayaran yang salah dibatalkan melalui transaksi reversal/void yang diaudit; jangan menghapus histori.

#### Produksi
- Satu pekerjaan produksi per baris item pesanan (dapat diperluas menjadi beberapa batch).
- Target selesai mengikuti tanggal/jam pengambilan.
- Status: `queued`, `in_progress`, `done`, `cancelled`.
- Catatan produksi dan jumlah selesai dicatat.

#### Resep, bahan, dan stok
- Produk dapat memiliki beberapa versi resep.
- Resep mempunyai komposisi bahan dan kuantitas per satu unit produk.
- Pembelian bahan menambah stok melalui `stock_movements`.
- Pemakaian bahan saat produksi mengurangi stok melalui `stock_movements`.
- Penyesuaian stok wajib memiliki alasan.
- Stok tersedia dihitung dari penjumlahan pergerakan stok, bukan angka bebas yang dapat diedit tanpa histori.
- Harga bahan yang dipakai untuk produksi disimpan sebagai snapshot pada `production_consumptions` untuk menjaga histori HPP.

#### Pembelian dan pengeluaran
- Pembelian bahan mempunyai detail item dan mendukung pembayaran bertahap.
- Pengeluaran operasional dicatat terpisah dari pembelian bahan.
- Penerimaan pembayaran pelanggan, pembayaran pembelian, dan pengeluaran membentuk `cash_transactions`.
- Laporan kas menggunakan tanggal transaksi kas, bukan sekadar tanggal dibuatnya pesanan.

#### Laporan
- Pesanan per periode dan status.
- Penjualan bruto berdasarkan pesanan.
- Penerimaan kas berdasarkan pembayaran aktual.
- Piutang pesanan = total pesanan aktif - pembayaran valid.
- Pembelian bahan dan pengeluaran operasional.
- Nilai stok dari pergerakan dan harga biaya terakhir/biaya masuk yang dipilih.
- Estimasi HPP dari konsumsi bahan yang direkam saat produksi.
- Laba operasional hanya ditampilkan setelah definisi biaya dan metode HPP disepakati; jangan menyamakan omzet dengan laba.

### 5.4 AI Assistant

#### Teaching Assistant
- Membantu membuat outline perencanaan pembelajaran.
- Mengusulkan variasi aktivitas dan pertanyaan pemantik.
- Membantu memperjelas tujuan dan asesmen.
- Membantu meringkas catatan yang diberikan pengguna.

#### Bakery Assistant
- Membantu menulis deskripsi produk.
- Merangkum daftar pesanan/produksi yang dipilih pengguna.
- Membantu membaca tren penjualan dan menyusun ringkasan laporan.
- Memberi saran pengelompokan pekerjaan produksi berdasarkan data yang tersedia.

#### Ketentuan AI
- AI hanya membaca data minimum yang dibutuhkan untuk permintaan.
- AI tidak mengubah pesanan, pembayaran, stok, resep, atau jurnal secara langsung.
- Hasil AI berupa draft dan memerlukan konfirmasi sebelum disimpan sebagai data operasional.
- API key tidak boleh disimpan dalam JavaScript, HTML, database umum, log, atau repository.
- Provider/model dikonfigurasi melalui environment variable server.
- Jangan mengirim nama, nomor telepon, atau informasi pribadi pelanggan jika tidak diperlukan.
- Jangan memasukkan data pribadi siswa ke prompt. Gunakan konteks anonim dan minimum.
- Catat metadata pemakaian AI, bukan prompt sensitif secara default.
- Sediakan batas penggunaan dan penanganan kegagalan provider.

## 6. Navigasi

- Beranda
- Agenda & Kalender
- Tugas
- Teaching (Owner only)
  - Jadwal Mengajar
  - Perencanaan
  - Jurnal
  - Arsip & Template
- Bakery
  - Ringkasan
  - Pelanggan
  - Produk & Kategori
  - Pesanan
  - Pembayaran
  - Produksi
  - Resep
  - Bahan & Stok
  - Pembelian Bahan
  - Pengeluaran
  - Laporan
- AI Assistant
- Dokumen
- Pengguna (Owner only)
- Pengaturan (Owner only)

## 7. Alur Utama

### Alur pesanan
1. Pengguna memilih pelanggan atau menambahkan pelanggan baru.
2. Pengguna menambahkan produk, jumlah, harga, tanggal pengambilan, dan catatan.
3. Sistem menghitung subtotal dan total pada server.
4. Pesanan disimpan sebagai `draft` atau `confirmed`.
5. DP/pembayaran dicatat sebagai transaksi terpisah.
6. Setelah dikonfirmasi, sistem membuat pekerjaan produksi untuk setiap item.
7. Produksi dimulai dan diperbarui sampai siap.
8. Pesanan diserahkan, pembayaran diselesaikan, kemudian status `completed`.

### Alur bahan dan produksi
1. Bahan dibeli dan item pembelian disimpan.
2. Penerimaan barang mencatat stok masuk.
3. Resep aktif menentukan kebutuhan bahan.
4. Saat produksi dikonfirmasi, sistem menampilkan kebutuhan bahan sebagai draft konsumsi.
5. Pengguna memeriksa jumlah aktual lalu mengonfirmasi.
6. Sistem membuat konsumsi produksi dan stok keluar secara atomik.

### Alur perencanaan guru
1. Owner menyiapkan periode akademik, mapel, kelas, dan jadwal.
2. Owner membuat rencana untuk jadwal/tanggal tertentu.
3. Rencana disimpan dan dapat dilampiri dokumen.
4. Setelah pembelajaran, Owner mencatat jurnal/refleksi.

## 8. Aturan Bisnis Penting

- Nomor pesanan unik dan tidak dipakai ulang.
- Total pesanan dihitung server dari item; nilai dari browser tidak dipercaya.
- Pembayaran tidak boleh melebihi sisa tagihan kecuali ada mekanisme kelebihan bayar yang dirancang secara eksplisit.
- Pembatalan pesanan tidak menghapus pembayaran; refund/reversal dicatat terpisah.
- Semua mutasi stok wajib memiliki `source_key` unik, referensi sumber, dan alasan bila berupa penyesuaian.
- Stok tidak boleh menjadi negatif kecuali Owner mengaktifkan kebijakan khusus di masa depan.
- Harga katalog dapat berubah, snapshot transaksi tidak.
- Teaching hanya bisa diakses Owner pada semua endpoint dan file.
- Semua tindakan finansial dan perubahan status penting ditulis ke audit log.
- Transaksi yang melibatkan beberapa tabel wajib memakai database transaction.

## 9. Kebutuhan Nonfungsional

- UI mobile-first, dapat dipakai pada lebar layar 360 px ke atas.
- Server-side validation untuk semua input.
- PDO prepared statements.
- Password menggunakan `password_hash()` dan diverifikasi dengan `password_verify()`.
- Session cookie HttpOnly, SameSite=Lax atau Strict, Secure saat HTTPS tersedia.
- CSRF token pada operasi mutasi.
- Rate limiting login dan AI.
- Header keamanan dan content security policy secara bertahap.
- PWA hanya meng-cache aset statis; jangan cache halaman privat/API yang berisi data transaksi.
- Backup database dan berkas secara terpisah serta uji restore.
- Log tidak boleh berisi password, token, API key, atau data pelanggan berlebihan.

## 10. Teknologi

- Backend: PHP 8.2+ disarankan, mengikuti runtime PHP yang tersedia di Homedroid.
- Database: SQLite melalui PDO (`pdo_sqlite` wajib tersedia).
- Frontend: HTML, CSS, Bootstrap 5, JavaScript modular.
- Grafik: Chart.js bila dibutuhkan.
- Arsitektur: modular monolith dengan controller/service/repository.
- Dependency management: Composer.
- PWA: Web App Manifest dan Service Worker.
- Remote access: Tailscale.

**Gate teknis sebelum implementasi:** uji versi PHP, ekstensi `pdo_sqlite`, kemampuan menulis pada direktori storage persisten, proses start, dan perilaku restart/redeploy Homedroid. Bila `pdo_sqlite` tidak tersedia, jangan menulis ulang aplikasi sebelum memutuskan alternatif database.

## 11. Batas Versi dan Roadmap

### Tahap 1 — Foundation
- Login/logout.
- Owner dan Family Member.
- Otorisasi backend.
- Dashboard dasar.
- Agenda dan tugas.
- Pengaturan dan audit log.
- Struktur database dan migrasi.
- Penyimpanan file privat.
- Backup manual dan uji restore.

### Tahap 2 — Bakery Core
- Pelanggan, produk, kategori.
- Pesanan dan item.
- DP/pelunasan.
- Status pesanan dan pekerjaan produksi.

### Tahap 3 — Teaching Planner
- Periode akademik, mapel, kelas, jadwal.
- Rencana pembelajaran dan jurnal.
- Arsip dan template.

### Tahap 4 — Bakery Inventory & Finance
- Resep, bahan, pembelian, stok, konsumsi produksi.
- Pengeluaran dan cash ledger.
- Laporan.

### Tahap 5 — AI, PWA, dan penyempurnaan
- Adapter AI dan UI assistant.
- Analisis bisnis berbasis data terpilih.
- PWA dan draft lokal.
- Ekspor PDF/CSV/XLSX.

## 12. Risiko dan Mitigasi

| Risiko | Mitigasi |
|---|---|
| Ponsel server mati/restart | Pantau daya, suhu, baterai, dan proses; backup eksternal |
| Storage hilang saat redeploy | Pisahkan storage dari folder deployment dan uji persistensi |
| SQLite write contention | Transaksi pendek, indeks, satu proses aplikasi; evaluasi DB server jika beban meningkat |
| Data Teaching terbaca keluarga | Otorisasi backend dan pengujian akses lintas role |
| Salah hitung saldo/stock | Ledger append-only, transaksi atomik, rekonsiliasi |
| AI salah memberi saran | Output berupa draft, bukan tindakan otomatis |
| API key bocor | Environment variable server, secret redaction, tanpa key di browser/repo |
| Backup tidak bisa dipulihkan | Uji restore berkala dan salinan di media berbeda |

## 13. Kriteria Penerimaan Produk

- Family Member yang login tidak bisa mengakses URL Teaching secara langsung.
- Owner dapat mengakses semua modul.
- Dua akun keluarga dapat mengubah data Bakery dan melihat hasilnya setelah refresh.
- Pesanan mempunyai rincian item dan histori pembayaran.
- Sisa tagihan dihitung dari total pesanan dikurangi pembayaran valid.
- Perubahan katalog tidak mengubah harga transaksi terdahulu.
- Pergerakan stok dapat ditelusuri ke sumbernya.
- Backup dapat dipulihkan pada direktori uji.
- Aplikasi dapat diakses dari perangkat remote yang telah masuk tailnet.
- Aplikasi tetap dapat digunakan untuk fungsi non-AI ketika provider AI tidak tersedia.
