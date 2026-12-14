# ARCHITECTURE.md — Smart Koperasi System

> Dokumen: Rancangan arsitektur, database, dan alur data
> Versi: 1.5 — 2026-12-04
> Status: **Backend REST API dan frontend Vue 3 SPA selesai diimplementasikan, diuji, dan difinalisasi** (101 test / 683 assertions)
> Stack disetujui pengguna: **Laravel + MySQL + JavaScript**; database aktual: **MariaDB 10.4.32** via XAMPP (driver `mysql`); frontend aktual: **Vue 3 + Vite 8 + Tailwind 4**
> Perubahan v1.5: finalisasi deliverable — `README.md` lengkap, `FINAL_REPORT.md`, dan audit akhir terhadap acceptance criteria (2026-12-04).
> Perubahan v1.4: frontend Vue 3 SPA (T-09/T-10), struktur aktual `resources/js`, build produksi, audit integrasi, dan hasil pengujian 2026-12-03.
> Perubahan v1.3: endpoint final (`/api/auth/*`), path kanonik riwayat stok `/api/products/{id}/stock-movements`, aturan `stock_status`, serta status implementasi dan hasil pengujian.
> Perubahan v1.2: menambah `paid_amount` & `change_amount` pada `sales` (kembalian), endpoint mutasi stok, dan endpoint laporan harian/top products.
> Perubahan v1.1: menambah `categories`, mengganti nama `transactions`/`transaction_items` menjadi **`sales`/`sale_items`**, menambah ERD Mermaid, diagram alur transaksi, serta strategi locking & rollback.

---

## 1. Keputusan Teknis dan Kondisi Awal

| Aspek | Keputusan | Alasan |
|---|---|---|
| Repository awal | Kosong (0 file, tanpa `.git`) | Tidak ada konfigurasi lama yang dilanggar |
| Backend | Laravel (PHP) | MVC + Eloquent + transaksi database + validasi bawaan |
| Database | MariaDB 10.4.32 (via XAMPP, driver Laravel `mysql`) | Relasional, `CHECK` aktif sejak MariaDB 10.2, mendukung `SELECT ... FOR UPDATE` |
| Frontend | Blade shell + Vue 3 SPA + Vite 8 + Tailwind 4 | SPA terhubung ke REST API; build produksi menghasilkan manifest Vite |
| API | REST JSON, prefix `/api` | Frontend dan backend dipisahkan oleh kontrak API |
| Autentikasi | Laravel Sanctum 4 (terpasang) | Token Bearer untuk API; login/logout/me di `/api/auth/*` |
| Nama tabel final | `users`, `categories`, `products`, `sales`, `sale_items`, `stock_movements` | Sesuai permintaan tahap perancangan ini |
| File konfigurasi existing | **Tidak ada** saat perancangan; `.env` dibuat saat implementasi | Tidak ada konfigurasi lama yang ditimpa |

> **Catatan database:** XAMPP memakai MariaDB 10.4.32, bukan MySQL 8.0. MariaDB menegakkan `CHECK` sejak 10.2.1 dan migrasi terverifikasi memiliki `products_price_nonnegative`, `products_stock_nonnegative`, dll. Koneksi Laravel memakai driver `mysql` dengan `strict => true`, sehingga nilai negatif ditolak pada level aplikasi **dan** database.

---

## 2. Arsitektur 3-Tier

```
┌──────────────────────────────────────────────────────────────────────┐
│ TIER 1 — PRESENTATION (Frontend)                                    │
│ Browser: Vue 3 SPA di-mount dari Blade shell                        │
│ • Login, kategori, barang, POS, riwayat sale, laporan, riwayat stok │
│ • Cart kasir multi-item, preview subtotal/total (UI preview saja)   │
│ • Memanggil API via Axios dengan token Bearer                       │
└───────────────────────────┬──────────────────────────────────────────┘
                            │ HTTP/JSON (REST API)
┌───────────────────────────▼──────────────────────────────────────────┐
│ TIER 2 — APPLICATION (Backend Laravel)                              │
│ Route → Middleware → Controller → FormRequest → Service → Model     │
│ • Validasi, otorisasi peran, logika bisnis                          │
│ • SaleService: boundary transaksi DB + lock stok + rollback         │
│ • Response JSON seragam                                             │
└───────────────────────────┬──────────────────────────────────────────┘
                            │ SQL (PDO/Eloquent)
┌───────────────────────────▼──────────────────────────────────────────┐
│ TIER 3 — DATA (MySQL)                                               │
│ users, categories, products, sales, sale_items, stock_movements     │
│ • PK/FK, UNIQUE(sku), UNIQUE(invoice_no), CHECK(stock >= 0)         │
│ • Baris products dikunci saat transaksi multi-item                  │
└──────────────────────────────────────────────────────────────────────┘
```

### Aturan komunikasi tier
- Browser **dilarang** mengakses MySQL langsung.
- Semua perhitungan final (subtotal, total, stok akhir) dilakukan di Tier 2.
- Tier 1 hanya menampilkan data yang sudah di-`commit` Tier 2.
- Tidak ada logika bisnis stok di browser; keranjang hanya berupa *draft* UI.

---

## 3. Struktur Frontend (Aktual — Vue 3 SPA)

Frontend diimplementasikan sebagai SPA Vue 3 yang di-mount dari `resources/views/app.blade.php`. Routing memakai `vue-router`, state sesi memakai Pinia, dan seluruh data diambil dari REST API.

