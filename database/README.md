# Database MyWork — SQLite

## Urutan migrasi
1. `000_meta.sql` — tabel pencatatan migrasi.
2. `001_foundation.sql` — pengguna, pengaturan, audit, dokumen, tugas, agenda.
3. `002_teaching.sql` — periode akademik, mapel, kelas, jadwal, rencana, jurnal.
4. `003_bakery_core.sql` — pelanggan, produk, pesanan, pembayaran, produksi.
5. `004_bakery_inventory_finance.sql` — bahan, resep, pembelian, stok, pengeluaran, kas.
6. `005_ai.sql` — metadata penggunaan AI.
7. `006_login_rate_limits.sql` — pencatatan percobaan login untuk rate limiting.
8. `007_lesson_plan_documents.sql` — relasi lampiran dokumen pada rencana pembelajaran.

## Prinsip
- Aktifkan `PRAGMA foreign_keys = ON` pada setiap koneksi.
- Simpan tanggal/waktu sebagai ISO-8601 UTC di database; konversi tampilan ke `Asia/Jakarta`.
- Simpan nominal Rupiah sebagai integer. Simpan kuantitas pada satuan dasar sebagai integer skala 1.000 (`quantity_milli`), sehingga 1.000 berarti 1 unit dasar dan tidak bergantung pada floating point.
- Gunakan prepared statements.
- Gunakan transaksi untuk operasi multi-tabel.
- Jangan menyimpan API key AI dalam tabel settings.
- Jangan menghapus transaksi keuangan atau pergerakan stok secara permanen.
- Jangan menghitung saldo stok dari kolom yang bebas diedit; gunakan SUM(`quantity_delta_milli`).

## Menjalankan migrasi untuk uji lokal

```sh
sqlite3 mywork.sqlite < migrations/000_meta.sql
sqlite3 mywork.sqlite < migrations/001_foundation.sql
sqlite3 mywork.sqlite < migrations/002_teaching.sql
sqlite3 mywork.sqlite < migrations/003_bakery_core.sql
sqlite3 mywork.sqlite < migrations/004_bakery_inventory_finance.sql
sqlite3 mywork.sqlite < migrations/005_ai.sql
```

Perintah di atas untuk database uji baru. Aplikasi produksi harus menggunakan migration runner yang mencatat nomor migrasi dan menjalankan setiap migrasi satu kali.

## Catatan transaksi
`cash_transactions` adalah ledger arus kas. Setiap pembayaran pesanan, pembayaran pembelian bahan, atau pengeluaran menghasilkan satu baris ledger dengan `source_key` unik. Aplikasi harus membuat data sumber dan ledger dalam satu transaksi database.
