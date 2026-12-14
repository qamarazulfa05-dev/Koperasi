# TASKS.md — Smart Koperasi System

> Dokumen: Daftar pekerjaan, urutan implementasi, dependensi, dan checklist pengujian
> Versi: 1.4 — 2026-12-04
> Status: **T-01 s.d. T-12 selesai**; backend REST API + frontend Vue 3 SPA terintegrasi; 101 test lulus (683 assertions); build produksi Vite berhasil; finalisasi deliverable selesai
> Stack: Laravel 13 + Sanctum 4 + MariaDB 10.4.32 (driver `mysql`) + Vue 3 + Vite 8 + Tailwind 4
> Perubahan v1.4: finalisasi proyek — README lengkap, `FINAL_REPORT.md`, sinkronisasi status akhir, dan verifikasi keamanan konfigurasi (2026-12-04).
> Perubahan v1.3: T-09/T-10 (frontend Vue SPA) selesai; audit integrasi frontend/backend dan pengujian diperbarui ke 101 test / 683 assertions (2026-12-03).
> Perubahan v1.2: status implementasi, path endpoint final (`/api/auth/*`, `/api/products/{id}/stock-movements`), dan bukti pengujian.
> Perubahan v1.1: tabel final `users`, `categories`, `products`, `sales`, `sale_items`, `stock_movements`; `TransactionService` → `SaleService`; endpoint `/api/transactions` → `/api/sales`; tambah skenario 5 item dengan barang ke-4 habis.

---

## 1. Prinsip Urutan Implementasi

1. **Dokumen dulu, kode kemudian** (fondasi + perancangan database selesai).
2. **Skema database sebelum model**, model sebelum service, service sebelum UI.
3. **Kategori sebelum products**, products sebelum sales/sale_items.
4. **`SaleService` paling kritis**: baca `ARCHITECTURE.md` Bagian 7–8 dan `RULES.md` Bagian 6–7 sebelum menulisnya.
5. Setiap tugas memiliki Definition of Done (DoD) dan turunan checklist pengujian di Bagian 5.
6. Tidak ada tugas yang dimulai sebelum dependensinya selesai.

---

## 2. Ringkasan Fase

| Fase | Nama | Tugas | Kunci | Status |
|---|---|---|---|---|
| 0 | Dokumentasi & setup | T-01, T-02 | Fondasi | Selesai |
| 1 | Skema database | T-03, T-04 | categories → products → sales → sale_items → stock_movements | Selesai |
| 2 | Model & master data | T-05, T-06, T-07 | Auth, kategori, barang, stok | Selesai |
| 3 | Inti sistem | T-08 | `SaleService` multi-item + lock + rollback (kritis) | Selesai |
| 4 | Antarmuka | T-09, T-10 | POS, riwayat sale, laporan | **Selesai (Vue 3 SPA; build produksi lolos)** |
| 5 | Verifikasi & finalisasi | T-11, T-12 | Testing konkurensi, sinkronisasi dokumen | **Selesai (101 test / 683 assertions)** |

---

## 3. Daftar Pekerjaan

### T-01 — Inisialisasi proyek Laravel & lingkungan
- **Deskripsi**: Buat project Laravel di root repository, siapkan `.env` MySQL XAMPP, buat database `koperasi`, konfigurasi `.gitignore`.
- **Output**: `composer.json`, `artisan`, `.env.example`, database `koperasi`.
- **Dependensi**: Tidak ada (dokumentasi selesai).
- **FR/NFR**: NFR-11, SEC-08.
- **DoD**: `php artisan --version` berjalan; koneksi DB berhasil; `.env` tidak ter-commit.
- **Catatan**: Repository awal kosong, tidak ada config lama yang ditimpa.

### T-02 — Autentikasi & peran dasar
- **Deskripsi**: Pasang Sanctum, migrasi `users` dengan kolom `role`, seed akun Admin & Kasir, middleware `EnsureRole`.
- **Output**: Migration `users`, Seeder, `EnsureRole`.
- **Dependensi**: T-01.
- **FR/NFR**: FR-17, SEC-01, SEC-02, SEC-03.
- **DoD**: Login mengembalikan token; Kasir ditolak `403` pada route admin.