```
resources/
├── views/
│   └── app.blade.php                  # Shell: @vite, meta, #app
├── css/
│   └── app.css                        # Entry Tailwind 4
└── js/
    ├── app.js                         # Mount Vue + Pinia + Router
    ├── App.vue
    ├── api/
    │   └── client.js                  # Axios: /api, Bearer token, 401 redirect, pesan error
    ├── router/
    │   └── index.js                   # Guard auth + role
    ├── stores/
    │   ├── auth.js                    # Token/user, login/logout/fetchMe
    │   └── toast.js
    ├── layouts/
    │   └── AppLayout.vue              # Navigasi + menu sesuai peran
    ├── pages/
    │   ├── LoginPage.vue
    │   ├── DashboardPage.vue
    │   ├── CategoriesPage.vue          # CRUD kategori (Admin)
    │   ├── ProductsPage.vue            # CRUD barang (Admin)
    │   ├── InventoryPage.vue           # Koreksi & riwayat stok (Admin)
    │   ├── PosPage.vue                 # Katalog, cart, checkout, struk
    │   ├── TransactionsPage.vue        # Riwayat + detail sale
    │   └── ReportsPage.vue             # Laporan harian/periode/top/mutasi
    ├── components/                     # Modal, toast, badge, empty state, dll.
    └── utils/
        └── format.js                   # Rupiah, tanggal, label status
```

| Modul | Tanggung jawab | Tidak boleh |
|---|---|---|
| `api/client.js` | Menyisipkan Bearer token, parse JSON, redirect `401`, mengekstrak pesan `422` | Menyimpan logika bisnis stok |
| `PosPage.vue` | Menyimpan draft cart, preview subtotal/total, mengirim `product_id`/`quantity`/`paid_amount` | Mengubah stok lokal sebagai kebenaran; mengosongkan cart saat gagal |
| `stores/auth.js` + `router/index.js` | Menyimpan sesi dan menjaga route berdasarkan peran | Menjadi satu-satunya penentu otorisasi; server tetap memeriksa |
| `CategoriesPage.vue` / `ProductsPage.vue` / `InventoryPage.vue` / `ReportsPage.vue` | CRUD dan laporan via API admin | Mengakses DB atau menulis SQL |
| `api/client.js` + `stores/toast.js` | Menampilkan pesan `409`/`422` dengan jelas | Menyembunyikan kegagalan rollback |

---

## 4. Struktur Backend MVC REST API (Laravel)

```
app/
├── Enums/
│   ├── UserRole.php                   # Admin | Kasir
│   └── StockMovementType.php          # Sale | Adjustment
├── Exceptions/
│   ├── ApiException.php               # Base render JSON
│   ├── AuthenticationFailedException.php
│   ├── InsufficientStockException.php # → 409 Conflict
│   ├── InsufficientPaymentException.php
│   ├── InvalidStockAdjustmentException.php
│   ├── ProductUnavailableException.php
│   └── ResourceInUseException.php
├── Http/
│   ├── Controllers/Api/
│   │   ├── AuthController.php
│   │   ├── CategoryController.php
│   │   ├── ProductController.php
│   │   ├── SaleController.php
│   │   ├── StockController.php
│   │   └── ReportController.php
│   ├── Middleware/EnsureRole.php      # admin | kasir
│   ├── Requests/                      # Auth/, Category/, Product/, Stock/, Sale/, Report/
│   ├── Resources/                     # User, Category, Product, Sale, SaleItem, StockMovement
│   └── Traits/ApiResponseTrait.php    # success() / error()
├── Models/
│   ├── User.php
│   ├── Category.php
│   ├── Product.php                    # aksesor stock_status
│   ├── Sale.php
│   ├── SaleItem.php
│   └── StockMovement.php
└── Services/
    ├── AuthService.php
    ├── CategoryService.php
    ├── ProductService.php
    ├── StockService.php               # Koreksi stok + movement, lockForUpdate
    ├── SaleService.php                # Atomic sale + lock + rollback (PALING KRITIS)
    └── ReportService.php
bootstrap/app.php                      # API routing, role alias, throttle, JSON exceptions
routes/api.php
database/migrations/                   # users+role, categories, products, sales, sale_items, stock_movements
database/seeders/                      # RoleUserSeeder, CatalogSeeder
tests/Feature/                         # Auth, Category, Product, Stock, Sale, Report API tests
```

### Pembagian lapisan

| Lapisan | Isi | Aturan |
|---|---|---|
| Route | Endpoint + middleware | Semua endpoint di `/api` |
| Middleware | Auth Sanctum + role | Admin-only / kasir-only dicek di server |
| Controller | Terima request, panggil service, bentuk respons | Tidak berisi query bisnis kompleks |
| FormRequest | Validasi struktur payload | `items.min:1`, `quantity > 0`, `price >= 0` |
| Service | Logika bisnis & transaction boundary | `beginTransaction` / `commit` / `rollBack` hanya di sini |
| Model | Eloquent + relasi + cast | Tidak berisi logika transaksi multi-item |
| Resource | Bentuk JSON konsisten | Menyembunyikan field sensitif |

### Daftar endpoint REST final (terimplementasi)

Semua endpoint kecuali login memakai `Authorization: Bearer <token>`. Roles: `admin` (A-01), `kasir` (A-02).

