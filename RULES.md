# RULES.md — Smart Koperasi System

> Dokumen: Aturan bisnis, standar keamanan, standar kode, dan aturan transaksi database
> Versi: 1.3 — 2026-12-03
> Status: Aturan **diterapkan dan diverifikasi** pada backend dan frontend Vue 3 SPA (101 test / 683 assertions)
> Perubahan v1.3: verifikasi frontend Vue SPA, build produksi, audit integrasi, dan pembaruan bukti pengujian 2026-12-03.
> Perubahan v1.2: BR-13 (`stock_status`), TR-13 (pembayaran/kembalian), klarifikasi SEC-10, dan hasil verifikasi implementasi.
> Perubahan v1.1: kategori barang, nama tabel `sales`/`sale_items`, dan aturan penguncian/rollback diperjelas.
> Urutan prioritas saat konflik dokumen: **RULES.md → REQUIREMENTS.md → ARCHITECTURE.md → TASKS.md**

---

## 1. Aturan Bisnis Koperasi

| ID | Aturan | Penegakan |
|---|---|---|
| BR-01 | Barang wajib memiliki nama, kode/SKU unik, harga, dan stok awal | FormRequest + `UNIQUE(sku)` |
| BR-02 | Harga barang tidak boleh negatif | FormRequest + `CHECK(price >= 0)` |
| BR-03 | Stok awal tidak boleh negatif | FormRequest + `CHECK(stock >= 0)` |
| BR-04 | Barang tidak dihapus fisik jika pernah dipakai transaksi **atau memiliki mutasi stok** | `is_active = false` + FK `RESTRICT`; `ProductService::delete()` |
| BR-05 | Hanya Admin yang boleh menambah, mengubah, menonaktifkan barang, koreksi stok, dan melihat laporan | Middleware `role:admin` |
| BR-06 | Kasir boleh membuat transaksi dan melihat riwayat, tidak boleh mengubah harga/stok langsung | Middleware `role:kasir|admin` |
| BR-07 | Setiap transaksi memiliki nomor unik yang dibuat backend | `UNIQUE(invoice_no)` |
| BR-08 | Laporan penjualan hanya menghitung transaksi yang sudah `commit` | Query dari `sales` |
| BR-09 | Pembeli tidak memiliki akun dalam sistem ini | Tidak ada tabel `members` / endpoint register publik |
| BR-10 | Tidak ada diskon, pajak, atau multi-mata uang dalam ruang lingkup ini | Tidak ada kolom/endpoint terkait |
| BR-11 | Setiap barang wajib memiliki satu kategori yang sudah terdaftar | FK `products.category_id → categories.id` RESTRICT |
| BR-12 | Nama kategori unik dan kategori yang masih dipakai barang tidak boleh dihapus | `UNIQUE(categories.name)` + FK RESTRICT |
| BR-13 | Status stok turunan wajib konsisten: `0 = habis`, `1..5 = menipis`, `> 5 = tersedia` | Aksesor `Product::stockStatus()` → `stock_status` di `ProductResource` |

---

## 2. Aturan Pengelolaan Stok

| ID | Aturan | Penegakan |
|---|---|---|
| ST-01 | Stok akhir **tidak boleh negatif**, kapan pun dan dalam kondisi apa pun | `CHECK(stock >= 0)` + validasi service |
| ST-02 | Stok berubah hanya melalui dua jalur: penjualan (`sale`) atau koreksi Admin (`adjustment`) | `stock_movements.type` |
| ST-03 | Setiap perubahan stok harus memiliki catatan `stock_movements` dengan `quantity_change`, `stock_after`, dan `created_at` | Service, dalam transaksi yang sama |
| ST-04 | Koreksi stok oleh Admin wajib memiliki alasan/catatan singkat (disimpan sebagai informasi movement) | FormRequest `AdjustStockRequest` |
| ST-05 | Pengecekan ketersediaan stok dilakukan **setelah** baris produk dikunci | `SELECT ... FOR UPDATE` lalu cek |
| ST-06 | Stok ditampilkan ke kasir dari database, bukan dari cache browser | API `GET /api/products` |
| ST-07 | Barang nonaktif tidak boleh dipilih dalam transaksi baru | Filter `is_active = true` di backend |
| ST-08 | Jika beberapa item transaksi merujuk produk sama, quantity digabung sebelum pengecekan dan update | Agregasi di `SaleService` |
| ST-09 | Update stok dan pencatatan movement harus berada dalam satu transaksi database | Lihat Bagian 6 |
| ST-10 | Tidak boleh ada penulisan stok langsung melalui Eloquent di Controller/frontend | Hanya `StockService` / `SaleService` |

