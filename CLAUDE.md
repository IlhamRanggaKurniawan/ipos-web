# CLAUDE.md

Aplikasi web toko multi-tenant (penjualan, pembelian, persediaan, akuntansi), replika fungsional iPos 4.0.
Spesifikasi lengkap: `docs/rencana-pengembangan.md`. Baca bagian terkait sebelum mengerjakan fitur.
Riwayat keputusan dan penyimpangan dari spesifikasi: `CHANGELOG.md`.

## Yang dibangun

Aplikasi web untuk UKM: toko mencatat pembelian, menjual (back office dan kasir), mengelola stok di banyak gudang,
dan otomatis mendapat jurnal serta laporan keuangan. Banyak perusahaan memakai satu aplikasi; register membuat
perusahaan baru. Acuannya perilaku iPos 4.0, dengan satu beda disengaja: stok tidak boleh negatif.

**Di luar lingkup:** konsinyasi, lisensi/aktivasi, sinkron multi cabang, e-Faktur, marketplace, aplikasi mobile,
langganan/penagihan, super admin, satu pengguna di banyak perusahaan.

**Peran:** Administrator (semua), Kasir (kasir; lihat item dan pelanggan), Staf Penjualan/Pembelian/Gudang
(modulnya saja), Akuntan (akuntansi, proses data, laporan), Pemilik (hanya lihat laporan).
Hapus hanya untuk Administrator dan Akuntan.

## Pekerjaan tersisa

P1 (wajib, kerjakan berurutan):
(Semua butir P1 sudah dikerjakan per entri CHANGELOG 017; menunggu uji dan pemakaian nyata sebelum P2.)

P2 sudah dikerjakan (CHANGELOG 018-019): pesanan beli/jual dan DP, multi sales, komisi, point pelanggan, neraca lajur, analisa laba per item,
gambar item, cetak barcode, import Excel, grafik dashboard. Menunggu uji dan pemakaian nyata.
P3 sudah dikerjakan (CHANGELOG 020): multi serial, ESC/POS, cash drawer, customer display, tema. Import iPos 3.x hanya sebatas judul kolom Excel umum [VERIFIKASI] (format asli iPos 3.x belum tersedia).

## Aturan bisnis

- BR-01 Stok dalam satuan dasar. `qty_base = qty x conversion`.
- BR-02 Mode harga: `single` (harga x konversi), `unit`, `qty_tier` (per jumlah di baris), `level`
  (dari grup pelanggan, fallback level 1).
- BR-03 Diskon bertingkat per baris, lalu potongan baris, lalu potongan faktur. 10+5+2 = 16,21%.
- BR-04 Tipe `goods` (berstok), `service`, `non_inventory`, `assembly` (yang keluar stok komponennya).
- BR-05 HPP FIFO. BR-06 Stok tidak boleh negatif; seluruh transaksi ditolak.
- BR-07 Retur jual memakai HPP penjualan asal; retur beli memakai lapisan asal bila masih ada.
- BR-08 Tunai, kredit, kartu debit/kredit (dengan bank). Kredit membuat hutang/piutang; boleh dibayar sebagian.
- BR-09 DP pesanan = uang muka, mengurangi tagihan saat jadi faktur.
- BR-10 Point per grup: tanpa, tukar barang, atau potongan; mode tidak berubah selama periode berjalan.
- BR-11 Penomoran per jenis, token `[CNT]` (wajib), `[THN]`, `[BLN]`, `[BLNTHN]`, `[DEPT]`.
- BR-13 Jurnal otomatis, debit = kredit, koreksi lewat jurnal pembalik.
- BR-14 Izin `modul.form.aksi`. BR-16 Soft delete dan audit. BR-17 Kasir bisa tunda (F5).
- BR-18 Laporan stok minimum. BR-19 Login email/username, 5 gagal per menit; akun nonaktif ditolak.
- BR-20 Data tiap perusahaan terpisah sepenuhnya.

## Stack

PHP 8.3+ (ekstensi bcmath), Laravel 13, PostgreSQL, Inertia 2 + React 18 + TypeScript, Tailwind,
Breeze, Spatie Permission (teams = `company_id`), maatwebsite/excel, dompdf.

## Perintah