| Method | Path | Fungsi | Akses | FR |
|---|---|---|---|---|
| POST | `/api/auth/login` | Login & token | Publik (throttle 5/menit) | FR-17 |
| POST | `/api/auth/logout` | Cabut token aktif | Admin, Kasir | FR-17 |
| GET | `/api/auth/me` | Data pengguna login | Admin, Kasir | FR-17 |
| GET | `/api/categories` | Daftar kategori | Admin, Kasir | FR-18 |
| GET | `/api/categories/{id}` | Detail kategori | Admin, Kasir | FR-18 |
| POST | `/api/categories` | Tambah kategori | Admin | FR-18 |
| PUT/PATCH | `/api/categories/{id}` | Ubah kategori | Admin | FR-18 |
| DELETE | `/api/categories/{id}` | Hapus kategori jika tidak dipakai | Admin | FR-19 |
| GET | `/api/products?search=&category_id=&is_active=` | Daftar barang + `stock_status` | Admin, Kasir | FR-01, FR-05 |
| GET | `/api/products/{id}` | Detail barang | Admin, Kasir | FR-01 |
| POST | `/api/products` | Tambah barang | Admin | FR-02 |
| PUT/PATCH | `/api/products/{id}` | Ubah barang | Admin | FR-03 |
| DELETE | `/api/products/{id}` | Hapus atau nonaktifkan jika punya riwayat | Admin | FR-04 |
| PATCH | `/api/products/{id}/toggle-active` | Aktif/nonaktif | Admin | FR-04 |
| POST | `/api/products/{id}/stock-adjustment` | Koreksi stok (masuk/keluar) | Admin | FR-06 |
| GET | `/api/products/{id}/stock-movements` | Riwayat mutasi satu barang (path kanonik) | Admin, Kasir | FR-13 |
| POST | `/api/sales` | Buat penjualan multi-item (mendukung `X-Idempotency-Key` / `idempotency_key`) | Kasir, Admin (throttle 60/menit) | FR-07 s.d. FR-12 |
| GET | `/api/sales?from=&to=` | Riwayat penjualan | Admin, Kasir | FR-14 |
| GET | `/api/sales/{id}` | Detail penjualan | Admin, Kasir | FR-15 |
| GET | `/api/reports/sales?from=&to=` | Laporan penjualan per periode | Admin | FR-16 |
| GET | `/api/reports/sales/daily?date=` | Laporan penjualan harian | Admin | FR-16 |
| GET | `/api/reports/top-products?from=&to=&limit=` | Barang paling banyak terjual | Admin | FR-16 |
| GET | `/api/reports/stock-movements?from=&to=&product_id=` | Laporan mutasi stok agregat | Admin | FR-13 |

> Path lama `/api/login`, `/api/logout`, dan `/api/products/{id}/stock-history` **tidak dipakai**. Status stok: `0 → habis`, `1..5 → menipis`, `> 5 → tersedia` (field `stock_status`).

### Kontrak respons

```json
// Sukses — POST /api/sales
{
  "success": true,
  "message": "Transaksi berhasil disimpan.",
  "data": {
    "id": 12,
    "invoice_no": "INV-20261130-ABC123",
    "kasir": { "id": 2, "name": "Kasir Koperasi" },
    "total_amount": "37000.00",
    "paid_amount": "40000.00",
    "change_amount": "3000.00",
    "sold_at": "2026-11-30T13:42:13.000000Z",
    "items": [{ "product_id": 1, "product_name_snapshot": "Barang 1", "unit_price_snapshot": "5000.00", "quantity": 2, "subtotal": "10000.00" }]
  }
}

// Gagal — contoh skenario barang ke-4 habis
{ "success": false, "message": "Stok Barang 4 tidak mencukupi (tersedia 0, diminta 1).", "errors": { "product_name": "Barang 4", "available_stock": 0, "requested_quantity": 1 } }
```

Payload penjualan: `{ items: [{ product_id, quantity }], paid_amount, idempotency_key? }`. Header opsional `X-Idempotency-Key` juga didukung. Field harga/`total_amount` dari frontend diabaikan; `total_amount` dan `change_amount` selalu dihitung backend. Jika `idempotency_key` sama dikirim ulang oleh kasir yang sama, backend mengembalikan sale yang sama (replay) tanpa pengurangan stok ganda.

| Status | Penggunaan |
|---|---|
| 200 | GET / update berhasil |
| 201 | POST berhasil (kategori/barang/penjualan) |
| 400 | Format permintaan tidak valid |
| 401 | Belum login / token invalid |
| 403 | Peran tidak diizinkan |
| 404 | Resource tidak ditemukan |
| 409 | Konflik stok tidak mencukupi |
| 422 | Validasi FormRequest gagal |
| 500 | Error server (dicatat, data di-rollback) |

---

## 5. Rancangan Database Relasional (MySQL)

### 5.1 ERD (Mermaid)