---

## 3. Aturan Transaksi

| ID | Aturan | Penegakan |
|---|---|---|
| TR-01 | Transaksi minimal terdiri dari **satu** item | Validasi `items.min:1` |
| TR-02 | `quantity` harus integer dan `> 0` | Validasi `integer`, `min:1` |
| TR-03 | Subtotal item = `unit_price_snapshot × quantity` | Dihitung backend |
| TR-04 | Total transaksi = penjumlahan seluruh subtotal | Dihitung backend, disimpan di `sales.total_amount` |
| TR-05 | Harga dan nama produk disalin (`snapshot`) ke item transaksi; perubahan data barang setelahnya tidak boleh mengubah riwayat | Kolom snapshot di `sale_items` |
| TR-06 | Total dari frontend **tidak dipercaya**; backend menghitung ulang dari `products.price` | Controller/Service tidak menerima `total` dari payload |
| TR-07 | Transaksi gagal jika salah satu item stoknya kurang, meski item lain cukup | `InsufficientStockException` → `409` |
| TR-08 | Transaksi bersifat all-or-nothing: tidak ada item tersimpan sebagian | Satu DB transaction + rollback |
| TR-09 | Transaksi yang sudah berhasil tidak diubah/dihapus; koreksi dilakukan lewat `adjustment` terpisah | Tidak ada endpoint update transaksi |
| TR-10 | Respons "berhasil" dikirim hanya setelah `commit` sukses | Service mengembalikan data setelah commit |
| TR-11 | Kegagalan karena stok diberi status `409`, bukan `200` dengan pesan error | Mapping exception |
| TR-12 | Dua transaksi bersamaan pada produk sama harus terserialisasi | Row-level lock + urutan `product_id` ascending |
| TR-13 | `paid_amount` berasal dari kasir; transaksi ditolak `422` jika paid < total; `change_amount = paid_amount - total_amount` dihitung backend | `InsufficientPaymentException`; payload frontend `price`/`total` diabaikan |

---

## 4. Standar Keamanan

| ID | Standar | Detail |
|---|---|---|
| SEC-01 | Autentikasi wajib untuk seluruh endpoint `/api` kecuali login | Middleware `auth:sanctum` |
| SEC-02 | Otorisasi berbasis peran (`admin`, `kasir`) di middleware, bukan hanya di tampilan | `EnsureRole` |
| SEC-03 | Kata sandi disimpan dengan hash (bcrypt/Argon), never plain text | `Hash::make` |
| SEC-04 | Token tidak dikirim melalui URL/query, hanya header `Authorization: Bearer …` | `client.js` |
| SEC-05 | Semua input divalidasi di server (FormRequest); mass assignment dicegah dengan `$fillable` | Laravel |
| SEC-06 | Query menggunakan Eloquent/query builder dengan binding; concatenation SQL dilarang | hindari SQL injection |
| SEC-07 | Error 500 tidak menampilkan stack trace ke pengguna; detail masuk log server | `APP_DEBUG=false` di produksi |
| SEC-08 | File `.env`, `APP_KEY`, dan kredensial DB tidak boleh di-commit | `.gitignore` |
| SEC-09 | Rate limiting pada endpoint login dan transaksi untuk mencegah penyalahgunaan | Laravel throttle |
| SEC-10 | Endpoint laporan agregat (`/api/reports/*`) hanya Admin; riwayat mutasi satu produk (`/api/products/{id}/stock-movements`) boleh dibaca Admin & Kasir | Middleware `role:admin` pada group laporan; cek peran server-side |
| SEC-11 | Frontend tidak menyimpan peran sebagai satu-satunya penentu akses; server tetap memeriksa | Defense in depth |

---

## 5. Standar Penulisan Kode