### T-03 — Migrasi `categories` dan `products`
- **Deskripsi**: Buat migrasi `categories` lebih dulu, lalu `products` dengan `category_id` FK `RESTRICT`, `sku` UNIQUE, `price DECIMAL(12,2) CHECK >= 0`, `stock INT UNSIGNED CHECK >= 0`, `is_active`.
- **Output**: `xxxx_create_categories_table.php`, `xxxx_create_products_table.php`.
- **Dependensi**: T-01.
- **FR/NFR**: FR-01 s.d. FR-04, FR-18, FR-19, NFR-03.
- **DoD**: `php artisan migrate` sukses urut; kategori duplikat ditolak; stok negatif ditolak DB; menghapus kategori yang dipakai produk ditolak.

### T-04 — Migrasi `sales`, `sale_items`, `stock_movements`
- **Deskripsi**: Buat tiga migrasi sesuai `ARCHITECTURE.md` Bagian 5: `sales(invoice_no UNIQUE, kasir_id FK RESTRICT, total_amount DECIMAL, sold_at)`, `sale_items(sale_id FK CASCADE, product_id FK RESTRICT, snapshot, quantity CHECK > 0, UNIQUE(sale_id, product_id))`, `stock_movements(product_id FK RESTRICT, sale_id FK RESTRICT nullable, type, quantity_change, stock_after CHECK >= 0, note)`.
- **Output**: 3 file migrasi.
- **Dependensi**: T-02 (`users`), T-03 (`categories`, `products`).
- **FR/NFR**: FR-13, FR-14, NFR-03, NFR-07.
- **DoD**: Seluruh FK/UNIQUE/CHECK aktif; `migrate:rollback` bersih; tidak ada tabel `transactions`/`transaction_items`.

### T-05 — Model & relasi Eloquent
- **Deskripsi**: Buat `User`, `Category`, `Product`, `Sale`, `SaleItem`, `StockMovement` dengan relasi dan cast (`price`, `total_amount`, `unit_price_snapshot` → `decimal`; `is_active` → `boolean`).
- **Output**: `app/Models/*.php`.
- **Dependensi**: T-03, T-04.
- **FR/NFR**: FR-05, FR-14, FR-18.
- **DoD**: Relasi `category->products`, `sale->items`, `product->stockMovements` dapat diakses lewat test/tinker.

### T-06 — API kategori & CRUD barang
- **Deskripsi**: `CategoryController`, `StoreCategoryRequest`, `ProductController`, `StoreProductRequest`, `UpdateProductRequest`, resource, route `/api/categories` & `/api/products`, toggle active.
- **Output**: Endpoint GET/POST/PUT/PATCH/DELETE kategori; GET/POST/PUT/PATCH products.
- **Dependensi**: T-02, T-05.
- **FR/AC**: FR-01 s.d. FR-04, FR-18, FR-19, AC-01, AC-02, AC-10.
- **DoD**: SKU duplikat → `422`; nama kategori duplikat → `422`; hapus kategori terpakai → ditolak; Kasir → `403` untuk tulis.

### T-07 — Koreksi stok & riwayat stok
- **Deskripsi**: `StockService`, `AdjustStockRequest`, `StockController`, endpoint history & adjustment; setiap koreksi wajib mencatat `stock_movements` dengan `type='adjustment'`, `sale_id=NULL`, dan `note`.
- **Output**: `POST /api/products/{id}/stock-adjustment`, `GET /api/products/{id}/stock-movements` (path kanonik; `stock-history` tidak dipakai).
- **Dependensi**: T-05, T-06.
- **FR/AC/Rules**: FR-06, FR-13, ST-02, ST-03, ST-04, AC-09.
- **DoD**: Stok akhir tidak negatif; movement tercatat dalam satu transaksi DB; hanya Admin.