```mermaid
erDiagram
    USERS ||--o{ SALES : "kasir_id"
    CATEGORIES ||--o{ PRODUCTS : "category_id"
    PRODUCTS ||--o{ SALE_ITEMS : "product_id"
    SALES ||--|{ SALE_ITEMS : "sale_id"
    PRODUCTS ||--o{ STOCK_MOVEMENTS : "product_id"
    SALES ||--o{ STOCK_MOVEMENTS : "sale_id (nullable)"

    USERS {
        bigint id PK
        varchar name
        varchar email UK
        varchar password
        enum role
        datetime created_at
    }
    CATEGORIES {
        bigint id PK
        varchar name UK
        datetime created_at
    }
    PRODUCTS {
        bigint id PK
        bigint category_id FK
        varchar sku UK
        varchar name
        decimal price
        int stock
        boolean is_active
        datetime created_at
    }
    SALES {
        bigint id PK
        varchar invoice_no UK
        bigint kasir_id FK
        decimal total_amount
        decimal paid_amount
        decimal change_amount
        datetime sold_at
        datetime created_at
    }
    SALE_ITEMS {
        bigint id PK
        bigint sale_id FK
        bigint product_id FK
        varchar product_name_snapshot
        decimal unit_price_snapshot
        int quantity
        decimal subtotal
        datetime created_at
    }
    STOCK_MOVEMENTS {
        bigint id PK
        bigint product_id FK
        bigint sale_id FK
        enum type
        int quantity_change
        int stock_after
        varchar note
        datetime created_at
    }
```

**Catatan kardinalitas**
- Satu `USER` (kasir) melayani banyak `SALES`; satu `SALE` dicatat oleh tepat satu kasir.
- Satu `CATEGORY` memiliki banyak `PRODUCTS`; satu `PRODUCT` berada dalam satu kategori.
- Satu `SALE` memiliki minimal satu `SALE_ITEMS`; satu `SALE_ITEM` milik tepat satu `SALE`.
- Satu `PRODUCT` memiliki banyak `STOCK_MOVEMENTS`; satu `STOCK_MOVEMENT` milik tepat satu `PRODUCT`.
- `STOCK_MOVEMENT.sale_id` **nullable**: `NULL` untuk koreksi Admin, terisi untuk penjualan.

---

### 5.2 Spesifikasi tabel

#### `users`
| Kolom | Tipe | Konstrain | Catatan |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `name` | VARCHAR(100) | NOT NULL | Nama Admin/Kasir |
| `email` | VARCHAR(150) | NOT NULL, UNIQUE | Kredensial login |
| `password` | VARCHAR(255) | NOT NULL | Hash bcrypt, never plain text |
| `role` | ENUM('admin','kasir') | NOT NULL, DEFAULT 'kasir' | FR-17 |
| `created_at`, `updated_at` | DATETIME | | Standar Laravel |

#### `categories`
| Kolom | Tipe | Konstrain | Catatan |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `name` | VARCHAR(100) | NOT NULL, UNIQUE | Nama kategori barang koperasi |
| `created_at`, `updated_at` | DATETIME | | |

#### `products`
| Kolom | Tipe | Konstrain | Catatan |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | **Urutan locking** memakai kolom ini |
| `category_id` | BIGINT UNSIGNED | NOT NULL, FK → `categories.id` **RESTRICT** | Kategori tidak bisa dihapus saat masih dipakai |
| `sku` | VARCHAR(50) | NOT NULL, UNIQUE | Kode barang unik (FR-02, AC-02) |
| `name` | VARCHAR(150) | NOT NULL | Nama barang |
| `price` | DECIMAL(12,2) | NOT NULL, `CHECK (price >= 0)` | **Harga memakai DECIMAL**, bukan FLOAT |
| `stock` | INT UNSIGNED | NOT NULL, DEFAULT 0, `CHECK (stock >= 0)` | **Stok bilangan bulat**, tidak negatif |
| `is_active` | BOOLEAN | NOT NULL, DEFAULT TRUE | FR-04 |
| `created_at`, `updated_at` | DATETIME | | |

#### `sales`
| Kolom | Tipe | Konstrain | Catatan |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `invoice_no` | VARCHAR(40) | NOT NULL, UNIQUE | Dibuat backend |
| `kasir_id` | BIGINT UNSIGNED | NOT NULL, FK → `users.id` **RESTRICT** | Riwayat kasir tidak hilang |
| `total_amount` | DECIMAL(12,2) | NOT NULL, `CHECK (total_amount >= 0)` | Σ subtotal, dihitung backend |
| `paid_amount` | DECIMAL(12,2) | NOT NULL, `CHECK (paid_amount >= total_amount)` | Uang yang diserahkan kasir; bukan pembayaran digital |
| `change_amount` | DECIMAL(12,2) | NOT NULL, `CHECK (change_amount >= 0)` | `paid_amount - total_amount`, dihitung backend |
| `sold_at` | DATETIME | NOT NULL | Dipakai laporan & filter tanggal |
| `created_at`, `updated_at` | DATETIME | | |

#### `sale_items`
| Kolom | Tipe | Konstrain | Catatan |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `sale_id` | BIGINT UNSIGNED | NOT NULL, FK → `sales.id` **CASCADE** | |
| `product_id` | BIGINT UNSIGNED | NOT NULL, FK → `products.id` **RESTRICT** | Produk tidak dihapus fisik |
| `product_name_snapshot` | VARCHAR(150) | NOT NULL | Nama saat transaksi (AC-04) |
| `unit_price_snapshot` | DECIMAL(12,2) | NOT NULL, `CHECK (>= 0)` | Harga saat transaksi (AC-04) |
| `quantity` | INT UNSIGNED | NOT NULL, `CHECK (quantity > 0)` | Jumlah beli |
| `subtotal` | DECIMAL(12,2) | NOT NULL, `CHECK (subtotal >= 0)` | `unit_price_snapshot × quantity` |
| `created_at`, `updated_at` | DATETIME | | |
| | | **UNIQUE (`sale_id`, `product_id`)** | Satu produk hanya sekali per sale |

