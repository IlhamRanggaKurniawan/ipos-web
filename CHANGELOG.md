## [001] 2026-12-08 - Fondasi multi-tenant, autentikasi, hak akses, audit, dan Master Data referensi

### Perubahan
- Setup proyek sesuai bagian 13 (Laravel, Breeze React TS, Spatie permission teams, Excel, DomPDF, Pest).
- Isolasi tenant (BR-20): global scope fail-closed + trait BelongsToCompany, TenantRule untuk exists/unique, TenantModel (soft delete, audit, created_by/updated_by).
- Register mandiri membuat perusahaan + Administrator + data awal (BR-19); login email/username, throttle 5/menit, status akun/perusahaan, wajib ganti sandi awal.
- Hak akses modul.form.aksi, peran bawaan per perusahaan, Administrator via Gate::before (BR-14).
- Audit ubah/hapus dan login/gagal/logout (BR-16, BR-19). Kegagalan login hanya dicatat untuk akun yang ada (company_id tetap NOT NULL).
- Master referensi (9 entitas) lewat controller dan halaman generik; data default per perusahaan.

### Berkas
- Ditambah: app/Support/Tenancy/*, app/Support/Audit/*, app/Support/Models/TenantModel.php, app/Rules/PasswordNotSameAsUsername.php, app/Domain/Settings/{Models,Actions}/*, app/Domain/Master/{Models,Actions,Http/Controllers}/*, app/Domain/Master/MasterEntities.php, app/Http/Middleware/SetCompanyContext.php, app/Http/Requests/Auth/RegisterCompanyRequest.php, resources/js/Pages/Master/Crud/Index.tsx, 8 migrasi (lihat Database)
- Diubah: app/Models/User.php, app/Providers/AppServiceProvider.php, bootstrap/app.php, config/app.php, config/permission.php, routes/web.php, database/seeders/DatabaseSeeder.php, app/Http/Middleware/HandleInertiaRequests.php, app/Http/Requests/Auth/LoginRequest.php, app/Http/Controllers/Auth/{RegisteredUserController,AuthenticatedSessionController,PasswordController,NewPasswordController}.php, resources/js/Pages/Auth/{Login,Register}.tsx, resources/js/Layouts/AuthenticatedLayout.tsx
- Dihapus: -

### Database
- Migrasi: create_permission_tables (Spatie, teams=company_id) (rollback: ya)
- Migrasi: 2026_12_08_100001_create_companies_table (rollback: ya)
- Migrasi: 2026_12_08_100002_add_tenant_columns_to_users_table (rollback: ya)
- Migrasi: 2026_12_08_100003_create_audit_logs_table (rollback: ya; kolom table_name dipakai agar tidak bentrok dengan kata kunci SQL)
- Migrasi: 2026_12_08_100004_create_settings_table (rollback: ya)
- Migrasi: 2026_12_08_110001_create_departments_and_banks_tables (rollback: ya; banks.account_id tanpa FK sampai tabel accounts ada)
- Migrasi: 2026_12_08_110002_create_item_classification_tables (rollback: ya)
- Migrasi: 2026_12_08_110003_create_business_partner_tables (rollback: ya)
- Keunikan (company_id, code/name) memakai unique index parsial WHERE deleted_at IS NULL.

### Aturan bisnis dan konfigurasi
- BR-14, BR-16, BR-19 (undangan staf menyusul), BR-20 diterapkan. RLS PostgreSQL (lapis kedua BR-20) ditunda.
- BR-10: larangan ubah mode point saat poin berjalan menunggu tabel customer_point_ledger.
- Guard isInUse untuk jenis/merek/satuan/gudang/supplier/pelanggan diperluas saat tabel pemakainya ada.
- Konfigurasi baru: REGISTRATION_ENABLED, config('app.registration_enabled'). Kunci settings: company_name, decimal_digits, default_due_days, default_customer_id.

### Langkah menjalankan
- php artisan migrate:fresh --seed
- npm install && npm run dev
- php artisan serve

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: register/login/throttle/ganti sandi awal, isolasi dua perusahaan, CRUD master, audit_logs.

## [002] 2026-12-09 - Master Data: Item, multi satuan, 4 mode harga, rakitan

### Perubahan
- CRUD Item dengan satuan konversi (BR-01), mode harga single/unit/qty_tier/level (BR-02), tipe item dan komponen rakitan (BR-04), diskon bertingkat disc1-3 (disimpan dan divalidasi).
- Action ConvertToBaseQty (qty_base = qty x conversion), ResolveSellPrice (pemilihan harga per mode, fallback level 1), SaveItem (validasi domain + simpan satuan/tangga/level/komponen dalam satu transaksi), DeleteItem.
- Guard isInUse untuk Jenis, Merek, Satuan, dan Item (komponen rakitan).
- Tab Master Data memuat Barang & Jasa; MasterTabs dipakai bersama.
- Decimal helper berbasis bcmath (pembulatan setengah ke atas).

### Berkas
- Ditambah: app/Support/Decimal.php, app/Domain/Master/Models/{Item,ItemUnit,ItemPriceTier,ItemLevelPrice,ItemAssemblyComponent}.php, app/Domain/Master/Actions/{SaveItem,DeleteItem,ConvertToBaseQty,ResolveSellPrice}.php, app/Domain/Master/Http/Requests/ItemRequest.php, app/Domain/Master/Http/Controllers/ItemController.php, resources/js/Components/MasterTabs.tsx, resources/js/Pages/Master/Items/{Index,Form}.tsx, database/migrations/2026_12_09_110004_create_items_tables.php
- Diubah: app/Domain/Master/MasterEntities.php (tabs), app/Domain/Master/Models/{ItemCategory,Brand,Unit}.php (isInUse), routes/web.php, resources/js/Pages/Master/Crud/Index.tsx, resources/js/Layouts/AuthenticatedLayout.tsx
- Dihapus: -

### Database
- Migrasi: 2026_12_09_110004_create_items_tables (rollback: ya)
- Tabel baru: items, item_units, item_price_tiers, item_level_prices, item_assembly_components. Unique parsial (company_id, code) pada items dan (company_id, barcode) pada item_units. CHECK untuk tipe, status, mode harga, diskon 0-100, konversi > 0, qty > 0.
- Tabel anak tanpa soft delete; perubahan tercatat di audit_logs. Barcode dilepas saat item dihapus.

### Aturan bisnis dan konfigurasi
- BR-01, BR-02, BR-04 diterapkan. Komponen rakitan wajib bertipe goods (tanpa rakitan bersarang).
- Ditunda: pemeriksaan stok komponen rakitan (BR-06, Tahap 5); larangan ubah tipe/satuan dasar bila sudah ada stok atau transaksi (Tahap 5); penghitungan diskon efektif (BR-03, Tahap 7); gambar item (P2); multi serial (P3).
- Prasyarat: ekstensi PHP bcmath.

### Langkah menjalankan
- php artisan migrate
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual skenario satuan 1,5 dus = 60 pcs, tangga harga, fallback level 1, validasi rakitan, guard hapus.

## [003] 2026-12-09 - Akuntansi inti: daftar akun, setting perkiraan, mesin jurnal, mesin penomoran

### Perubahan
- Daftar Akun (CRUD + guard akun sistem/terpakai/siklus induk) dan Setting Perkiraan (17 kunci, validasi tipe akun).
- PostJournal (BR-13): wajib di dalam transaksi dokumen sumber, debit = kredit, tidak boleh menjurnal akun induk. ReverseJournal: jurnal pembalik, bukan menimpa.
- NextDocumentNumber (BR-11): penghitung atomik dengan kunci baris, token [CNT] [THN] [BLN] [BLNTHN] [DEPT].
- Seed akun Lampiran B + 5-1100 Diskon Pembelian, setting perkiraan, dan penghitung jurnal per perusahaan (ProvisionAccounting, idempoten).
- Bank terhubung ke akun kas/bank (banks.account_id).
- Perintah app:sync-companies untuk menyinkronkan perusahaan yang sudah ada.

### Berkas
- Ditambah: app/Domain/Accounting/{AccountingDefaults,AccountingMenu}.php, app/Domain/Accounting/Models/{Account,AccountSetting,Journal,JournalLine}.php, app/Domain/Accounting/Actions/{PostJournal,ReverseJournal,SaveAccount,ProvisionAccounting}.php, app/Domain/Accounting/Http/Controllers/{AccountController,AccountSettingController}.php, app/Domain/Settings/Models/NumberSequence.php, app/Domain/Settings/Actions/NextDocumentNumber.php, app/Console/Commands/SyncCompanies.php, resources/js/Pages/Accounting/AccountSettings/Index.tsx, 3 migrasi
- Diubah: app/Domain/Settings/Actions/{PermissionRegistry,ProvisionCompany}.php, app/Support/Tenancy/TenantRule.php, app/Domain/Master/{MasterEntities.php,Http/Controllers/MasterEntityController.php,Models/Bank.php}, routes/web.php, resources/js/Pages/Master/Crud/Index.tsx, resources/js/Layouts/AuthenticatedLayout.tsx
- Dihapus: -

### Database
- Migrasi: 2026_12_09_120001_create_accounts_tables (rollback: ya; FK banks.account_id)
- Migrasi: 2026_12_09_120002_create_journals_tables (rollback: ya; trigger deferred journal_lines_balanced menjaga debit = kredit)
- Migrasi: 2026_12_09_120003_create_number_sequences_table (rollback: ya)
- journals.reversal_of_id ditambahkan di luar kamus data (membedakan jurnal pembalik dari jurnal aktif dokumen). Jurnal tanpa soft delete (tidak boleh diubah/dihapus).

### Aturan bisnis dan konfigurasi
- BR-11 (mesin), BR-13, BR-14 (izin accounting.*).
- Akun 5-1100 Diskon Pembelian ditambahkan ke seed karena kunci purchase_discount wajib (§8) tetapi tidak ada di Lampiran B. Bentuk token [THN]/[BLNTHN] ditandai [VERIFIKASI].
- Ditunda: pemeriksaan periode tertutup di PostJournal (BR-12, Tahap 9); UI penomoran (Tahap 4/11); jurnal manual (Tahap 8).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: daftar akun, setting perkiraan, PostJournal/ReverseJournal via tinker (seimbang, tidak seimbang, di luar transaksi).

## [004] 2026-12-09 - Pengaturan: data perusahaan, pengaturan umum, penomoran transaksi

### Perubahan
- Halaman Data Perusahaan (nama, alamat, telepon; disinkronkan ke settings), Pengaturan Umum (digit desimal 0-3, jatuh tempo default 0-100 hari, pelanggan umum default), dan Penomoran (ubah format/digit/nomor terakhir, penghitung khusus departemen).
- BR-11: format wajib memuat [CNT], token divalidasi, hasil maksimal 50 karakter; penghitung umum tidak bisa dihapus.
- NumberFormat menjadi satu sumber render/validasi format; GeneralSettings sebagai pembaca pengaturan umum untuk modul transaksi.
- Setting diaudit (RecordsAudit). Menu navigasi mengikuti hak akses (nav dibagikan lewat Inertia).

### Berkas
- Ditambah: app/Domain/Settings/{NumberFormat,DocumentTypes,GeneralSettings,SettingsMenu}.php, app/Domain/Settings/Actions/{SaveCompanyProfile,SaveGeneralSettings,SaveNumberSequence,DeleteNumberSequence}.php, app/Domain/Settings/Http/Controllers/{CompanyProfileController,GeneralSettingsController,NumberingController}.php, resources/js/Pages/Settings/{Company/Edit,General/Edit,Numbering/Index}.tsx
- Diubah: app/Domain/Settings/Actions/{NextDocumentNumber,PermissionRegistry}.php, app/Domain/Settings/Models/Setting.php, app/Http/Middleware/HandleInertiaRequests.php, routes/web.php, resources/js/Layouts/AuthenticatedLayout.tsx
- Dihapus: -

### Database
- Tidak ada migrasi.

### Aturan bisnis dan konfigurasi
- BR-11 (UI + validasi), BR-14 (izin settings.numbering.*), BR-16 (audit settings). Kunci settings: company_address ditambahkan.
- Pengaturan digit desimal dan jatuh tempo baru dipakai modul transaksi (Tahap 6-7). Pengguna, peran, backup/restore menyusul di Tahap 11.

### Langkah menjalankan
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: sinkron nama perusahaan ke settings, validasi pengaturan umum, validasi format nomor, penghitung departemen, nomor jurnal mengikuti format baru.

## [005] 2026-12-09 - Persediaan 5A: buku stok FIFO tanpa stok negatif dan saldo awal stok

### Perubahan
- Engine stok: ReceiveStock (lapisan + pergerakan + saldo), ConsumeStockFifo (FIFO, kunci baris saldo dan lapisan, preferensi lapisan untuk retur beli), ReverseStockMovement (batal/ubah; stok masuk yang sudah terpakai ditolak). StockLedger: kunci saldo, urutan baris anti-deadlock.
- Saldo awal stok (SaveOpeningStock/DeleteOpeningStock): lapisan stok + jurnal Persediaan / Modal awal; ubah = batalkan lama lalu posting baru.
- Halaman Posisi Stok dan Saldo Awal; menu Persediaan; izin inventory.*.
- Guard: item dengan pergerakan stok tidak bisa dihapus, tipe goods tidak bisa diubah, satuan dasar tidak bisa diubah; departemen dengan pergerakan tidak bisa dihapus.

### Berkas
- Ditambah: app/Domain/Inventory/{StockLedger,InventoryMenu}.php, app/Domain/Inventory/Models/{StockBalance,StockLayer,StockMovement,StockConsumption,OpeningStock}.php, app/Domain/Inventory/Actions/{ReceiveStock,ConsumeStockFifo,ReverseStockMovement,SaveOpeningStock,DeleteOpeningStock}.php, app/Domain/Inventory/Http/Controllers/{StockPositionController,OpeningStockController}.php, resources/js/Pages/Inventory/{StockPosition,OpeningStocks}/Index.tsx, 2 migrasi
- Diubah: app/Support/Decimal.php, app/Domain/Accounting/{AccountingDefaults.php,Models/Journal.php}, app/Domain/Settings/Actions/PermissionRegistry.php, app/Domain/Master/{Models/Item.php,Models/Department.php,Actions/SaveItem.php}, app/Http/Middleware/HandleInertiaRequests.php, routes/web.php, resources/js/Layouts/AuthenticatedLayout.tsx
- Dihapus: -

### Database
- Migrasi: 2026_12_09_130001_create_stock_tables (rollback: ya)
- Migrasi: 2026_12_09_130002_create_opening_stocks_table (rollback: ya)
- CHECK BR-06: stock_balances.qty_base >= 0; stock_layers.qty_remaining >= 0 dan <= qty_in.
- Di luar kamus data: tabel stock_consumptions (lapisan yang dipakai tiap pergerakan keluar, untuk pembatalan dan HPP retur BR-07); kolom stock_movements.{source_line_id,layer_id,reversal_of_id,reversed_by}; unit_cost memakai 4 desimal (biaya per satuan, bukan jumlah uang), value 2 desimal.
- FIFO diurutkan received_at lalu id. Pembulatan sen per lapisan dapat muncul pada biaya satuan tak bulat.

### Aturan bisnis dan konfigurasi
- BR-01 (stok dalam satuan dasar), BR-04 (hanya goods), BR-05, BR-06 (validasi dalam transaksi + kunci baris + CHECK), BR-13 (jurnal saldo awal).
- Kunci account_settings baru: opening_equity (bawaan 3-1000). Saldo awal stok memakai satuan dasar.
- Ditunda: periode tertutup (BR-12, Tahap 9); saldo awal akun (Tahap 8) wajib tidak mengisi Persediaan lagi agar tidak ganda; kartu stok, item masuk/keluar, opname, transfer, stok minimum (5B).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: contoh FIFO BR-05 (25.050; 76.050; ditolak saat stok 0), pembatalan stok masuk yang sudah terpakai ditolak, saldo awal ubah/hapus beserta jurnal pembalik.

## [006] 2026-12-09 - Persediaan 5B: item masuk/keluar, stok opname, transfer gudang

### Perubahan
- Dokumen persediaan: Item Masuk, Item Keluar (jurnal Persediaan <-> Selisih Stok), Stok Opname (selisih fisik vs sistem menjadi masuk atau keluar FIFO, jurnal bila ada selisih), Transfer Gudang (lapisan dipindahkan dengan biaya dan umur FIFO utuh, tanpa jurnal).
- Ubah dokumen = batalkan pergerakan dan jurnal lama lalu posting ulang; batalkan dokumen = pembalikan + soft delete. Keduanya ditolak bila membuat stok negatif (BR-06). Nomor dokumen dari mesin penomoran (BR-11).
- Satuan per baris dengan konversi ke satuan dasar (BR-01); harga item masuk diisi per satuan dan disimpan per satuan dasar.
- Opname: tombol "Muat stok gudang". Komponen ItemPicker untuk pencarian item.

### Berkas
- Ditambah: app/Domain/Inventory/{StockDocuments,StockDocumentLines}.php, app/Domain/Inventory/Models/{StockAdjustment,StockAdjustmentLine,StockOpname,StockOpnameLine,StockTransfer,StockTransferLine}.php, app/Domain/Inventory/Actions/{UnpostSource,ProvisionInventory,SaveStockAdjustment,SaveStockOpname,SaveStockTransfer,CancelStockDocument}.php, app/Domain/Inventory/Http/Controllers/StockDocumentController.php, resources/js/Components/ItemPicker.tsx, resources/js/Pages/Inventory/Documents/{Index,Form}.tsx, 1 migrasi
- Diubah: app/Domain/Inventory/Actions/ReceiveStock.php, app/Domain/Inventory/InventoryMenu.php, app/Domain/Settings/DocumentTypes.php, app/Domain/Settings/Actions/ProvisionCompany.php, app/Console/Commands/SyncCompanies.php, app/Http/Middleware/HandleInertiaRequests.php, routes/web.php
- Dihapus: -

### Database
- Migrasi: 2026_12_09_140001_create_stock_document_tables (rollback: ya)
- Satu pasang tabel stock_adjustments(+lines) dengan kolom type in/out (kamus data: _in/_out terpisah). Gudang asal/tujuan transfer di header stock_transfers (kamus data: per baris). stock_transfer_lines.value ditambahkan.

### Aturan bisnis dan konfigurasi
- BR-01, BR-04, BR-05, BR-06, BR-11, BR-13 diterapkan. Dokumen dengan banyak baris memproses baris urut item_id dan mengunci saldo transfer urut gudang (anti-deadlock).
- Opname barang lebih: biaya lapisan terbaru, atau harga pokok master bila belum ada lapisan [VERIFIKASI]. Item yang sama tidak boleh dua baris dalam satu dokumen.
- Penghitung nomor baru: stock_adjustment_in (IM), stock_adjustment_out (IK), stock_opname (SO), stock_transfer (TG); disinkronkan lewat app:sync-companies.
- Ditunda: periode tertutup (BR-12, Tahap 9); kartu stok, stok minimum, mutasi (5C).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: item keluar melebihi stok ditolak tanpa menaikkan nomor, pembatalan item masuk yang sudah terpakai ditolak, transfer mempertahankan nilai stok, opname lebih/kurang/sama, satuan dus.

## [007] 2026-12-09 - Persediaan 5C: Kartu Stok, Stok Minimum, Mutasi Stok

### Perubahan
- Kartu Stok: pilih item, gudang (atau semua), rentang tanggal; saldo awal, saldo berjalan (jumlah dan nilai), nomor dokumen sumber, penanda pembatalan; dibatasi 2.000 baris.
- Stok Minimum (BR-18): mode total semua gudang atau per gudang, menampilkan stok, minimum, dan kekurangan.
- Mutasi Stok: awal, masuk, keluar, akhir per item untuk periode dan gudang terpilih, dengan kontrol jumlah seluruh pergerakan terhadap stock_balances.
- Kelas query (StockCardQuery, StockMinimumQuery, StockMutationQuery, SourceDocuments) dipisah dari controller agar dipakai ulang oleh ekspor laporan di Tahap 10. Komponen Pagination bersama.

### Berkas
- Ditambah: app/Domain/Inventory/Reports/{SourceDocuments,StockCardQuery,StockMinimumQuery,StockMutationQuery}.php, app/Domain/Inventory/Http/Controllers/StockReportController.php, resources/js/Components/Pagination.tsx, resources/js/Pages/Inventory/Reports/{StockCard,StockMinimum,StockMutation}.tsx
- Diubah: app/Domain/Settings/Actions/PermissionRegistry.php, app/Domain/Inventory/InventoryMenu.php, app/Http/Middleware/HandleInertiaRequests.php, routes/web.php
- Dihapus: -

### Database
- Tidak ada migrasi.

### Aturan bisnis dan konfigurasi
- BR-18, BR-01 (stok dalam satuan dasar). Izin baru: master.stock_card.*, inventory.stock_minimum.*, inventory.stock_mutation.* (sinkron lewat app:sync-companies).
- "Kontrol mutasi" tidak didefinisikan dokumen; ditafsirkan sebagai pemeriksaan integritas buku stok terhadap saldo [VERIFIKASI]. Stok minimum per gudang hanya untuk gudang yang punya baris saldo [VERIFIKASI].
- Label dokumen sumber di kartu stok akan menambah pembelian/penjualan di Tahap 6-7.
- Ditunda: ekspor PDF/Excel dan cetak laporan (Tahap 10). Persediaan P1 selesai di tahap ini.

### Langkah menjalankan
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: saldo akhir kartu stok = posisi stok, saldo awal setelah menggeser tanggal, mode stok minimum, kontrol mutasi (uji dengan mengubah saldo lewat tinker lalu mengembalikan).

## [008] 2026-12-10 - Pembelian 6A: pembelian, retur beli, dan hutang (tanpa PPN)

### Perubahan
- Pembelian: stok masuk FIFO per baris (satuan + konversi, BR-01), diskon bertingkat d1+d2+d3 dan potongan faktur (BR-03, pembulatan setengah ke atas), metode tunai/kredit/kartu debit/kartu kredit dengan bank (BR-08), jatuh tempo tanggal + N hari. Jurnal Persediaan lawan Kas/Bank/Hutang. Baris payables dibuat untuk pembelian kredit.
- Ubah/batalkan pembelian ditolak bila barangnya sudah terpakai (BR-06), hutangnya sudah dibayar/diretur, atau sudah memiliki retur.
- Retur beli: stok keluar dari lapisan pembelian asal lebih dulu, sisanya FIFO (BR-07); ditolak bila stok tidak cukup (BR-06); jumlah retur dibatasi per baris pembelian. Pengembalian via kas, bank, atau potong hutang (pembelian kredit asal, tidak melebihi sisa hutang).
- PaymentMethods (BR-08) dan PurchaseCalculator sebagai komponen bersama; StockDocumentLines mendukung baris item sama dan membawa input asli.
- PPN tidak diimplementasikan atas permintaan pengguna: tanpa kolom tax, tanpa jurnal PPN Masukan; kunci setting vat_in/vat_out tetap ada tetapi tidak dipakai.

### Berkas
- Ditambah: app/Domain/Accounting/PaymentMethods.php, app/Domain/Purchasing/{PurchaseCalculator,PurchasingMenu}.php, app/Domain/Purchasing/Models/{Purchase,PurchaseLine,Payable,PurchaseReturn,PurchaseReturnLine}.php, app/Domain/Purchasing/Actions/{PostPurchase,PostPurchaseReturn,ProvisionPurchasing}.php, app/Domain/Purchasing/Http/Controllers/PurchaseDocumentController.php, resources/js/Pages/Purchasing/{Documents/Index,Purchases/Form,Returns/Form}.tsx, 1 migrasi
- Diubah: app/Domain/Inventory/StockDocumentLines.php, app/Domain/Inventory/Reports/SourceDocuments.php, app/Domain/Settings/{DocumentTypes.php,Actions/PermissionRegistry.php,Actions/ProvisionCompany.php}, app/Console/Commands/SyncCompanies.php, app/Domain/Master/Models/{Supplier,Bank}.php, app/Http/Middleware/HandleInertiaRequests.php, routes/web.php, resources/js/Layouts/AuthenticatedLayout.tsx
- Dihapus: -

### Database
- Migrasi: 2026_12_10_150001_create_purchasing_tables (rollback: ya)
- Tabel: purchases, purchase_lines, payables, purchase_returns, purchase_return_lines. CHECK untuk metode bayar, jatuh tempo wajib untuk kredit, bank wajib untuk kartu, potong hutang wajib punya pembelian asal, paid + returned <= amount.
- Di luar kamus data: payables.returned; purchase_return_lines.purchase_line_id; kolom tax dihilangkan (permintaan pengguna).

### Aturan bisnis dan konfigurasi
- BR-01, BR-03 (tanpa pajak), BR-05, BR-06, BR-07, BR-08, BR-11 (penghitung purchase=BL, purchase_return=RB), BR-13.
- Pembulatan uang memakai min(digit desimal, 2) karena kolom uang 2 desimal [VERIFIKASI]. Potongan faktur dialokasikan proporsional ke biaya stok; akun purchase_discount tidak dipakai. Nilai retur = HPP barang yang dikeluarkan. Potong hutang hanya untuk pembelian kredit yang menjadi asal retur [VERIFIKASI].
- Ditunda: pembayaran hutang, riwayat harga beli, daftar hutang (6B); pesanan beli dan DP (P2); periode tertutup (BR-12, Tahap 9); cetak faktur (Tahap 10).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: total diskon bertingkat 83.790, konversi dus, jurnal dan hutang pembelian kredit, pembatalan pembelian yang barangnya terpakai ditolak, retur memakai lapisan pembelian asal (10.200), batas retur, potong hutang.

## [009] 2026-12-10 - Pembelian 6B: pembayaran hutang, hutang beredar, riwayat harga beli

### Perubahan
- Pembayaran Hutang (BR-08): satu pembayaran dialokasikan ke beberapa faktur, boleh sebagian; kelebihan bayar ditolak; metode tunai/kartu debit/kartu kredit dengan bank; jurnal Hutang lawan Kas/Bank. Ubah dan batalkan mengembalikan hutang dan membalik jurnal.
- Hutang Beredar: per faktur (sisa, retur, hari lewat jatuh tempo, filter supplier dan jatuh tempo) dan umur hutang per supplier (belum jatuh tempo, 1-30, 31-60, 61-90, >90).
- Riwayat Harga Beli per item (filter supplier dan tanggal) dengan ringkasan biaya terakhir, terendah, dan tertinggi per satuan dasar.
- Menu utama memakai tab pertama yang boleh dibuka pengguna (menghindari 403 pada izin sebagian). Akuntan mendapat izin lihat hutang beredar dan pembayaran hutang.

### Berkas
- Ditambah: app/Domain/Purchasing/Models/{PayablePayment,PayablePaymentAllocation}.php, app/Domain/Purchasing/Actions/PostPayablePayment.php, app/Domain/Purchasing/Http/Controllers/{PayablePaymentController,PayableReportController}.php, resources/js/Pages/Purchasing/Payments/{Index,Form}.tsx, resources/js/Pages/Purchasing/Reports/{Outstanding,PriceHistory}.tsx, 1 migrasi
- Diubah: app/Domain/Purchasing/PurchasingMenu.php, app/Domain/Purchasing/Actions/ProvisionPurchasing.php, app/Domain/Settings/{DocumentTypes.php,Actions/PermissionRegistry.php}, app/Domain/Master/Models/{Supplier,Bank}.php, app/Http/Middleware/HandleInertiaRequests.php, routes/web.php, resources/js/Layouts/AuthenticatedLayout.tsx
- Dihapus: -

### Database
- Migrasi: 2026_12_10_160001_create_payable_payment_tables (rollback: ya)
- Tabel: payable_payments, payable_payment_allocations (unik per pembayaran+hutang, amount > 0). payables CHECK paid + returned <= amount menjadi pengaman kelebihan bayar di database.

### Aturan bisnis dan konfigurasi
- BR-08, BR-11 (penghitung payable_payment=BH), BR-13, BR-14.
- Umur hutang dihitung dari sisa saat ini; "per tanggal" hanya menggeser hari lewat jatuh tempo, bukan saldo historis [VERIFIKASI].
- Ditunda: saldo awal hutang (opening_payables) di Tahap 8 (payables.purchase_id akan dilonggarkan saat itu); periode tertutup (BR-12, Tahap 9); ekspor/cetak laporan (Tahap 10).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: bayar sebagian, kelebihan bayar ditolak, beberapa faktur sekaligus, ubah/batal pembayaran, pembatalan pembelian setelah dibayar ditolak, total umur = total per faktur.

## [010] 2026-12-10 - Penjualan 7A: penjualan back office (tanpa PPN)

### Perubahan
- Penjualan back office: harga otomatis per mode harga dan level pelanggan (BR-02, dapat diubah manual), diskon bertingkat, potongan baris, dan potongan faktur (BR-03), satuan dan konversi (BR-01), pembayaran campuran tunai/kartu/kredit (BR-08).
- Stok keluar FIFO per baris; rakitan mengeluarkan komponen; jasa dan non-inventory tanpa stok (BR-04). Ditolak bila stok kurang tanpa menyimpan apa pun (BR-06). Permintaan stok diurutkan per item (anti-deadlock).
- Jurnal penjualan bruto (Penjualan kredit, Diskon Penjualan debit, Kas/Bank/Piutang debit) dan jurnal HPP terpisah (BR-13). Piutang dibuat untuk bagian kredit dengan jatuh tempo; penjualan kredit hanya untuk pelanggan terdaftar dan dalam batas kredit.
- Ubah/batalkan penjualan membalik stok dan jurnal; ditolak bila piutangnya sudah dibayar atau diretur.
- PPN tidak diimplementasikan atas permintaan pengguna (tanpa kolom tax dan jurnal PPN Keluaran).

### Berkas
- Ditambah: app/Domain/Sales/{SaleLines,SaleCalculator,SalesMenu}.php, app/Domain/Sales/Models/{Sale,SaleLine,SalePayment,Receivable}.php, app/Domain/Sales/Actions/{PostSale,ProvisionSales}.php, app/Domain/Sales/Http/Controllers/SaleController.php, resources/js/Pages/Sales/Sales/{Index,Form}.tsx, 1 migrasi
- Diubah: app/Domain/Settings/{DocumentTypes.php,Actions/PermissionRegistry.php,Actions/ProvisionCompany.php}, app/Domain/Inventory/Reports/SourceDocuments.php, app/Console/Commands/SyncCompanies.php, app/Domain/Master/Models/{Customer,Bank,Item}.php, app/Http/Middleware/HandleInertiaRequests.php, routes/web.php, resources/js/Layouts/AuthenticatedLayout.tsx
- Dihapus: -

### Database
- Migrasi: 2026_12_10_170001_create_sales_tables (rollback: ya)
- Tabel: sales, sale_lines, sale_payments, receivables. CHECK untuk sumber, nilai tidak negatif, metode bayar, bank wajib untuk kartu, paid + returned <= amount.
- Di luar kamus data: sales.gross_total dan sales.subtotal; kolom tax dihilangkan; sale_salespersons ditunda (P2).

### Aturan bisnis dan konfigurasi
- BR-01, BR-02, BR-03 (tanpa pajak), BR-04, BR-05, BR-06, BR-08, BR-11 (penghitung sale=PJ), BR-13.
- Pembulatan uang memakai min(digit desimal, 2). Batas kredit 0 berarti tanpa batas [VERIFIKASI]. Total pembayaran harus sama dengan total penjualan; kembalian ditangani di kasir (7B).
- Ditunda: kasir hold/pending (7B); retur jual, pembayaran piutang, piutang beredar, riwayat harga jual (7C); multi sales, point pelanggan, pesanan/DP (P2); periode tertutup (BR-12, Tahap 9).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: FIFO 25.050 dan 76.050 lalu penolakan stok 0, diskon 10+5+2 menjadi 83.790, jual 1,5 dus keluar 60 pcs, mode harga dan fallback level 1, pembayaran campuran, kredit dan batas kredit, rakitan, jasa, ubah/batalkan.

## [011] 2026-12-10 - Penjualan 7B: kasir (POS)

### Perubahan
- Layar kasir penuh: fokus ke kolom kode/barcode (barcode tepat, lalu kode item, lalu pencarian nama), F5 tunda, F8 bayar, pembayaran campuran dengan kembalian, struk 58/80 mm lewat CSS print.
- Keranjang tertunda disimpan di tabel pos_held_carts dengan keterangan dan dapat dilanjutkan; lanjutkan = ambil dan hapus dalam satu transaksi (BR-17).
- Harga dan diskon kasir selalu dihitung server (browser hanya mengirim item, satuan, jumlah); total pembayaran berasal dari endpoint pratinjau server (BR-03).
- Checkout memakai PostSale (source=pos): stok FIFO, jurnal penjualan dan HPP, kunci baris untuk dua kasir bersamaan (BR-06). Penomoran kasir terpisah pos_sale (KS, BR-11).
- Riwayat Kasir: cetak ulang struk dan pembatalan (izin sales.pos.delete).
- Quote (harga dan diskon bawaan) diekstrak dan dipakai bersama layar penjualan.

### Berkas
- Ditambah: app/Domain/Sales/Quote.php, app/Domain/Sales/Models/PosHeldCart.php, app/Domain/Sales/Http/Controllers/PosController.php, resources/js/Components/Receipt.tsx, resources/js/Pages/Sales/Pos/{Index,History}.tsx, 1 migrasi
- Diubah: app/Domain/Sales/{SalesMenu.php,Actions/PostSale.php,Actions/ProvisionSales.php,Http/Controllers/SaleController.php}, app/Domain/Settings/DocumentTypes.php, routes/web.php, .env (APP_TIMEZONE)
- Dihapus: -

### Database
- Migrasi: 2026_12_10_180001_create_pos_held_carts_table (rollback: ya)

### Aturan bisnis dan konfigurasi
- BR-02, BR-03, BR-05, BR-06, BR-08, BR-11, BR-13, BR-17.
- Tanggal penjualan kasir dari server; atur APP_TIMEZONE sesuai zona waktu toko. Gudang kasir dipilih di layar dan diingat browser (hanya departemen bertanda toko). Keranjang tertunda terlihat oleh semua kasir perusahaan.
- Ditunda: retur jual, pembayaran piutang, piutang beredar, riwayat harga jual (7C); ESC/POS dan customer display (P3); periode tertutup (BR-12, Tahap 9).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: scan dan penggabungan baris, bayar tunai dengan kembalian dan campuran, struk 58/80, nomor KS, tunda dan lanjutkan, penolakan stok habis tanpa menyimpan apa pun, uji dua kasir dengan penahan kunci, akses Kasir tidak bisa membuka Akuntansi (403), cetak ulang dan batal dari Riwayat Kasir.

## [012] 2026-12-10 - Penjualan 7C: retur jual, pembayaran piutang, piutang beredar, riwayat harga jual

### Perubahan
- Retur jual (BR-07): stok kembali sebagai lapisan baru dengan HPP dari pergerakan penjualan asal (rakitan mengembalikan komponen); nilai pengembalian = porsi nilai bersih baris (termasuk porsi potongan faktur), retur terakhir mengambil sisa persis. Pengembalian via kas, bank, atau potong piutang (penjualan kredit, tidak melebihi sisa piutang). Jurnal Retur Penjualan lawan Kas/Bank/Piutang dan Persediaan lawan HPP.
- Pembayaran piutang (BR-08): alokasi ke beberapa faktur, boleh sebagian, kelebihan bayar ditolak, tunai atau kartu dengan bank, jurnal Kas/Bank lawan Piutang; ubah dan batalkan mengembalikan piutang.
- Piutang Beredar per faktur dan umur per pelanggan; Riwayat Harga Jual per item dan pelanggan dengan harga efektif per satuan dasar.
- Guard: penjualan yang sudah diretur tidak bisa diubah/dibatalkan; retur yang barangnya sudah terjual lagi tidak bisa dibatalkan (BR-06).
- Daftar dokumen penjualan generik (Retur Jual, Pembayaran Piutang) dan Decimal::money untuk tampilan.

### Berkas
- Ditambah: app/Domain/Sales/Models/{SaleReturn,SaleReturnLine,ReceivablePayment,ReceivablePaymentAllocation}.php, app/Domain/Sales/Actions/{PostSaleReturn,PostReceivablePayment}.php, app/Domain/Sales/Http/Controllers/{SaleReturnController,ReceivablePaymentController,ReceivableReportController}.php, resources/js/Pages/Sales/{Documents/Index,Returns/Form,Payments/Form,Reports/Outstanding,Reports/PriceHistory}.tsx, 1 migrasi
- Diubah: app/Domain/Sales/{SalesMenu.php,Actions/PostSale.php,Actions/ProvisionSales.php}, app/Domain/Settings/DocumentTypes.php, app/Domain/Inventory/Reports/SourceDocuments.php, app/Domain/Master/Models/{Customer,Bank}.php, app/Support/Decimal.php, routes/web.php
- Dihapus: -

### Database
- Migrasi: 2026_12_10_190001_create_sale_return_and_receipt_tables (rollback: ya)
- Tabel: sale_returns, sale_return_lines, receivable_payments, receivable_payment_allocations. CHECK untuk metode pengembalian/pembayaran, bank wajib, jumlah > 0, alokasi > 0; receivables CHECK paid + returned <= amount sebagai pengaman kelebihan bayar.

### Aturan bisnis dan konfigurasi
- BR-05, BR-06, BR-07, BR-08, BR-11 (penghitung sale_return=RJ, receivable_payment=BP), BR-13.
- Retur wajib mengacu ke penjualan dan baris asal; satuan retur sama dengan satuan baris penjualan [VERIFIKASI]. Retur sebagian rakitan membulatkan jumlah komponen ke 4 desimal.
- Umur piutang dari sisa saat ini; "per tanggal" hanya menggeser hari lewat jatuh tempo [VERIFIKASI].
- Ditunda: saldo awal piutang/hutang dan kas/jurnal manual (Tahap 8); periode tertutup (BR-12, Tahap 9); ekspor/cetak (Tahap 10); komisi sales, point, pesanan/DP (P2).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: retur sebagian dengan HPP asal, sisa persis, nilai retur penjualan berdiskon, potong piutang, guard penjualan dan retur, rakitan dan jasa, pembayaran piutang sebagian/multi-faktur/kelebihan bayar, total aging = total per faktur.

## [013] 2026-12-10 - Akuntansi 8A: kas masuk/keluar/transfer dan jurnal manual

### Perubahan
- Kas Masuk, Kas Keluar, dan Transfer Kas (cash_transactions): akun asal dikredit dan akun tujuan didebit; kas masuk/keluar mewajibkan satu sisi akun kas/bank dan sisi lawan bukan kas; ubah = jurnal lama dibalik lalu diposting ulang; batalkan = jurnal pembalik.
- Jurnal manual (BR-13): minimal dua baris, debit = kredit, bukan akun induk; Daftar Jurnal (otomatis dan manual) dengan filter periode/sumber/pencarian, rincian baris, dan pembalikan jurnal manual.
- Akun piutang, hutang, dan persediaan tidak boleh dijurnal manual atau dijadikan lawan kas agar buku bantu tetap sama dengan buku besar [VERIFIKASI].

### Berkas
- Ditambah: app/Domain/Accounting/{PostableAccounts,JournalSources}.php, app/Domain/Accounting/Models/CashTransaction.php, app/Domain/Accounting/Actions/{PostCashTransaction,PostManualJournal}.php, app/Domain/Accounting/Http/Controllers/{CashTransactionController,JournalController}.php, resources/js/Pages/Accounting/{Cash/Form,Journals/Index,Journals/Form}.tsx, 1 migrasi
- Diubah: app/Domain/Accounting/{AccountingMenu.php,Actions/ProvisionAccounting.php}, app/Domain/Settings/DocumentTypes.php, resources/js/Pages/Sales/Documents/Index.tsx (prop heading), routes/web.php
- Dihapus: -

### Database
- Migrasi: 2026_12_10_200001_create_cash_transactions_table (rollback: ya). CHECK jenis in/out/transfer, jumlah > 0, akun asal <> tujuan.

### Aturan bisnis dan konfigurasi
- BR-11 (penghitung cash_in=KM, cash_out=KK, cash_transfer=TK), BR-13, BR-14 (izin accounting.cash_transaction.* dan accounting.journal.*).
- Hanya jurnal manual yang dapat dibalik dari Daftar Jurnal; jurnal otomatis dibalik lewat dokumen sumbernya.
- Ditunda: saldo awal akun/hutang/piutang (8B); periode tertutup (BR-12, Tahap 9); buku besar, neraca saldo, laporan kas, dan ekspor (Tahap 10).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run dev

### Pengujian
- Uji otomatis ditulis pengguna. Verifikasi manual: kas masuk/keluar/transfer dan penolakan akun yang salah, jurnal manual seimbang dan penolakannya, pembalikan, jumlah debit = kredit di seluruh jurnal.

## [014] 2026-12-15 - Akuntansi 8B: saldo awal akun, hutang awal, piutang awal

### Perubahan
- Saldo Awal Akun: satu layar berisi semua akun yang boleh dijurnal manual (bukan induk, bukan kendali piutang/hutang/persediaan, bukan Modal Awal). Simpan = jurnal lama dibalik, jurnal `opening_balance` baru diposting; selisih debit-kredit otomatis ke akun Modal Awal (`opening_equity`).
- Hutang Awal dan Piutang Awal per supplier/pelanggan (nomor, tanggal, jatuh tempo, referensi faktur lama, jumlah): membuat baris `payables`/`receivables` tanpa faktur sehingga ikut Hutang/Piutang Beredar, umur, dan pembayaran. Jurnal: Modal Awal lawan Hutang Usaha (hutang awal) atau Piutang Usaha lawan Modal Awal (piutang awal).
- Ubah atau hapus saldo awal hutang/piutang ditolak bila sudah ada pembayaran atau retur; selain itu jurnalnya dibalik dan diposting ulang.
- Saldo awal stok tidak diubah (sudah menjurnal Persediaan lawan Modal Awal); akun persediaan sengaja tidak bisa diisi di Saldo Awal Akun agar tidak ganda.

### Berkas
- Ditambah: app/Domain/Accounting/Models/{OpeningBalance,OpeningPayable,OpeningReceivable}.php, app/Domain/Accounting/Actions/{SaveOpeningBalances,SaveOpeningDebt}.php, app/Domain/Accounting/Http/Controllers/{OpeningBalanceController,OpeningDebtController}.php, resources/js/Pages/Accounting/{OpeningBalances/Edit,OpeningDebts/Form}.tsx, 1 migrasi
- Diubah: app/Domain/Accounting/{AccountingMenu,JournalSources}.php, app/Domain/Accounting/Actions/ProvisionAccounting.php, app/Domain/Purchasing/{Models/Payable,Actions/PostPayablePayment,Http/Controllers/PayableReportController,Http/Controllers/PayablePaymentController}.php, app/Domain/Sales/{Models/Receivable,Actions/PostReceivablePayment,Http/Controllers/ReceivableReportController,Http/Controllers/ReceivablePaymentController}.php, app/Domain/Settings/{DocumentTypes,Actions/PermissionRegistry}.php, routes/web.php
- Dihapus: -

### Database
- Migrasi: 2026_12_15_100001_create_opening_balance_tables (rollback: ya; rollback menghapus baris hutang/piutang awal).
- Tabel baru: opening_balances (unik parsial per akun, tepat satu sisi debit/kredit), opening_payables, opening_receivables. `payables.purchase_id` dan `receivables.sale_id` kini nullable, ditambah `opening_payable_id`/`opening_receivable_id`; CHECK tepat satu sumber terisi.

### Aturan bisnis dan konfigurasi
- BR-13 (jurnal seimbang, koreksi lewat pembalik), BR-11 (penghitung opening_payable=HA, opening_receivable=PA), BR-14 (izin accounting.opening_balance|opening_payable|opening_receivable.*), BR-20.
- Laporan hutang/piutang memakai left join agar saldo awal tampil dengan nomor dokumen saldo awal.
- Batas kredit pelanggan (PostSale) ikut menghitung piutang awal karena dibaca dari tabel receivables.
- Tanggal saldo awal satu untuk semua akun [VERIFIKASI: iPos mungkin per akun]. Belum ada pengecekan periode tertutup (Tahap 9).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run build

### Pengujian
- Uji otomatis ditulis pengguna. Dicek manual lewat skrip tinker yang di-rollback: jurnal saldo awal seimbang dengan penyeimbang Modal Awal, simpan ulang mengganti jurnal lama, akun kendali ditolak, hutang/piutang awal membuat baris buku bantu, ubah, hapus, dan hapus ditolak bila sudah dibayar. Tampilan browser belum dicoba; `tsc` masih menolak Master/Items/Form.tsx (kesalahan lama, bukan dari tahap ini).


## [015] 2026-12-15 - Tahap 9: tutup periode (BR-12)

### Perubahan
- Tutup bulanan (menu Akuntansi > Tutup Periode, izin process.period.*): mengunci periode dan menyimpan saldo akhir kumulatif per akun (period_balances). Penutupan berurutan, periode yang belum berakhir ditolak.
- Tutup tahunan dilakukan bersama penutupan Desember (opsional): jurnal penutup (sumber year_closing) menolkan akun pendapatan/HPP/beban s.d. akhir tahun dan memindahkan selisihnya ke Laba Ditahan.
- Buka kembali hanya periode tertutup terakhir; jurnal penutup tahun dibalik pada tanggal aslinya.
- Penolakan periode tertutup dipasang di PostJournal, ReverseJournal (tanggal jurnal asal), ReceiveStock, ConsumeStockFifo, dan ReverseStockMovement (tanggal pergerakan asal), sehingga semua dokumen yang menjurnal atau menggerakkan stok otomatis ditolak.

### Berkas
- Ditambah: app/Domain/Accounting/{PeriodGuard.php,Models/AccountingPeriod.php,Models/PeriodBalance.php,Actions/ClosePeriod.php,Actions/ReopenPeriod.php,Http/Controllers/PeriodController.php}, resources/js/Pages/Accounting/Periods/Index.tsx, 1 migrasi
- Diubah: app/Domain/Accounting/{AccountingMenu,JournalSources}.php, app/Domain/Accounting/Actions/{PostJournal,ReverseJournal}.php, app/Domain/Inventory/Actions/{ReceiveStock,ConsumeStockFifo,ReverseStockMovement}.php, app/Domain/Settings/Actions/PermissionRegistry.php, routes/web.php

### Database
- Migrasi: 2026_12_15_110001_create_accounting_periods_tables (rollback: ya). Tabel accounting_periods (unik per tahun-bulan, CHECK tutup tahun hanya Desember) dan period_balances.

### Aturan bisnis dan konfigurasi
- BR-12, BR-13. Tahun buku diasumsikan tahun kalender [VERIFIKASI].
- Batas kunci = akhir periode tertutup terakhir; tanggal sebelumnya juga terkunci.
- Dokumen tanpa gerakan stok maupun jurnal (mis. jasa bernilai nol) belum dijaga tanggalnya.
- Nama bulan memakai locale aplikasi (Inggris bila APP_LOCALE belum diatur).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run build

### Pengujian
- Uji otomatis ditulis pengguna. Dicek manual lewat tinker (di-rollback): tutup berurutan Maret-Desember 2025 dengan tutup tahun, saldo akhir dan jurnal penutup benar, posting 31-12-2025 ditolak, lompat bulan ditolak, buka kembali memulihkan saldo laba rugi.


## [016] 2026-12-15 - Tahap 10: laporan (katalog, cetak, PDF, Excel)

### Perubahan
- Kerangka laporan generik: tiap laporan = definisi (judul, kelompok, filter, query) yang menghasilkan kolom dan baris; satu layar (Laporan > pilih laporan) dengan filter periode/tanggal/pilihan, tombol Cetak (halaman siap cetak), PDF (dompdf), dan Excel (maatwebsite/excel, angka diekspor sebagai angka).
- 29 laporan: Master (barang, supplier, pelanggan, sales); Pembelian (pembelian, retur beli); Penjualan (penjualan, retur jual, per item); Hutang/Piutang (beredar, umur, pembayaran, masing-masing untuk hutang dan piutang); Persediaan (posisi, kartu stok, masuk/keluar, transfer gudang, mutasi, stok minimum); Akuntansi (daftar akun, kas, jurnal, buku besar, neraca saldo); Keuangan (laba rugi, neraca).
- Laba rugi mengabaikan jurnal penutup tahun agar tahun tertutup tetap utuh; neraca memakai Laba (rugi) berjalan dari semua akun laba rugi sehingga seimbang sebelum dan sesudah tutup tahun.
- Izin per laporan `report.<slug>.view` (slug memakai garis bawah), terdaftar otomatis di PermissionRegistry; peran Pemilik (report.*.view) dan Akuntan (report.*) otomatis mendapatkannya. Menu "Laporan" hanya muncul bila ada laporan yang boleh dilihat.
- Memperbaiki kesalahan tipe lama di resources/js/Pages/Master/Items/Form.tsx (tsc kini bersih, `npm run build` lulus).

### Berkas
- Ditambah: app/Domain/Reports/{ReportResult,ReportRegistry,ReportExport}.php, app/Domain/Reports/Definitions/{Kit,MasterReports,TradeReports,DebtReports,StockReports,AccountingReports}.php, app/Domain/Reports/Http/ReportController.php, resources/views/reports/export.blade.php, resources/js/Pages/Reports/{Index,Show}.tsx
- Diubah: app/Domain/Settings/Actions/PermissionRegistry.php, app/Http/Middleware/HandleInertiaRequests.php, resources/js/Layouts/AuthenticatedLayout.tsx, resources/js/Pages/Master/Items/Form.tsx, routes/web.php
- Dihapus: -

### Database
- Tidak ada migrasi.

### Aturan bisnis dan konfigurasi
- BR-18 (stok minimum), BR-20: setiap query laporan menyaring company_id sendiri lewat Kit::table; laporan hanya membaca.
- Laporan hutang/piutang beredar dan umur menunjukkan posisi saat ini; "per tanggal" hanya menggeser hari lewat jatuh tempo [VERIFIKASI: iPos mungkin menghitung mundur posisi pada tanggal lampau].
- Posisi stok dan stok minimum menunjukkan posisi saat ini; kartu stok dan mutasi memakai rentang tanggal. Nilai persediaan dari lapisan FIFO.
- Batas 20.000 baris per laporan; tidak ada paginasi di layar.
- Lembar kerja Excel dan PDF memakai angka terformat id-ID (PDF) atau angka mentah (Excel). Layar stok lama (Persediaan > Posisi/Kartu/Mutasi/Minimum) dan Hutang/Piutang Beredar tetap ada.
- Penjualan per item memakai nilai baris sebelum potongan faktur.

### Langkah menjalankan
- php artisan app:sync-companies   (menambah izin laporan ke peran)
- npm run build

### Pengujian
- Uji otomatis ditulis pengguna. Dicek manual: seluruh 29 laporan dijalankan di dua perusahaan dengan filter bawaan dan filter terisi tanpa galat SQL; data sintetis (di-rollback) memberi neraca seimbang, laba rugi 700, neraca saldo debit = kredit, buku besar bersaldo berjalan, dan neraca tetap seimbang setelah tutup tahun; ekspor HTML, cetak, PDF, dan XLSX mengembalikan 200 dengan tipe benar. Tampilan browser belum dicoba. Laporan pembelian, penjualan, hutang/piutang, dan stok baru dites pada tabel kosong (hanya sintaks dan eksekusi query).


## [017] 2026-12-15 - Tahap 11: pengaturan user, hak akses, undangan, backup/restore

### Perubahan
- User (Pengaturan > User, izin settings.user.*): tambah, ubah, nonaktifkan, hapus (soft delete); satu peran per pengguna. Administrator dapat mengganti sandi staf dari form ubah (tanpa SMTP); sandi dari Administrator mewajibkan pengguna menggantinya saat masuk. Administrator aktif terakhir tidak boleh dinonaktifkan, dihapus, atau diturunkan perannya; akun sendiri tidak bisa dihapus.
- Hak akses (settings.role.*): matriks izin modul.form.aksi per peran, peran kustom (buat/hapus bila tidak dipakai), peran bawaan tidak dapat dihapus, Administrator terkunci. Hanya nama izin yang terdaftar di PermissionRegistry yang diterima.
- Undangan staf: tautan sekali pakai berlaku 7 hari (tabel invitations, token hanya disimpan sebagai hash SHA-256), ditampilkan sekali saat dibuat, dapat dicabut; halaman publik /invitation/{token} (throttle 10/menit) membuat akun dengan peran undangan.
- Backup/restore per perusahaan (settings.backup.view untuk unduh, settings.backup.update untuk restore): backup JSON bertahap dari semua tabel ber-company_id (kecuali user, perusahaan, audit, peran, undangan); restore mengganti seluruh data bisnis perusahaan dalam satu transaksi.
- Perbaikan: halaman Saldo Awal Akun (tahap 8B) mengembalikan 500 karena memanggil relasi yang tidak ada pada AccountSetting; kini memakai query akun langsung.

### Berkas
- Ditambah: app/Domain/Settings/{Models/Invitation.php, Actions/{SaveUser,AcceptInvitation,SaveRolePermissions}.php, Backup/{CompanySchema,BackupCompany,RestoreCompany}.php, Http/Controllers/{UserController,RoleController,BackupController,InvitationAcceptController}.php}, resources/js/Pages/Settings/{Users/Index,Users/Form,Roles/Index,Roles/Edit,Backup/Index}.tsx, resources/js/Pages/Auth/AcceptInvitation.tsx, 1 migrasi
- Diubah: app/Domain/Settings/{SettingsMenu.php,Actions/PermissionRegistry.php}, app/Domain/Accounting/Http/Controllers/OpeningBalanceController.php, routes/web.php
- Dihapus: -

### Database
- Migrasi: 2026_12_15_120001_create_invitations_table (rollback: ya).

### Aturan bisnis dan konfigurasi
- BR-14, BR-16 (user soft delete; restore menulis audit `restored`), BR-19, BR-20.
- Keamanan restore (BR-20): hanya backup dengan company_id yang sama dan versi skema (migrasi terakhir) yang sama; company_id tiap baris dipaksa ke perusahaan aktif; acuan ke user yang bukan milik perusahaan dikosongkan; setiap FK antar tabel diperiksa menunjuk baris perusahaan yang sama, bila tidak seluruh restore dibatalkan. Urutan tabel dibaca dari katalog FK PostgreSQL, sehingga tabel baru ikut tanpa perubahan kode.
- Backup tidak memuat user dan hak akses (tetap seperti saat restore) maupun log audit.
- Undangan tidak dikirim lewat surel (belum ada SMTP): tautan disalin Administrator.
- Izin baru: settings.backup.*; hanya Administrator yang memegangnya secara bawaan.
- Backup besar dibaca utuh ke memori saat restore (batas unggah 100 MB; sesuaikan memory_limit untuk perusahaan besar).

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run build

### Pengujian
- Uji otomatis ditulis pengguna. Dicek manual (di-rollback): backup lalu restore perusahaan 1 mengembalikan 78 baris dan jumlah debit yang sama, kolom reversed_by terpulihkan, backup perusahaan lain ditolak, acuan ke grup pelanggan perusahaan lain ditolak; pengguna dibuat, Administrator terakhir dan hapus diri sendiri dijaga; undangan: token tidak tersimpan mentah, sekali pakai, kedaluwarsa ditolak, akun dibuat di perusahaan dan peran yang benar; izin peran hanya menerima nama sah. Seluruh halaman Pengaturan, Laporan, Tutup Periode, dan Saldo Awal merespons 200 lewat kernel HTTP; tampilan di browser belum dicoba.

## [018] 2026-12-16 - P2 (bagian 1): multi sales, komisi, point pelanggan, laporan tambahan, pesanan jual/beli dan DP

### Perubahan
- Faktur penjualan boleh memiliki sampai 4 sales dengan persentase yang berjumlah 100% (BR-15).
- Point pelanggan (BR-10): perolehan = lantai(total / point_per_amount) bila mode grup bukan "tanpa"; penukaran poin menjadi potongan faktur (poin x point_value). Mode grup tidak dapat diubah setelah ada mutasi poin.
- Laporan baru: komisi sales, pembayaran kartu, penjualan per supplier, saldo poin pelanggan, analisa laba per item, neraca lajur.
- Pesanan jual dan pesanan beli dengan DP (BR-09): DP dijurnal saat dicatat; pesanan dijadikan faktur lewat tautan "Jadikan faktur" (`?order=ID`); DP mengurangi tagihan/hutang faktur. Membatalkan faktur membuka kembali pesanan; membatalkan pesanan membalik jurnal DP.

### Berkas
- Ditambah: app/Domain/Orders/{Models/*,Actions/SaveOrder.php,Http/OrderController.php}, app/Domain/Sales/Models/{SaleSalesperson,CustomerPoint}.php, app/Domain/Reports/Definitions/ExtraReports.php, resources/js/Pages/Orders/{Index,Form}.tsx, dua migrasi.
- Diubah: PostSale, PostPurchase, SaleController, PurchaseDocumentController, Sale, Purchase, CustomerGroup, ReportRegistry, JournalSources, DocumentTypes, PermissionRegistry, ProvisionAccounting, SalesMenu, PurchasingMenu, routes/web.php, Sales/Sales/Form.tsx, Purchasing/Purchases/Form.tsx.

### Database
- Migrasi: 2026_12_16_100001_create_sale_salespeople_and_point_ledger; 2026_12_16_110001_create_order_tables (sale_orders, purchase_orders, baris, DP; kolom order_id dan deposit_applied pada sales dan purchases). Rollback: ya.

### Aturan bisnis dan konfigurasi
- BR-09, BR-10, BR-15, BR-16, BR-20. Izin baru: sales.sale_order.*, purchasing.purchase_order.*, report.<slug>.view untuk 6 laporan baru. Nomor: SO dan PO.
- Jurnal DP: jual Dr Kas/Bank, Cr Uang Muka Pelanggan; beli Dr Uang Muka Supplier, Cr Kas/Bank. Saat faktur: akun uang muka dibalik dan sisa dibayar/dihutangkan. DP tidak boleh melebihi total pesanan maupun total faktur. Pesanan yang sudah menjadi faktur terkunci; pelanggan/supplier faktur harus sama dengan pesanan.
- [VERIFIKASI] penukaran poin mode "tukar barang" diperlakukan sebagai potongan; retur jual tidak membalik poin; komisi dikurangi seluruh retur pada faktur; penyesuaian neraca lajur = jurnal manual.
- PPN tetap tidak diimplementasikan.

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run build

### Pengujian
- Uji otomatis ditulis pengguna. Dicek manual (di-rollback): sales 60/40 diterima dan 50% ditolak; poin diperoleh, ditukar, ditolak bila kurang, dan pulih saat faktur dibatalkan; komisi dan laporan tambahan benar pada data sintetis; pesanan dengan DP: jurnal uang muka, DP melebihi total ditolak, pesanan ganda ditolak, pembatalan faktur membuka pesanan, jurnal seimbang; halaman pesanan dan form faktur dari pesanan menjawab 200. Laporan "pembayaran kartu" belum dicoba dengan data (belum ada Bank).

## [019] 2026-12-16 - P2 (bagian 2): gambar item, cetak barcode, import Excel, grafik dashboard

### Perubahan
- Gambar item: unggah/hapus di form item (JPG/PNG/WebP maks. 2 MB), tampil di daftar item dan pencarian item pada form transaksi.
- Cetak barcode: tombol "Barcode" per item membuka halaman label Code 128 (satu label per satuan berbarcode; tanpa barcode memakai kode item) siap cetak.
- Import Excel (.xlsx) untuk Barang & Jasa, Pelanggan, dan Supplier: templat diunduh dari aplikasi, validasi per baris, semua-atau-tidak-sama-sekali, maksimal 2000 baris.
- Dashboard: grafik garis penjualan/pembelian 30 hari, batang 5 item terlaris, kartu piutang/hutang beredar dan jumlah item di bawah stok minimum. Tiap blok hanya tampil bila pengguna berizin atas laporan sumbernya.

### Berkas
- Ditambah: app/Support/Barcode/Code128.php, app/Domain/Master/Actions/SetItemImage.php, app/Domain/Master/Import/MasterImport.php, app/Domain/Master/Http/Controllers/{ItemImageController,ItemBarcodeController,ImportController}.php, app/Domain/Reports/DashboardData.php, resources/views/items/barcodes.blade.php, resources/js/Pages/Master/Import.tsx.
- Diubah: ItemController, MasterEntities (tab Import Excel), HandleInertiaRequests (flash galat impor), routes/web.php, Master/Items/{Index,Form}.tsx, Components/ItemPicker.tsx, Pages/Dashboard.tsx.

### Database
- Tidak ada migrasi (kolom items.image_path sudah ada).

### Aturan bisnis dan konfigurasi
- BR-20: gambar disimpan di disk privat `item-images/{company_id}/` dengan nama acak dan hanya disajikan lewat rute terautentikasi yang memakai scope tenant (item perusahaan lain = 404). Jenis berkas diperiksa dari isi, bukan dari ekstensi.
- Penyimpangan dari spesifikasi: barcode dibuat dengan pembuat Code 128 sendiri (PHP, SVG) alih-alih JsBarcode agar tanpa paket tambahan.
- Import memakai izin `master.item|customer|supplier.create`; item memakai SaveItem (mode harga tunggal), jenis/merek/satuan/grup harus sudah ada di master dan tidak dibuat otomatis. Rakitan dan harga bertingkat tidak diimpor. Tidak ada izin baru.
- Dashboard: angka hutang/piutang memakai amount - paid - returned.

### Langkah menjalankan
- npm run build

### Pengujian
- Uji otomatis ditulis pengguna. Dicek manual: simbol Code 128 untuk 'A' dan '123456' sesuai perhitungan checksum; unggah gambar PNG, penyajian 200 image/png, item perusahaan lain 404, berkas berisi teks yang menyamar sebagai PNG ditolak, hapus gambar membersihkan berkas; halaman barcode menghasilkan jumlah label sesuai salinan; import item/pelanggan/supplier valid tersimpan, berkas bermasalah melaporkan semua galat per baris dan tidak menyimpan apa pun (di-rollback); halaman import, templat, dan dashboard menjawab 200. Grafik dashboard belum dicek dengan data transaksi (data uji kosong) dan belum dilihat di peramban.

## [020] 2026-12-17 - P3 dan penutup P2: multi serial, ESC/POS, laci uang, layar pelanggan, tema; pesanan bertahap; poin retur; import lanjutan

### Perubahan
- Multi serial: item bertanda "Lacak nomor serial" wajib menyebut serial satu per satu pada pembelian, penjualan, kasir, retur jual, dan retur beli. Serial punya status (di gudang, terjual, diretur ke supplier) dan riwayat peristiwa; pembatalan dokumen membalik peristiwa terakhir saja. Laporan baru "Nomor Serial Item".
- Cetak struk ESC/POS langsung dari browser (Web Serial atau WebUSB) atau unduh .bin; perintah buka laci uang; layar pelanggan (jendela kedua) di kasir; cetak otomatis setelah bayar (opsional).
- Tema: terang/gelap dan lima warna aksen, tersimpan per browser (Profil).
- Pesanan jual/beli dapat difakturkan bertahap (status Terbuka, Sebagian, Sudah difakturkan); DP dipakai berurutan.
- Retur jual membalik poin pelanggan sebanding nilai yang diretur.
- Import Excel: opsi membuat otomatis jenis, merek, satuan, dan grup; judul kolom alternatif dikenali; kolom opsional boleh tidak ada.

### Berkas
- Ditambah: app/Domain/Inventory/{SerialLedger.php,Models/ItemSerial.php,Models/ItemSerialEvent.php}, app/Domain/Orders/Actions/OrderFulfillment.php, app/Support/Escpos/{Escpos,ReceiptEscpos}.php, resources/js/{Components/SerialRow.tsx,lib/printer.ts,lib/theme.ts,Pages/Sales/Pos/Display.tsx,Pages/Profile/Partials/ThemeForm.tsx}, tiga migrasi.
- Diubah: ReceiveStock, ConsumeStockFifo, UnpostSource, PostPurchase, PostPurchaseReturn, PostSale, PostSaleReturn, SaleLines, SaveItem, ItemController, PosController, SaleController, SaleReturnController, PurchaseDocumentController, MasterImport, ImportController, ExtraReports, ReportRegistry, routes/web.php, resources/css/app.css, resources/views/app.blade.php, form beli/jual/retur/kasir/struk/item/import.

### Database
- 2026_12_17_100001_create_item_serials_tables (item_serials, item_serial_events); 2026_12_17_110001_add_return_to_point_ledger; 2026_12_17_120001_add_partial_order_fulfillment (qty_done, deposit_used, order_line_id, status partial). Rollback: ya.

### Aturan bisnis dan konfigurasi
- BR-06 tetap: serial tidak mengubah aturan stok. Jumlah satuan dasar harus bilangan bulat dan sama dengan jumlah serial; serial unik per item (tanpa membedakan huruf besar/kecil) di satu perusahaan; penjualan hanya memakai serial yang ada di gudang transaksi; retur jual hanya untuk serial dari penjualan asal; retur beli hanya serial yang ada di gudang.
- Pembatasan: item ber-serial ditolak pada stok awal, penyesuaian, opname, transfer, dan sebagai komponen rakitan (dokumen tersebut belum mendukung serial). Pelacakan serial tidak dapat diubah setelah item punya pergerakan stok. Serial tidak ada di import Excel.
- Retur beli: serial disimpan per item; dua baris item sama pada satu retur beli berbagi daftar serial saat diubah.
- Pesanan: faktur harus menyebut baris pesanan (order_line_id) agar jumlah terlacak; item dan satuan harus sama dengan baris pesanan; faktur yang menuntaskan pesanan ditolak bila DP masih tersisa. Faktur tanpa order_line_id dari pesanan tidak menuntaskannya. Pesanan yang sudah sebagian difakturkan tidak dapat diubah atau dibatalkan sebelum fakturnya dibatalkan.
- Poin: poin diperoleh dibalik kumulatif = lantai(poin x nilai diretur / total faktur), dibatasi saldo pelanggan; poin yang ditukar tidak dikembalikan [VERIFIKASI].
- ESC/POS: perintah standar (ESC @, ESC a, ESC E, GS !, GS V, ESC p pin 2) dengan teks ASCII; kecocokan dengan merek printer tertentu belum diuji. Web Serial/WebUSB hanya di Chrome/Edge pada HTTPS atau localhost; izin perangkat diberikan pengguna per browser. Layar pelanggan bekerja antar-jendela pada browser yang sama (BroadcastChannel), bukan antar-komputer.
- Tema gelap memakai inversi warna (filter CSS); aksen menimpa kelas indigo. Pilihan tersimpan di localStorage.
- Import iPos 3.x: tidak ada pembaca format asli; hanya judul kolom Excel umum yang dikenali [VERIFIKASI].
- Izin baru: report.item_serials.view (otomatis lewat katalog laporan). PPN tetap tidak diimplementasikan.

### Langkah menjalankan
- php artisan migrate
- php artisan app:sync-companies
- npm run build

### Pengujian
- Uji otomatis ditulis pengguna. Dicek manual (di-rollback): beli tanpa/ganda/duplikat serial ditolak; jual serial tidak ada atau sudah terjual ditolak; pembatalan pembelian saat serialnya terjual ditolak; retur jual dengan serial asing ditolak; retur jual/beli dan pembatalannya memulihkan status; stok awal item ber-serial ditolak; halaman ubah beli/jual/retur dan daftar serial menjawab 200; struk kasir memuat serial; byte ESC/POS diawali ESC @ dan berakhir pulsa laci; layar pelanggan dan buka laci menjawab 200; poin retur sebagian dan penuh serta pembatalannya; pesanan bertahap (jual dan beli): sisa melebihi ditolak, DP sisa pada faktur penuntas ditolak, pembatalan faktur membuka kembali sisa dan DP; import dengan judul alternatif dan master otomatis, termasuk pembatalan master saat ada baris salah. Belum diuji pada printer fisik, laci, atau layar kedua, dan tampilan React belum dilihat di peramban (hanya tsc dan build).
