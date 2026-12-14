# Smart Koperasi System

Aplikasi kasir dan inventaris koperasi berbasis **Laravel REST API + Vue 3 SPA**. Sistem ini menangani autentikasi peran, master data kategori/barang, koreksi stok dengan audit trail, transaksi penjualan multi-item, riwayat transaksi, dan laporan admin.

## Tujuan Sistem

- Menyediakan pencatatan transaksi kasir yang **akurat, aman, dan konsisten**.
- Menjamin stok tidak pernah negatif, bahkan pada kondisi konkuren.
- Menyediakan audit trail stok dan riwayat penjualan yang dapat dipertanggungjawabkan.
- Menjadi dasar Final Project yang memenuhi requirement, arsitektur, aturan, task, dan pengujian.

## Teknologi yang Digunakan

| Layer | Teknologi | Versi/Detail |
|---|---|---|
| Backend | PHP, Laravel, Sanctum | PHP 8.5.5, Laravel 13.44.1, Sanctum 4.5.0 |
| Database | MySQL/MariaDB (driver `mysql`) | MariaDB 10.4.32 / MySQL-compatible |
| Frontend | Vue 3, Vue Router, Pinia, Axios | Vue 3.5.46, Vite 8.4.0 |
| Styling | Tailwind CSS | Tailwind 4 |
| Testing | PHPUnit | PHPUnit 12.5.45 |
| Formatter | Laravel Pint | Pint 1.32.3 |

## Persyaratan Instalasi

- PHP >= 8.3 (proyek ini diverifikasi pada PHP 8.5.5)
- Composer
- Node.js + npm
- MySQL/MariaDB
- Ekstensi PHP umum Laravel: `pdo_mysql`, `mbstring`, `openssl`, `json`, `ctype`, `tokenizer`, `xml`