| ID | Standar | Detail |
|---|---|---|
| CODE-01 | Ikuti PSR-12 untuk PHP dan Laravel convention untuk nama kelas/file | Controller `SaleController`, model `Product` |
| CODE-02 | Nama variabel, method, dan endpoint memakai `camelCase` / `snake_case` konsisten sesuai konteks | DB kolom `snake_case` |
| CODE-03 | Logika bisnis multi-item berada di Service, bukan Controller atau Model | `SaleService` |
| CODE-04 | Controller seringan mungkin: terima request → panggil service → kembalikan Resource | Hindari query langsung |
| CODE-05 | Validasi ditaruh di FormRequest, bukan di dalam Controller | `StoreSaleRequest` |
| CODE-06 | Gunakan enum untuk peran dan tipe movement, hindari string literal tersebar | `App\Enums\UserRole`, `App\Enums\StockMovementType` |
| CODE-07 | Setiap perubahan skema melalui migration; jangan edit struktur DB manual | `database/migrations` |
| CODE-08 | Handling exception eksplisit; jangan `catch` lalu diamkan tanpa log | `report()` / `Log::error()` |
| CODE-09 | Fungsi memiliki satu tanggung jawab; nama menjelaskan efek samping | `decrementStockForSale()` |
| CODE-10 | Komentar hanya untuk menjelaskan **mengapa** (mis. urutan lock), bukan apa yang sudah jelas dari kode | penting untuk locking |
| CODE-11 | JavaScript modular (ES Modules), tidak menyimpan state bisnis global yang tidak perlu | `cart.js`, `checkout.js` |
| CODE-12 | Setiap perubahan kode harus mempertahankan dokumen ini tetap sinkron | Update docs saat implementasi |

---

## 6. Aturan Transaksi Database ACID

| Prinsip | Penerapan di sistem | Aturan wajib |
|---|---|---|
| **Atomicity** | Seluruh operasi penjualan (header, item, update stok, movement) dalam satu unit kerja | Jika satu gagal, **semua** dibatalkan |
| **Consistency** | State akhir memenuhi aturan: stok ≥ 0, subtotal = harga × qty, total = Σ subtotal | Constraint DB + validasi service |
| **Isolation** | Transaksi lain tidak melihat stok setengah berubah | `SELECT ... FOR UPDATE` pada baris produk |
| **Durability** | Setelah `commit`, data tersimpan permanen dan tampil di riwayat/laporan | Respons hanya setelah commit |

### ACID-01 — Boundary transaksi
1. `DB::beginTransaction()` dipanggil di `SaleService`, **sebelum** query lock.
2. Semua penulisan (insert/update) terjadi di dalam boundary yang sama.
3. `DB::commit()` hanya dipanggil setelah seluruh langkah berhasil.
4. `DB::rollBack()` dipanggil pada exception apa pun.

### ACID-02 — Urutan operasi yang wajib
1. Validasi FormRequest (di luar DB transaction).
2. `beginTransaction`.
3. Agregasi item per `product_id`.
4. Urutkan `product_id` ascending.
5. `SELECT ... FOR UPDATE` untuk semua produk tersebut.
6. Cek ulang `is_active` dan stok **setelah lock**.
7. Hitung ulang subtotal & total dari `products.price` (bukan payload).
8. Tulis header `sales`.
9. Tulis `sale_items` dengan snapshot.
10. Update stok (`stock = stock - qty`).
11. Tulis `stock_movements`.
12. `commit`.

### ACID-03 — Deadlock
- Urutan lock **harus ascending `product_id`** pada setiap transaksi, tanpa kecuali.
- Dilarang mengunci produk dalam urutan sesuai pilihan kasir di UI.

### ACID-04 — Konflik stok konkuren
- Transaksi kedua yang menunggu lock akan membaca stok **terbaru** setelah transaksi pertama commit.
- Jika stok tidak mencukupi, transaksi kedua ditolak (`409`) dan tetap melakukan rollback walau belum ada penulisan.

### ACID-05 — Tidak ada partial write
- Dilarang melakukan `UPDATE products` di luar `DB::transaction`.
- Dilarang mengirim respons sukses sebelum `commit`.
- Dilarang memotong stok barang pertama lalu melakukan validasi barang kedua.

### ACID-06 — Validasi seluruh item sebelum write (skenario 5 item)
- Kelima item harus dicek lebih dulu; jika item ke-4 stoknya 0, **tidak ada** item yang boleh ditulis/dikurangi.
- Baris `sales`, `sale_items`, dan `stock_movements` baru **dilarang** ada saat transaksi ditolak.
- Rollback tetap wajib dilakukan sebagai pengaman kedua jika exception muncul setelah sebagian langkah penulisan.

---

## 7. Aturan Rollback