#### `stock_movements`
| Kolom | Tipe | Konstrain | Catatan |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | PK, AUTO_INCREMENT | |
| `product_id` | BIGINT UNSIGNED | NOT NULL, FK → `products.id` **RESTRICT** | |
| `sale_id` | BIGINT UNSIGNED | NULLABLE, FK → `sales.id` **RESTRICT** | `NULL` = koreksi Admin |
| `type` | ENUM('sale','adjustment') | NOT NULL | Sumber perubahan |
| `quantity_change` | INT | NOT NULL (signed) | Negatif untuk penjualan |
| `stock_after` | INT UNSIGNED | NOT NULL, `CHECK (stock_after >= 0)` | Saldo setelah perubahan |
| `note` | VARCHAR(255) | NULLABLE | Alasan koreksi (ST-04) |
| `created_at` | DATETIME | NOT NULL | Urutan kejadian |

### 5.3 Foreign key & aturan integritas

| FK | Aksi | Alasan |
|---|---|---|
| `products.category_id → categories.id` | RESTRICT | Kategori yang masih dipakai tidak boleh dihapus |
| `sales.kasir_id → users.id` | RESTRICT | Menjaga identitas kasir pada riwayat |
| `sale_items.sale_id → sales.id` | CASCADE | Bersih jika sale sengaja dihapus oleh prosedur admin; **tidak dipakai** pada alur normal (TR-09) |
| `sale_items.product_id → products.id` | RESTRICT | Produk tidak boleh dihapus fisik setelah terjual |
| `stock_movements.product_id → products.id` | RESTRICT | Menjaga audit trail |
| `stock_movements.sale_id → sales.id` | RESTRICT | Referensi penjualan tidak boleh hilang |

### 5.4 Index & constraint penting

- `UNIQUE(products.sku)`, `UNIQUE(categories.name)`, `UNIQUE(sales.invoice_no)`.
- `UNIQUE(sale_items.sale_id, sale_items.product_id)`.
- Index: `products.category_id`, `sale_items.sale_id`, `stock_movements.product_id`, `sales.sold_at`.
- `CHECK (price >= 0)`, `CHECK (stock >= 0)`, `CHECK (quantity > 0)`, `CHECK (stock_after >= 0)`.
- Tidak ada tabel `members`, `payments`, `discounts`, `suppliers` (lihat `REQUIREMENTS.md` Bagian 5.2).

### 5.5 Histori transaksi yang konsisten

1. `sales` adalah **header** yang hanya ditulis sekali dan tidak di-update/di-hapus pada alur normal.
2. `sale_items` menyimpan **snapshot** nama & harga sehingga perubahan `products` kemudian tidak mengubah riwayat.
3. `stock_movements` bersifat **append-only**: setiap penjualan/koreksi selalu menghasilkan baris baru.
4. Ketiga tulisan (`sales`, `sale_items`, `stock_movements`) plus `UPDATE products` berada dalam **satu boundary transaksi**. Jika gagal, semuanya ikut rollback.
5. `total_amount` dihitung dari `unit_price_snapshot × quantity`, bukan dari payload frontend.
6. `paid_amount` berasal dari kasir, tetapi `change_amount` selalu dihitung backend (`paid_amount - total_amount`) dan transaksi ditolak jika pembayaran kurang.

---

## 6. Alur Komunikasi API (Mermaid)

```mermaid
sequenceDiagram
    participant UI as Frontend POS
    participant API as SaleController
    participant REQ as StoreSaleRequest
    participant SVC as SaleService
    participant DB as MySQL

    UI->>API: POST /api/sales { items: 5 item }
    API->>REQ: authorize() + rules()
    REQ-->>API: Valid / 422
    API->>SVC: create(items, kasir_id)
    SVC->>DB: BEGIN TRANSACTION
    SVC->>DB: SELECT products ... ORDER BY id FOR UPDATE
    DB-->>SVC: 5 baris terkunci (stok terbaru)
    SVC->>SVC: Cek is_active & stok ke-1 s.d. ke-5
    alt Barang ke-4 stok habis
        SVC->>DB: ROLLBACK
        SVC-->>API: InsufficientStockException
        API-->>UI: 409 + pesan "Barang D habis", cart tetap
    else Semua stok cukup
        SVC->>DB: INSERT sales + 5 sale_items
        SVC->>DB: UPDATE products (stok -= qty)
        SVC->>DB: INSERT 5 stock_movements
        SVC->>DB: COMMIT
        SVC-->>API: Sale data (invoice_no, total)
        API-->>UI: 201 + invoice_no + total
    end
```

### Aturan alur
- Token dikirim pada header `Authorization`, bukan query string.
- Validasi struktur terjadi **sebelum** transaksi DB dibuka; validasi ketersediaan stok terjadi **setelah** lock.
- Frontend **wajib** menunggu `commit` sebelum menampilkan "Berhasil".
- Tidak ada panggilan eksternal (email/notification) di dalam boundary transaksi.

---

## 7. Diagram Alur Transaksi Penjualan (Mermaid)