## Instalasi Cepat

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Konfigurasikan database di `.env` (lihat bagian [Konfigurasi Database](#konfigurasi-database)), lalu:

```powershell
php artisan migrate --seed
npm install
npm run build
```

Atau gunakan script setup Composer:

```powershell
composer run setup
```

> `composer run setup` menjalankan install, copy `.env` jika belum ada, key generate, migrate, npm install, dan build.

## Konfigurasi Database

Salin `.env.example` menjadi `.env`, lalu sesuaikan:

```env
APP_NAME="Smart Koperasi"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000
APP_TIMEZONE=Asia/Jakarta

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=koperasi
DB_USERNAME=root
DB_PASSWORD=
```

Buat database aplikasi:

```sql
CREATE DATABASE koperasi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Untuk pengujian otomatis, buat database terpisah:

```sql
CREATE DATABASE koperasi_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Pengujian PHPUnit memakai konfigurasi di `phpunit.xml` (`DB_DATABASE=koperasi_test`).

## Cara Menjalankan Backend

Jalankan server Laravel:

```powershell
php artisan serve
```

Backend API tersedia di `http://127.0.0.1:8000/api`.

Untuk mode pengembangan Laravel (jika tersedia di environment Anda):

```powershell
php artisan dev
```

## Cara Menjalankan Frontend

Frontend Vue SPA sudah terintegrasi dengan Laravel Vite.

### Mode produksi/build

```powershell
npm run build
php artisan serve
```

Buka `http://127.0.0.1:8000`.

### Mode development (hot reload)

```powershell
npm run dev
php artisan serve
```

Buka aplikasi lewat URL Laravel (`http://127.0.0.1:8000`). Pastikan `public/hot` hanya ada saat Vite dev server aktif; jangan commit/deploy `public/hot`.

## Akun Demo

Seeder membuat akun demo berikut:

| Role | Email | Password |
|---|---|---|
| Admin | `admin@koperasi.test` | `password` |
| Kasir | `kasir@koperasi.test` | `password` |

Jalankan seeder:

```powershell
php artisan db:seed
```

Atau reset total:

```powershell
php artisan migrate:fresh --seed
```

## Endpoint API

Semua endpoint berada di prefix `/api`. Endpoint terlindungi membutuhkan header:

```http
Authorization: Bearer <token>
Accept: application/json
```

### Auth

| Method | Endpoint | Akses | Deskripsi |
|---|---|---|---|
| POST | `/api/auth/login` | Publik (rate limited) | Login dan dapatkan token Sanctum |
| POST | `/api/auth/logout` | Auth | Logout dan cabut token aktif |
| GET | `/api/auth/me` | Auth | Data user yang sedang login |

### Kategori

| Method | Endpoint | Akses | Deskripsi |
|---|---|---|---|
| GET | `/api/categories` | Auth | Daftar kategori |
| GET | `/api/categories/{category}` | Auth | Detail kategori |
| POST | `/api/categories` | Admin | Tambah kategori |
| PUT/PATCH | `/api/categories/{category}` | Admin | Ubah kategori |
| DELETE | `/api/categories/{category}` | Admin | Hapus kategori (ditolak jika terpakai) |

### Produk

| Method | Endpoint | Akses | Deskripsi |
|---|---|---|---|
| GET | `/api/products` | Auth | Daftar produk, filter `search`, `category_id`, `is_active` |
| GET | `/api/products/{product}` | Auth | Detail produk |
| POST | `/api/products` | Admin | Tambah produk |
| PUT/PATCH | `/api/products/{product}` | Admin | Ubah produk; `stock` dilarang, gunakan adjustment |
| DELETE | `/api/products/{product}` | Admin | Hapus/deactivate jika punya riwayat |
| PATCH | `/api/products/{product}/toggle-active` | Admin | Aktif/nonaktifkan produk |

### Stok

| Method | Endpoint | Akses | Deskripsi |
|---|---|---|---|
| GET | `/api/products/{product}/stock-movements` | Auth | Riwayat mutasi stok produk |
| POST | `/api/products/{product}/stock-adjustment` | Admin | Koreksi stok (`quantity_change`, `note`) |

### Penjualan

| Method | Endpoint | Akses | Deskripsi |
|---|---|---|---|
| POST | `/api/sales` | Kasir/Admin | Buat transaksi; mendukung `idempotency_key`/`X-Idempotency-Key` |
| GET | `/api/sales` | Auth | Riwayat penjualan, filter `from`, `to` |
| GET | `/api/sales/{sale}` | Auth | Detail penjualan |

### Laporan (Admin)

| Method | Endpoint | Akses | Deskripsi |
|---|---|---|---|
| GET | `/api/reports/sales` | Admin | Laporan penjualan periode |
| GET | `/api/reports/sales/daily` | Admin | Laporan harian (`date`, default hari ini) |
| GET | `/api/reports/top-products` | Admin | Barang terlaris (`limit`, `from`, `to`) |
| GET | `/api/reports/stock-movements` | Admin | Mutasi stok agregat (`from`, `to`, `product_id`) |

## Cara Menjalankan Testing

Pastikan database `koperasi_test` tersedia dan kredensial sesuai `phpunit.xml`.

```powershell
php artisan test --compact
```

Test spesifik:

```powershell
php artisan test --compact tests/Feature/SaleApiTest.php
php artisan test --compact tests/Feature/SaleIntegrationTest.php
php artisan test --compact tests/Feature/SaleConcurrencyTest.php
php artisan test --compact tests/Feature/SaleEndpointAuditTest.php
```

Format PHP setelah perubahan:

```powershell
vendor/bin/pint --format agent
```

Build frontend:

```powershell
npm run build
```

## Bukti Pengujian dan Audit

- `AUDIT_REPORT.md` — hasil audit PASS/FAIL, defect, evidence, dan batasan.
- `FINAL_REPORT.md` — ringkasan finalisasi proyek, skenario uji, bukti rollback, kendala, dan cara menjalankan.
- `TASKS.md` — status task T-01 s.d. T-12 dan bukti pengujian.
- `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md` — sumber kebutuhan, desain, dan aturan.

## Catatan Keamanan/Operasional

- Jangan commit `.env` atau kredensial rahasia. `.env` sudah ada di `.gitignore`.
- Gunakan `.env.example` sebagai template tanpa secret.
- `public/hot` tidak boleh di-commit/deploy; file ini hanya untuk Vite dev server lokal.
- Frontend tidak mengirim harga/total authoritative; backend menghitung total, validasi stok, pembayaran, dan change.
- Transaksi penjualan multi-item memakai DB transaction, `SELECT ... FOR UPDATE`, urutan lock `product_id ASC`, dan idempotency key.

## Struktur Dokumentasi

- `README.md` — panduan instalasi, menjalankan, endpoint, akun demo, testing.
- `REQUIREMENTS.md` — kebutuhan fungsional/non-fungsional dan acceptance criteria.
- `ARCHITECTURE.md` — desain sistem, ERD, flow, endpoint, strategi ACID/concurrency.
- `RULES.md` — aturan bisnis, validasi, ACID, testing, dan batasan AI.
- `TASKS.md` — rencana eksekusi dan status implementasi/pengujian.
- `AUDIT_REPORT.md` — audit teknis PASS/FAIL.
- `FINAL_REPORT.md` — laporan finalisasi proyek.