### T-08 — `SaleService`: penjualan multi-item (KRITIS)
- **Deskripsi**: Implementasi `StoreSaleRequest`, `SaleController`, `SaleService`, `InsufficientStockException`, `SaleResource`. Terapkan: validasi payload → `beginTransaction` → agregasi & urutkan `product_id` ascending → `SELECT ... FOR UPDATE` → cek ulang `is_active`/stok → hitung ulang subtotal & total → `INSERT sales` → `INSERT sale_items` (snapshot) → `UPDATE products` → `INSERT stock_movements` → `COMMIT`; rollback sekali pada exception.
- **Output**: `POST /api/sales`, `GET /api/sales`, `GET /api/sales/{id}`.
- **Dependensi**: T-04, T-05, T-06 (produk valid), T-07 (pola movement).
- **FR/AC/Rules**: FR-07 s.d. FR-12, FR-14, FR-15; AC-03 s.d. AC-08; `RULES.md` Bagian 6–7; `ARCHITECTURE.md` Bagian 7–8.
- **DoD**:
  - Total dihitung ulang backend, bukan dari payload.
  - Skenario 5 item dengan barang ke-4 stok 0 → `409`, **item 1–3 tidak berkurang**, tidak ada baris `sales`/`sale_items`/`stock_movements`.
  - Dua request paralel pada stok 1 → tepat satu sukses, satu `409`, stok akhir 0.
  - Lock diambil setelah `beginTransaction` dan sebelum cek stok; urutan ascending `product_id`.
  - Snapshot harga tetap tampil walau `products.price` diubah kemudian.
- **Catatan untuk AI**: Paling sensitif. Jangan memindahkan potongan penurunan stok ke Controller/Model.

### T-09 — Frontend kasir (POS) — **SELESAI**
- **Status**: Diimplementasikan sebagai SPA Vue 3 (`resources/js/`), terhubung ke kontrak API yang sama. Build produksi `npm run build` berhasil.
- **Deskripsi**: Login, daftar barang berkategori, keranjang multi-item, preview subtotal/total, checkout ke `POST /api/sales`, tampilkan `invoice_no`/total/kembalian.
- **Output**: `resources/views/app.blade.php` + `resources/js/app.js`, `router/`, `stores/`, `api/client.js`, `pages/LoginPage.vue`, `pages/PosPage.vue`, `utils/*`.
- **Dependensi**: T-06, T-08.
- **FR/AC**: FR-07 s.d. FR-10, FR-18, AC-03, AC-05, AC-06, AC-10.
- **DoD**: Transaksi multi-item selesai dari UI; saat `409` "Barang ke-4 habis", pesan jelas tampil dan keranjang **tidak dikosongkan** (RB-05). Idempotency key dipertahankan saat retry submit.

### T-10 — Frontend riwayat, laporan, dan stok — **SELESAI**
- **Status**: Diimplementasikan sebagai SPA Vue 3; halaman riwayat, laporan, katalog, kategori, dan inventaris terhubung ke API.
- **Deskripsi**: Riwayat `sales` + detail, laporan penjualan filter tanggal, laporan mutasi stok filter tanggal/produk, halaman stok & riwayat perubahan untuk Admin.
- **Output**: `pages/TransactionsPage.vue`, `pages/ReportsPage.vue`, `pages/DashboardPage.vue`, `pages/ProductsPage.vue`, `pages/CategoriesPage.vue`, `pages/InventoryPage.vue`; endpoint `GET /api/reports/sales` dan `GET /api/reports/stock-movements`.
- **Dependensi**: T-07, T-08.
- **FR/AC**: FR-05, FR-06, FR-14 s.d. FR-16, AC-09, AC-11, AC-12.
- **DoD**: Laporan hanya memuat sale ter-commit; omzet = Σ `sales.total_amount`.

### T-11 — Pengujian otomatis & konkurensi
- **Deskripsi**: Unit test `SaleService`, feature test API, test rollback 5 item, test konkurensi paralel, test constraint & FK database.
- **Output**: `tests/Unit/*`, `tests/Feature/*`.
- **Dependensi**: T-08, T-09, T-10.
- **FR/AC**: AC-01 s.d. AC-13, NFR-01 s.d. NFR-04.
- **DoD (tercapai)**: `php artisan test --compact` → **101 passed / 683 assertions**; uji konkurensi nyata dua proses (`201,409`, stok akhir 0); idempotency paralel → 1 sale; real HTTP CRUD → checkout → laporan → logout lulus; `migrate:fresh --seed` dan rollback sukses. Build frontend `npm run build` lulus. Checklist UI pada Bagian 5 terpenuhi.