```mermaid
flowchart TD
    A[Kasir kirim 5 item + paid_amount] --> B[FormRequest: items ≥ 1, qty > 0, paid_amount ≥ 0]
    B --> C[DB::beginTransaction]
    C --> D[Agregasi per product_id + urutkan ASC]
    D --> E[SELECT ... FOR UPDATE pada baris products]
    E --> F[Cek ulang is_active & stok ke-1 s.d. ke-5]
    F --> G{Semua stok cukup?}

    G -- Tidak, item ke-4 = 0 --> H[Throw InsufficientStockException]
    H --> I[ROLLBACK: batalkan seluruh perubahan]

    G -- Ya --> J[INSERT sales: invoice_no, kasir_id, total_amount, sold_at]
    J --> K[INSERT 5 sale_items + snapshot nama & harga]
    K --> L[UPDATE products: stock = stock - qty per produk]
    L --> M[INSERT 5 stock_movements: type=sale, qty_change=-qty]
    M --> N{Exception saat penulisan?}
    N -- Ya --> I
    N -- Tidak --> O[COMMIT]
    O --> P[Respons 201: invoice_no + total]
    I --> Q[Respons 409: sebut barang yang habis, cart tidak dikosongkan]
```

### Urutan operasi wajib (implementasi mengikuti ini)
1. Validasi payload di `StoreSaleRequest` (di luar transaction).
2. `DB::beginTransaction()`.
3. Agregasi quantity bila `product_id` sama.
4. Urutkan `product_id` **ascending**.
5. `SELECT ... FOR UPDATE` pada semua `products` yang terlibat.
6. Cek ulang `is_active` dan stok **setelah** lock diperoleh.
7. Hitung ulang subtotal & `total_amount` di backend dari `products.price`; validasi `paid_amount >= total_amount` dan hitung `change_amount`.
8. `INSERT sales`.
9. `INSERT sale_items` (5 baris) dengan snapshot.
10. `UPDATE products` (stok dikurangi, satu agregat per produk).
11. `INSERT stock_movements` (5 baris).
12. `COMMIT` hanya jika semua langkah sukses; jika tidak, `ROLLBACK`.
13. Kirim JSON hanya setelah langkah 12 selesai.

---

## 8. Strategi Locking dan Rollback

### 8.1 Strategi locking

| Keputusan | Detail |
|---|---|
| Jenis lock | **Pessimistic row-level lock** via `SELECT ... FOR UPDATE` pada `products` |
| Mengapa bukan optimistic | Konflik stok harus dicegah, bukan sekadar dideteksi saat simpan; kasir perlu kepastian stok |
| Mengapa bukan `LOCK TABLES` | Mengunci seluruh inventaris dan memblokir kasir lain; terlalu kasar |
| Mengapa bukan flag aplikasi | Flag di PHP/cache tidak aman lintas proses/worker |
| Kapan lock diambil | Setelah `beginTransaction`, **sebelum** pengecekan stok dan sebelum write apa pun |
| Berapa lama lock dipegang | Hingga `COMMIT` atau `ROLLBACK`; tidak ada I/O eksternal di antaranya |
| Urutan lock | Selalu ascending `product_id`; query memakai PRIMARY KEY agar InnoDB memindai index yang sama |
| Isolation level | MySQL default `REPEATABLE READ`; `FOR UPDATE` adalah *current read*, sehingga melihat stok terbaru yang sudah commit |
| Deadlock | Dicegah oleh urutan lock yang seragam; jika tetap terjadi, transaksi di-rollback (tanpa auto-retry dalam desain ini) |

**Ilustrasi SQL pada level desain (bukan kode aplikasi):**

```sql
-- Di dalam satu transaksi, setelah BEGIN:
SELECT id, name, price, stock, is_active
FROM products
WHERE id IN (1, 2, 3, 4, 5)   -- sudah diurutkan ascending oleh aplikasi
ORDER BY id
FOR UPDATE;
```

> dengan asumsi `product_id` 1..5 sudah diurutkan. Baris yang dikunci tidak bisa diubah transaksi lain sampai transaksi ini selesai.

### 8.2 Skenario kritis: 5 item, barang ke-4 habis

| Item | Stok saat lock | Qty | Cek setelah lock | Penulisan terjadi? | Stok setelah ROLLBACK |
|---|---:|---:|---|---|---|
| 1 | 10 | 2 | Cukup | Tidak (validasi gagal di item 4) | 10 |
| 2 | 5 | 1 | Cukup | Tidak | 5 |
| 3 | 7 | 3 | Cukup | Tidak | 7 |
| 4 | **0** | 1 | **Gagal** | Tidak | 0 |
| 5 | 4 | 2 | Cukup (tetap dicek) | Tidak | 4 |

**Hasil akhir:** `sales` tidak ada baris baru, `sale_items` 0 baris, `stock_movements` 0 baris, stok ke-1/2/3 **tidak berkurang**, respons `409`.

> Dua lapis pengaman: (a) **validasi seluruh item sebelum write**, sehingga item 1–3 tidak pernah dikurangi; (b) **rollback**, sehingga jika exception muncul setelah sebagian write, semua perubahan tetap dibatalkan.

### 8.3 Strategi rollback