| ID | Aturan | Detail |
|---|---|---|
| RB-01 | Rollback wajib terjadi jika: stok kurang, produk tidak aktif, insert gagal, constraint DB dilanggar, exception tak terduga, atau timeout | Semua kondisi gagal |
| RB-02 | Rollback mengembalikan **seluruh** perubahan dalam transaksi: stok, header, item, dan movement | Tidak boleh ada yang tersisa |
| RB-03 | Rollback dipanggil tepat satu kali, di blok `catch` / `try-catch` yang mengelilingi boundary | Hindari double rollback |
| RB-04 | Exception stok tidak mencukupi di-mapping ke `409 Conflict` dengan pesan menyebut nama barang | `InsufficientStockException` |
| RB-05 | Setelah rollback, frontend harus tetap menampilkan keranjang kasir apa adanya agar bisa diperbaiki | Tidak mengosongkan cart otomatis saat gagal |
| RB-06 | Error dicatat ke log dengan konteks: `product_id`, quantity, dan alasan | Tanpa data sensitif kata sandi |
| RB-07 | Nomor `invoice_no` yang sudah dialokasikan tetapi transaksi gagal boleh digunakan ulang karena tidak pernah commit | Tidak ada gap wajib dijaga |
| RB-08 | Transaksi gagal **tidak boleh** muncul di riwayat maupun laporan | Karena tulisan ikut rollback |
| RB-09 | Jika rollback itu sendiri gagal, log error kritis dan tetap kembalikan respons gagal ke pengguna | Jangan mengklaim berhasil |

---

## 8. Konteks untuk AI / Agent Tahap Berikutnya

1. Gunakan tabel aturan ini sebagai validasi saat menulis atau me-review kode.
2. Jangan melonggarkan aturan stok demi kemudahan implementasi (misalnya mengizinkan `-1`).
3. Jangan menambah fitur di luar `REQUIREMENTS.md` Bagian 5.2.
4. Saat ragu antara performa dan konsistensi, **pilih konsistensi**.
5. Setiap penyimpangan dari aturan ini harus dicatat sebagai keputusan baru dan dokumen diperbarui terlebih dahulu.
6. Nama tabel final: `users`, `categories`, `products`, `sales`, `sale_items`, `stock_movements`. Gunakan `SaleService`, `StoreSaleRequest`, dan `POST /api/sales`.
7. Endpoint final: `/api/auth/*`; riwayat stok per produk `/api/products/{id}/stock-movements` (bukan `/stock-history`).
8. Backend dan frontend sudah diverifikasi: 101 test / 683 assertions lulus, konkurensi nyata `[201,409]`, skenario 5 item rollback benar, dan build Vite berhasil.

---

## 9. Bukti Kepatuhan Implementasi (2026-12-03)

| Aturan | Bukti |
|---|---|
| ST-01, BR-02, BR-03 | `CHECK(price >= 0)`, `CHECK(stock >= 0)` terverifikasi di MariaDB; FormRequest menolak nilai negatif |
| ST-02, ST-03, ST-04 | `stock_movements` dicatat dalam transaksi; adjustment punya `note`, `sale_id = NULL` |
| ST-05, TR-12, ACID-02/03 | `lockForUpdate()` setelah `beginTransaction`, urutan `product_id` ascending |
| ACID-01, RB-01 s.d. RB-04, RB-08 | Satu `try/catch`, `rollBack()` sekali; skenario 5 item `409` tanpa baris tersimpan |
| AC-08, NFR-01/02 | Uji konkurensi nyata dua proses pada stok 1 → satu `201`, satu `409`, stok akhir 0 |
| TR-06, TR-13 | Harga frontend diabaikan; `change_amount` dihitung backend |
| BR-13 | `stock_status` diuji untuk 0/3/20 → `habis`/`menipis`/`tersedia` |
| SEC-01/02/10 | `auth:sanctum` + `role:admin`; Kasir `403` pada laporan; seluruh route terlindungi diuji `401` |
| NFR-06, AC-13 | Filter tanggal kosong dinormalisasi, tanggal malformed tetap `422`; validasi server konsisten |
| NFR-09, SEC-07 | Respons `{success,message,data|errors}` seragam; 500 tanpa stack trace |
| NFR-11/12 | Frontend Vue 3 SPA terhubung ke API; `npm run build` berhasil; 101 test / 683 assertions lulus |