### T-12 — Finalisasi dokumentasi & handover
- **Deskripsi**: Sinkronkan keempat dokumen dengan implementasi akhir, catat keputusan teknis baru, pastikan tidak ada config existing yang dihapus tanpa alasan.
- **Output**: Update `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, `TASKS.md`, dan `AUDIT_REPORT.md`.
- **Dependensi**: T-11.
- **DoD**: ID traceable; nama tabel seragam; ERD Mermaid sesuai migrasi; tidak ada fitur di luar ruang lingkup.

---

## 4. Peta Dependensi

```
T-01 (setup)
 ├── T-02 (auth & role)
 │    ├── T-04 (migrasi sales/sale_items/stock_movements) ─┐
 │    └── T-06 (kategori & barang)                        │
 ├── T-03 (migrasi categories + products) ────────────────┤
 │                                                        ├── T-05 (model 6 entitas)
 │                                                        │     ├── T-07 (stok)
 │                                                        │     └── T-08 (SaleService) ◄── KRITIS
 │                                                        │            ├── T-09 (POS UI)
 │                                                        │            └── T-10 (riwayat & laporan)
 │                                                        └── T-06 ─────────┘
 └── T-02 ──► T-06

T-09 + T-10 ──► T-11 (testing) ──► T-12 (dokumentasi final)
```

**Jalur kritis:** `T-01 → T-02 → T-03/T-04 → T-05 → T-06/T-07 → T-08 → T-09/T-10 → T-11 → T-12`.

---

## 5. Checklist Pengujian

### 5.1 Autentikasi & Hak Akses
- [x] Login benar → token; login salah → `401` (`AuthApiTest`).
- [x] Kasir POST `/api/products` → `403`; Kasir GET `/api/categories` → diizinkan (`ProductApiTest`, `CategoryApiTest`).
- [x] Kasir `/api/reports/sales` → `403` (`AuthApiTest`, `ReportApiTest`).
- [x] Token invalid/cabut → `401` (`AuthApiTest::test_logout_revokes_the_current_token`).
- [x] Password tersimpan hash (SEC-03).

### 5.2 Kategori, Barang & Stok
- [x] Tambah kategori valid → `201`; nama duplikat → `422` (`CategoryApiTest`).
- [x] Hapus kategori yang masih dipakai `products` → ditolak (service + FK RESTRICT).
- [x] Tambah produk dengan `category_id` valid → `201`; tanpa/invalid kategori → `422` (`ProductApiTest`).
- [x] SKU duplikat → `422` (AC-02).
- [x] Harga negatif → `422` **dan** ditolak `CHECK`; harga tersimpan sebagai `DECIMAL(12,2)`.
- [x] Stok negatif → `422` **dan** ditolak `CHECK`; tipe stok `INT UNSIGNED`.
- [x] Nonaktifkan barang → tidak bisa dipilih di POS (ST-07): POS hanya memuat/menampilkan barang aktif, dan backend `SaleService` tetap menolak barang nonaktif.
- [x] Koreksi stok Admin → `stock_movements` bertipe `adjustment`, `sale_id=NULL`, `note` terisi (`StockApiTest`).
- [x] Riwayat stok menampilkan `stock_after`, waktu, dan referensi transaksi (NFR-07; `StockEndpointAuditTest`).

### 5.3 Transaksi Multi-Item — Skenario 5 item, barang ke-4 habis (PALING PENTING)
- [x] Kirim 5 item; stok awal A=10,B=5,C=7,**D=0**,E=4 dengan qty 2,1,3,2,1 (`SaleApiTest`).
- [x] FormRequest menerima struktur item; `quantity > 0`; `product_id` valid.
- [x] `DB::transaction()` boundary aktif; lock `lockForUpdate()` diambil setelah transaksi dimulai dan sebelum cek stok (`SaleService::create()`).
- [x] `product_id` diurutkan ascending sebelum `SELECT ... FOR UPDATE`.
- [x] Sistem mengecek **seluruh** item, menemukan Barang D stok 0, lalu melempar exception.
- [x] Respons `409` menyebut Barang D dan stok tersedia (AC-06, TR-11).
- [x] Stok A,B,C,E **tetap** (tidak berkurang) dan D tetap 0 (AC-07).
- [x] **Tidak ada** baris `sales`, `sale_items`, atau `stock_movements` baru (RB-08).
- [x] Rollback otomatis oleh boundary transaksi; tidak ada partial commit.
- [x] Frontend POS menampilkan error toast dan **tidak mengosongkan keranjang** pada gagal (`PosPage.vue` catch tidak clear cart; refresh stok).
- [x] Transaksi 5 item semua cukup → `201`, `sales` 1 baris, `sale_items` 5 baris, `stock_movements` 5 baris, stok berkurang sesuai qty.
- [x] `total_amount` dihitung backend dari DB; snapshot harga tetap valid.
- [x] Idempotency key mencegah double submit/duplikat transaksi (`SaleApiTest`, `SaleConcurrencyTest`).
- [x] Kesalahan simpan detail transaksi memicu rollback penuh (`SaleIntegrationTest`).
- [x] Qty melebihi stok ditolak tanpa write (`SaleApiTest`).

### 5.4 Locking, Konsistensi & Konkurensi
- [x] Lock adalah row-level `FOR UPDATE` (`lockForUpdate()`), bukan `LOCK TABLES` dan bukan flag aplikasi.
- [x] Lock dilepas hanya oleh `COMMIT` atau `ROLLBACK`.
- [x] Tidak ada panggilan eksternal di dalam boundary transaksi.
- [x] Dua kasir request paralel pada stok 1 → tepat satu `201`, satu `409`, stok akhir 0 (AC-08). **Concurrency test nyata**: dua proses PHP terpisah menembak `artisan serve` dengan barrier waktu (`SaleConcurrencyTest`).
- [x] Idempotency paralel: dua proses dengan key sama menghasilkan 1 sale saja.
- [x] Lock selalu diambil dalam urutan ASC `product_id`, sehingga dua transaksi dengan kombinasi item berbeda memakai urutan lock yang sama dan tidak saling mengunci (diverifikasi lewat implementasi `SaleService`; tidak ada test paralel khusus untuk kombinasi berbeda).
- [x] Transient deadlock/lock timeout ditangani retry terbatas; tidak ada data parsial karena `DB::transaction()`.

### 5.5 Riwayat & Laporan
- [x] `GET /api/sales` menampilkan `invoice_no`, `sold_at`, kasir, total (AC-11).
- [x] `GET /api/sales/{id}` menampilkan 5 item dengan snapshot harga & subtotal.
- [x] Laporan filter tanggal: omzet = Σ `sales.total_amount` (AC-12, `ReportApiTest`).
- [x] Laporan periode default bulan berjalan (UC-08; `ReportsPage.vue` memakai `monthStartDate()`).
- [x] Sale gagal/rollback tidak muncul di riwayat maupun laporan.
- [x] Ringkasan per produk sesuai quantity terjual (`top-products`).
- [x] Laporan mutasi stok dapat difilter tanggal dan produk (FR-23; `ReportsPage.vue` + API).

### 5.6 Validasi, Error & Keamanan
- [x] `items` kosong → `422`; `quantity=0`/negatif → `422`.
- [x] `product_id` tidak ada → `422` (`exists:products,id`).
- [x] Format respons sukses/gagal konsisten (NFR-09).
- [x] Error 500 tidak membocorkan stack trace (SEC-07, handler API).
- [x] Query memakai binding, bukan konkatenasi string (SEC-06).
- [x] `.env` tidak ter-commit (SEC-08; repo bukan git, file tetap lokal).

### 5.7 Dokumentasi & Desain
- [x] Keempat dokumen ada di root repository dan sudah disinkronkan.
- [x] `ARCHITECTURE.md` memuat ERD Mermaid dengan 6 entitas dan relasinya.
- [x] `ARCHITECTURE.md` memuat diagram alur transaksi (Mermaid) beserta jalur `ROLLBACK`.
- [x] Strategi locking & rollback terdokumentasi (Bagian 8).
- [x] Nama tabel di semua dokumen seragam: `sales`/`sale_items`, bukan `transactions`/`transaction_items`.
- [x] Kode aplikasi dibuat **setelah** tahap perancangan, sesuai urutan T-01 → T-08.
- [x] Semua ID (`FR`, `AC`, `UC`, `BR`, `ST`, `TR`, `ACID`, `RB`, `T`) traceable.
- [x] Tidak ada fitur di luar `REQUIREMENTS.md` Bagian 5.2 + kategori yang diminta.

### 5.8 Ringkasan Hasil Pengujian (2026-12-03, finalisasi 2026-12-04)
- `php artisan test --compact`: **101 tests, 683 assertions, semua lulus**.
- `php artisan test --compact tests\Feature\SaleApiTest.php tests\Feature\SaleIntegrationTest.php`: 12 tests, lulus.
- `php artisan test --compact tests\Feature\SaleConcurrencyTest.php`: 4 tests, lulus.
- `php artisan test --compact tests\Feature\SaleEndpointAuditTest.php`: 9 tests, 74 assertions, lulus (termasuk pesan batas 20 item).
- Gabungan suite penjualan + integrasi + konkurensi: 16 tests, 144 assertions, lulus.
- Concurrency test nyata: dua proses PHP terpisah + `artisan serve` + barrier waktu; stok terakhir → `[201,409]`; idempotency paralel → 1 sale.
- Real HTTP integration: login → CRUD kategori/barang → koreksi stok → checkout → detail/riwayat → laporan → logout/401, lulus tanpa mock.
- Rollback test: skenario Barang D habis dan simulated detail-save failure → 0 sales/sale_items/stock_movements, stok utuh.
- Frontend: `npm run build` (Vite 8.4.0) berhasil, 102 modul ditransformasi, manifest produksi dibuat.
- Audit frontend: `public/hot` stale dihapus (produksi memakai manifest build; jangan commit/deploy `public/hot`), toast business error menampilkan `message`, POS membandingkan bayar dalam integer cents, qty input disinkronkan, laporan periode default bulan berjalan + filter produk mutasi stok, dan validasi sesi saat hard reload ditambahkan.
- `vendor/bin/pint --format agent`: dijalankan pada file PHP yang diubah (opsi `--dirty` tidak tersedia karena repo bukan Git).
- Finalisasi deliverable: `README.md` lengkap, `FINAL_REPORT.md`, dan pengecekan `.env` di-ignore / tidak ada secret di dokumen.

---

## 6. Catatan untuk AI Tahap Berikutnya

1. T-01 s.d. T-12 sudah selesai. Backend API dan frontend Vue 3 SPA final dan teruji; jangan mengubah kontrak tanpa memperbarui dokumen.
2. Sebelum mengubah `SaleService`, baca `ARCHITECTURE.md` Bagian 7–8 dan `RULES.md` Bagian 6–7.
3. Gunakan endpoint final `/api/auth/*` dan `/api/products/{id}/stock-movements`.
4. Gunakan `invoice_no`, `sold_at`, `total_amount`, `sale_id`, `sale_items` — jangan nama lama.
5. Jika menemukan kebutuhan baru, tambahkan ke dokumen terlebih dahulu, baru ke kode.
6. Prioritaskan konsistensi stok di atas kemudahan/kecepatan.
7. Setelah perubahan PHP, jalankan `vendor/bin/pint --format agent` (opsi `--dirty` tidak tersedia karena repo bukan Git); setelah perubahan frontend, jalankan `npm run build`; lalu `php artisan test --compact`.
8. Untuk ringkasan final, rujuk `FINAL_REPORT.md`; untuk instruksi instalasi/operasional, rujuk `README.md`.