| Aturan | Penerapan |
|---|---|
| Trigger rollback | Stok kurang, produk nonaktif, pembayaran kurang, insert gagal, constraint dilanggar, exception tak terduga, deadlock/transient DB error |
| Tempat | `DB::transaction()` di `SaleService`; Laravel menangani commit/rollback boundary. Transient deadlock/lock timeout dicoba ulang terbatas (maks 3 attempt). |
| Frekuensi | Rollback otomatis oleh boundary transaksi; tidak ada double rollback manual. |
| Cakupan | Membatalkan `INSERT sales`, seluruh `sale_items`, seluruh `stock_movements`, dan `UPDATE products` sekaligus |
| Mapping error | `InsufficientStockException`/`ProductUnavailableException` → `409`; `InsufficientPaymentException` → `422`; detail save failure/constraint → error DB/500 dengan rollback |
| Idempotensi | `idempotency_key` (header/body) unik per kasir; request ulang/retry aman mengembalikan sale yang sama tanpa double-deduct |
| Frontend | Keranjang tetap utuh saat gagal; POS mengirim `X-Idempotency-Key` per checkout submit |
| Logging | Catat `product_id`, `quantity`, dan alasan tanpa data sensitif |
| Riwayat | Sale gagal/rollback tidak muncul di `/api/sales` maupun laporan |
| Respons | Tidak pernah mengirim "berhasil" sebelum transaksi commit |

### 8.5 Mekanisme ACID (implementasi)

| Prinsip | Implementasi |
|---|---|
| **Atomicity** | `SaleService::create()` menjalankan validasi kritis, insert `sales`, insert `sale_items`, update `products.stock`, insert `stock_movements` dalam satu `DB::transaction()`. Exception apa pun menyebabkan rollback penuh. |
| **Consistency** | Harga diambil dari DB (`products.price`), total/kembalian dihitung backend, validasi stok aktif+cukup, CHECK DB (`stock >= 0`, `quantity > 0`, subtotal match, paid >= total), FK/UNIQUE constraints. |
| **Isolation** | Semua produk yang terlibat dikunci `lockForUpdate()` dalam urutan `product_id` ASC setelah transaksi dimulai. Request konkurensi pada stok terakhir menghasilkan satu commit dan satu konflik/rejection. |
| **Durability** | Respons sukses hanya dikirim setelah commit. Data ter-commit dibaca oleh riwayat/laporan. |

### 8.4 ACID → implementasi

| Prinsip | Bukti di desain |
|---|---|
| **Atomicity** | `sales` + `sale_items` + `stock_movements` + `UPDATE products` dalam satu transaksi; rollback meniadakan semuanya |
| **Consistency** | `CHECK(stock >= 0)`, `CHECK(quantity > 0)`, subtotal & total dihitung backend, FK valid |
| **Isolation** | `FOR UPDATE` bersifat *current read*; transaksi lain menunggu/melihat stok setelah commit |
| **Durability** | `COMMIT` terjadi sebelum respons 201; riwayat & laporan dibaca dari data ter-commit |

---

## 9. Konfigurasi dan Lingkungan

| Variabel | Nilai aktual | Catatan |
|---|---|---|
| `APP_NAME` | `"Smart Koperasi"` | Di `.env` dan `.env.example` |
| `APP_ENV` | `local` | Development; `APP_DEBUG=true` lokal, matikan di produksi |
| `DB_CONNECTION` | `mysql` | Driver Laravel untuk MariaDB |
| `DB_HOST` | `127.0.0.1` | |
| `DB_PORT` | `3306` | |
| `DB_DATABASE` | `koperasi` | `koperasi_test` dipakai PHPUnit (`phpunit.xml`) |
| `DB_USERNAME` | `root` | Default XAMPP, password kosong |
| `APP_KEY` | Dibuat oleh Laravel | Rahasiakan, jangan commit |
| `SANCTUM_STATEFUL_DOMAINS` | Belum diperlukan | API memakai token Bearer, bukan cookie SPA |

Akun seed: `admin@koperasi.test` dan `kasir@koperasi.test`, kata sandi `password` (khusus development). Rate limit: login 5/menit per email+IP, API umum 120/menit, sales 60/menit.

---

## 10. Konteks untuk AI / Agent Tahap Berikutnya

1. Backend API dan frontend Vue 3 SPA sudah berjalan; jangan mengubah kontrak endpoint tanpa memperbarui keempat dokumen.
2. Gunakan **nama tabel final** `users`, `categories`, `products`, `sales`, `sale_items`, `stock_movements`. Jangan memakai `transactions`/`transaction_items`.
3. `SaleService` adalah **satu-satunya** tempat logika transaksi penjualan. Jangan memindahkan potongan stok ke Controller/Model.
4. Jangan menambah tabel di luar Bagian 5 tanpa memperbarui keempat dokumen.
5. Jangan mengganti total hasil hitungan backend dengan nilai dari frontend; kirim hanya `product_id`, `quantity`, dan `paid_amount`.
6. Gunakan migrasi untuk setiap perubahan skema; jangan mengedit database manual sebagai sumber kebenaran.
7. Untuk konkurensi, selalu pakai `SELECT ... FOR UPDATE` dengan urutan `product_id` ascending, bukan flag aplikasi.
8. Ilustrasi SQL di Bagian 8.2 adalah spesifikasi desain; implementasinya ada di `SaleService::create()` dan sudah diuji (101 test / 683 assertions, termasuk konkurensi nyata).

---

## 11. Ringkasan Implementasi & Verifikasi

