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