```
php artisan migrate
php artisan app:sync-companies   # setelah menambah izin, penghitung nomor, atau data awal
npm run dev
npm run build                    # termasuk cek tipe (tsc)
php artisan serve
composer test
```

`.env` wajib `DB_CONNECTION=pgsql` (`.env.example` masih sqlite). Atur `APP_TIMEZONE` sesuai zona toko.

## Struktur

- `app/Domain/{Master,Purchasing,Sales,Inventory,Accounting,Settings}`: Actions, Models, Http.
- `app/Support/{Tenancy,Audit,Models}` dan `app/Support/Decimal.php`.
- `resources/js/Pages/<Modul>`.

## Aturan wajib

**Arsitektur**
- Logika bisnis di kelas Action, bukan controller.
- Urutan posting: validasi, transaksi DB, simpan dokumen, gerakkan stok, jurnal, commit.
- Perubahan skema hanya lewat migrasi. Jangan ubah tabel manual.

**Tenant (BR-20)**
- Model bisnis memakai `TenantModel` atau trait `BelongsToCompany`.
- Validasi `exists`/`unique` memakai `TenantRule`.
- Query mentah, laporan, ekspor, dan job wajib menyaring `company_id` sendiri.
- Unik per perusahaan: index parsial `(company_id, ...) WHERE deleted_at IS NULL`.
- RLS PostgreSQL belum diterapkan, jadi scope aplikasi adalah satu-satunya pengaman.

**Uang dan stok**
- Tanpa float. Hitung dengan `App\Support\Decimal`; uang `numeric(18,2)`, kuantitas `numeric(18,4)`.
- Stok disimpan dalam satuan dasar: `qty_base = qty x conversion`.
- Stok tidak boleh negatif (BR-06), termasuk saat ubah/batal dokumen. Kunci baris, urutkan per item (anti-deadlock).
- HPP FIFO. Gunakan `ReceiveStock`, `ConsumeStockFifo`, `ReverseStockMovement`; jangan tulis tabel stok langsung.

**Jurnal dan dokumen**
- `PostJournal` dipanggil di dalam transaksi dokumen sumber; debit = kredit.
- Jurnal tidak diubah atau dihapus: balik dengan `ReverseJournal`.
- Nomor dokumen lewat `NextDocumentNumber`.
- Akun piutang, hutang, dan persediaan tidak boleh dijurnal manual.

**Harga dan hak akses**
- Harga dan diskon dihitung di server; jangan percaya nilai dari browser di kasir.
- Izin `modul.form.aksi`; daftarkan di `PermissionRegistry`.

**PPN tidak diimplementasikan** (keputusan pemilik proyek, mengesampingkan BR-03 dan peta jurnal di spesifikasi).
Jangan tambahkan kolom atau jurnal pajak tanpa diminta.

## Status (per 2026-12-17, entri CHANGELOG 020)

Sudah: fondasi tenant/auth, master, persediaan, pembelian, penjualan, kasir, retur, pembayaran
hutang/piutang, kas, jurnal manual, dan saldo awal (akun, hutang, piutang), tutup periode, laporan, pengaturan (user, hak akses, undangan, backup/restore), dan seluruh P2 (pesanan dan DP, multi sales, komisi, point, laporan tambahan, gambar item, barcode, import Excel, grafik). Sisanya ada di "Pekerjaan tersisa"; perbarui bagian itu tiap tahap selesai.

## Pengujian

Belum ada uji untuk logika bisnis; `tests/` baru berisi uji bawaan Breeze. Uji ditulis pemilik proyek:
jangan klaim sesuatu sudah teruji bila hanya dicek manual. Kasus wajib ada di spesifikasi bagian 11.
Contoh FIFO: beli 10 @5.010 dan 10 @5.100; jual 5 = 25.050, jual 15 = 76.050, jual saat stok 0 ditolak.

## Cara kerja

- Perilaku iPos yang belum pasti tandai `[VERIFIKASI]`; jangan mengarang.
- Jangan decompile atau menyalin kode/aset iPos.
- Setiap perubahan kode (bukan diskusi atau dokumen spesifikasi) wajib menambah satu entri di `CHANGELOG.md`
  dengan format spesifikasi bagian 15. Entri lama tidak diedit.
  Catatan: berkas saat ini berurutan lama ke baru (entri baru di bawah).