### 11.1 Verifikasi Backend (2026-11-30, diperbarui 2026-12-03)
| Area | Bukti |
|---|---|
| Migrasi & seed | `php artisan migrate:fresh --seed` sukses; rollback+migrate ulang sukses; CHECK/UNIQUE/FK terverifikasi |
| Test otomatis awal | `php artisan test --compact` → **101 passed, 683 assertions** (hasil final 2026-12-03) |
| Skenario 5 item, item ke-4 stok 0 | `409`, stok A/B/C/E tetap, tidak ada `sales`/`sale_items`/`stock_movements` |
| Payment/change | Total dihitung backend; harga frontend diabaikan |

### 11.2 Verifikasi Tantangan Atomic Multi-Item + Concurrency (2026-12-01)
| Skenario | Hasil | Bukti |
|---|---|---|
| A. Semua barang tersedia | Lulus | `SaleApiTest::test_successful_five_item_sale_calculates_totals_snapshots_and_movements`, `SaleIntegrationTest::test_five_item_atomic_checkout_persists_sale_items_and_movements_together` |
| B. Satu barang kehabisan stok (Barang D) | Lulus, rollback penuh | `SaleApiTest::test_five_item_scenario_with_item_four_out_of_stock_rolls_back_everything` (409, stok A-E tidak berubah, 0 sales/sale_items/movements) |
| C. Dua kasir stok terakhir bersamaan | Lulus, 1 commit + 1 konflik | `SaleConcurrencyTest::test_two_kasir_buy_last_stock_concurrently_only_one_commits` memakai **dua proses PHP terpisah** + `artisan serve` + barrier waktu; hasil `[201,409]`, stok akhir 0, 1 sale/item/movement |
| D. Kesalahan simpan detail transaksi | Lulus, rollback penuh | `SaleIntegrationTest::test_detail_save_failure_rolls_back_entire_sale` memaksa DB failure saat create `sale_items`; tidak ada sale/item/movement, stok utuh |
| E. Checkout berulang / idempotency | Lulus | `SaleApiTest::test_idempotency_key_returns_same_sale_without_double_deduction`, `SaleConcurrencyTest::test_duplicate_idempotency_key_does_not_create_double_transaction` (dua proses paralel, key sama, 1 sale saja) |
| F. Qty melebihi stok | Lulus | `SaleApiTest::test_quantity_exceeding_stock_is_rejected_and_no_data_written` |
| G. Deadlock/transient DB error | Ditangani aman | `SaleService` retry terbatas untuk deadlock/lock timeout transient; semua write dalam `DB::transaction()` sehingga gagal = rollback, tidak ada data parsial |

### 11.3 Audit integrasi (2026-12-03)
| Area | Hasil | Bukti |
|---|---|---|
| Normalisasi filter tanggal kosong | Diperbaiki | `RemovesEmptyDateFilters::validationData()` membuang hanya `from`/`to`/`date` yang null/kosong; browser yang mengirim `from=&to=` tidak lagi menghasilkan `422` palsu. |
| Validasi tanggal malformed | Lulus | Seluruh endpoint laporan menolak `from`/`to`/`date` tidak valid dengan `422` (`AuditCoverageGapTest::test_all_report_endpoints_reject_malformed_date_filters`). |
| Path mutasi tanpa resource | Lulus | `404` konsisten untuk update/delete/toggle/adjustment resource yang tidak ada (`AuditCoverageGapTest::test_mutating_admin_endpoints_return_404_for_missing_resources`). |
| Integrasi HTTP nyata | Lulus | Login admin/kasir → CRUD kategori/barang → koreksi stok → checkout → detail/riwayat → laporan → logout/401 (`SaleConcurrencyTest::test_real_http_crud_checkout_reports_and_logout_flow`). |
| Frontend Vue | Lulus build | `npm run build` (Vite 8.4.0) mentransformasi 102 modul dan membuat manifest produksi. `public/hot` stale dihapus agar `@vite` memakai manifest produksi; jangan commit/deploy `public/hot`. |
| Audit frontend | Lulus | Toast bisnis memakai `message`; POS memakai integer cents; qty input disinkronkan; laporan periode default bulan berjalan dan mutasi stok bisa difilter produk; sesi divalidasi saat hard reload. |
| Suite penuh | Lulus | **101 tests, 683 assertions**, tanpa skip/mock database. |

### 11.4 Perintah Pengujian
```powershell
php artisan test --compact tests\Feature\SaleApiTest.php tests\Feature\SaleIntegrationTest.php
php artisan test --compact tests\Feature\SaleConcurrencyTest.php
php artisan test --compact
```

Hasil terakhir: **101 passed, 683 assertions** (`php artisan test --compact`, 2026-12-04).

### 11.5 Finalisasi Deliverable (2026-12-04)
| Item | Status | Bukti |
|---|---|---|
| Repository kode terorganisasi | Lulus | Struktur Laravel + `resources/js` Vue SPA; build Vite sukses |
| Dokumentasi wajib | Lulus | `README.md`, `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, `TASKS.md` tersedia; tambahan `AUDIT_REPORT.md`, `FINAL_REPORT.md` |
| Konfigurasi rahasia | Lulus | `.env` ada di `.gitignore`; `.env.example` tanpa secret; `public/hot` di-ignore |
| Bukti pengujian & rollback | Lulus | `AUDIT_REPORT.md` + `FINAL_REPORT.md`; test rollback dan konkurensi nyata |
| Akun demo | Lulus | `admin@koperasi.test` / `kasir@koperasi.test` (password `password`) dari seeder |
