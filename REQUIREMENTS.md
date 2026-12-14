# REQUIREMENTS.md — Smart Koperasi System

> Dokumen: Spesifikasi kebutuhan sistem
> Versi: 1.3 — 2026-12-03
> Status: Kebutuhan backend dan frontend Vue 3 SPA **telah diimplementasikan dan diuji** (101 test / 683 assertions)
> Perubahan v1.3: menyelaraskan status frontend dengan implementasi Vue 3 SPA, build produksi, dan hasil audit integrasi 2026-12-03.
> Perubahan v1.2: menambah FR-20 s.d. FR-23 (pembayaran/kembalian & laporan lanjutan), AC-14/AC-15, dan status implementasi.
> Perubahan v1.1: menambah kategori barang dan menyelaraskan nama tabel menjadi `sales`/`sale_items`.
> Digunakan sebagai sumber konteks untuk agent/AI pada tahap berikutnya.

---

## 1. Kondisi Awal Repository (Hasil Pemeriksaan)

| Item | Temuan | Implikasi |
|---|---|---|
| Struktur direktori | `C:\xampp\htdocs\Koperasi` berisi **0 entri** (termasuk file tersembunyi) | Proyek dimulai dari nol; tidak ada kode/config lama yang perlu dipertahankan |
| Git repository | Tidak ada (`.git` tidak ditemukan) | Tidak ada riwayat commit atau branch yang perlu dijaga |
| `composer.json`, `package.json`, `artisan`, `.env` | Tidak ada | Belum ada dependency, framework, atau konfigurasi lingkungan |
| Lingkungan | XAMPP terpasang (Apache + PHP + MySQL) | Backend PHP dan database MySQL tersedia secara native |
| Teknologi yang **sudah** digunakan | **Tidak ada** | Tidak ada konfigurasi yang dihapus atau diganti |
| Keputusan teknis (dikonfirmasi pengguna) | Laravel + MySQL + JavaScript | Dipakai sebagai dasar `ARCHITECTURE.md` dan `TASKS.md`; bukan kebutuhan bisnis |

**Catatan penting:** karena tidak ada konfigurasi existing, dokumen ini tidak mengubah, menghapus, atau mengganti pengaturan apa pun. Seluruh keputusan teknis di bawah bersifat **rencana**, bukan temuan dari repository.

**Kondisi saat ini (2026-12-03):** proyek Laravel 13 + Sanctum 4 sudah dibuat di root; database aktif adalah MariaDB 10.4.32 (driver `mysql`) dengan nama `koperasi` dan `koperasi_test`; backend REST API dan frontend Vue 3 SPA selesai. Build produksi Vite berhasil, dan seluruh 101 test (683 assertions) lulus.

---

## 2. Latar Belakang

Koperasi kampus mengelola barang secara manual (pencatatan stok dan penjualan terpisah). Kondisi tersebut menyulitkan:

- pengelolaan data barang yang terus bertambah;
- pemantauan ketersediaan stok secara cepat dan akurat;
- proses kasir yang masih berulang dan rentan salah hitung;
- konsistensi stok ketika beberapa transaksi terjadi bersamaan;
- penelusuran riwayat penjualan untuk pelaporan.

Smart Koperasi System menyatukan **inventaris**, **kontrole stok**, dan **kasir (POS)** dalam satu sistem berbasis web dengan API terpusat dan database relasional.

---

## 3. Tujuan Sistem

| ID | Tujuan | Terkait |
|---|---|---|
| G-01 | Memudahkan pengelolaan data barang | FR-01 s.d. FR-04, FR-18, FR-19 |
| G-02 | Memantau ketersediaan stok secara real-time | FR-05, FR-06, FR-13 |
| G-03 | Memudahkan kasir melakukan transaksi penjualan | FR-07 s.d. FR-10 |
| G-04 | Menghitung total belanja secara otomatis | FR-09, FR-10 |
| G-05 | Menjaga konsistensi stok saat transaksi bersamaan | FR-11, NFR-01, NFR-02 |
| G-06 | Mencegah stok menjadi negatif | FR-11, FR-12, NFR-03 |
| G-07 | Menyediakan riwayat transaksi dan laporan penjualan | FR-14 s.d. FR-16 |

---

## 4. Aktor Sistem

| ID | Aktor | Deskripsi | Hak Utama |
|---|---|---|---|
| A-01 | **Pengelola Koperasi (Admin)** | Bertanggung jawab atas data barang, stok, dan laporan | Kelola barang, koreksi stok, lihat laporan |
| A-02 | **Kasir** | Melayani transaksi penjualan di loket | Buat transaksi, lihat riwayat transaksi |
| P-01 | **Pembeli (mahasiswa/sivitas kampus)** | Pihak yang membeli barang | **Bukan pengguna login sistem**; tidak ada akun, keranjang online, atau pembayaran digital dalam ruang lingkup ini |

> Pembeli sengaja tidak dijadikan aktor sistem karena konteks bisnis hanya menyebutkan pengelolaan inventaris dan transaksi yang dilakukan kasir. Pendaftaran anggota dapat ditambahkan hanya jika pengguna memintanya.

---

## 5. Ruang Lingkup dan Batasan

### 5.1 Termasuk (In-Scope)
- Kategori barang koperasi (pengelompokan sederhana oleh Admin).
- Data barang: nama, kode/SKU, kategori, harga, stok, status aktif.
- Pemantauan stok dan riwayat perubahan stok.
- Transaksi penjualan satu atau beberapa item oleh kasir.
- Perhitungan subtotal, total, dan kembalian otomatis dari data harga di database.
- Status stok turunan: `habis` (0), `menipis` (1–5), `tersedia` (> 5).
- Pencegahan stok negatif dan penjagaan konsistensi saat konkurensi.
- Riwayat transaksi dan laporan penjualan (periode, harian, barang terlaris, mutasi stok).

### 5.2 Tidak Termasuk (Out-of-Scope — belum disebutkan dalam konteks)
- Registrasi/login pembeli, member card, atau poin loyalitas.
- Pembayaran digital, midtrans, QRIS, atau split payment.
- Diskon, promo, pajak, dan multi-mata uang.
- Manajemen supplier, pembelian/purchase order, dan barang masuk dari vendor.
- Notifikasi email/SMS dan ekspor PDF/Excel lanjutan.

> Item di atas **tidak dianggap sebagai kebutuhan**; hanya dicatat agar agent berikutnya tidak menambah fitur di luar konteks tanpa persetujuan.

---

## 6. Kebutuhan Fungsional

| ID | Kebutuhan | Aktor | Prioritas |
|---|---|---|---|
| FR-01 | Sistem dapat menampilkan daftar barang beserta kategori, stok, dan harga | A-01, A-02 | Tinggi |
| FR-02 | Admin dapat menambah barang baru (nama, SKU unik, harga, stok awal) | A-01 | Tinggi |
| FR-03 | Admin dapat mengubah data barang (nama, harga, status aktif) | A-01 | Tinggi |
| FR-04 | Admin dapat menonaktifkan barang tanpa menghapus riwayatnya | A-01 | Tinggi |
| FR-05 | Sistem menampilkan stok terkini setiap barang setelah transaksi | A-01, A-02 | Tinggi |
| FR-06 | Admin dapat melakukan koreksi stok (`adjustment`) dengan pencatatan riwayat | A-01 | Sedang |
| FR-07 | Kasir dapat membuat transaksi baru dengan satu atau banyak item | A-02 | Tinggi |
| FR-08 | Kasir dapat memilih barang aktif dan menentukan jumlah (`quantity`) | A-02 | Tinggi |
| FR-09 | Sistem menghitung subtotal per item = `harga_saat_transaksi × quantity` | Sistem | Tinggi |
| FR-10 | Sistem menghitung total belanja = jumlah seluruh subtotal secara otomatis | Sistem | Tinggi |
| FR-11 | Sistem menolak transaksi jika stok salah satu item tidak mencukupi | Sistem | Tinggi |
| FR-12 | Sistem tidak pernah menyimpan stok bernilai negatif | Sistem | Tinggi |
| FR-13 | Sistem mencatat setiap perubahan stok (transaksi penjualan / koreksi) | Sistem | Tinggi |
| FR-14 | Sistem menyimpan riwayat transaksi beserta item-itemnya | A-01, A-02 | Tinggi |
| FR-15 | Kasir dapat melihat detail transaksi tertentu | A-02 | Tinggi |
| FR-16 | Admin dapat melihat laporan penjualan (total transaksi, total omzet, ringkasan per barang) | A-01 | Tinggi |
| FR-17 | Pengguna harus login dan mendapatkan hak sesuai peran | A-01, A-02 | Tinggi |
| FR-18 | Admin dapat menambah dan mengubah kategori barang (nama unik) | A-01 | Sedang |
| FR-19 | Admin dapat menghapus kategori hanya jika tidak dipakai barang | A-01 | Sedang |
| FR-20 | Sistem menerima `paid_amount` dari kasir, menolak pembayaran kurang, dan menghitung `change_amount` di backend | A-02, Sistem | Tinggi |
| FR-21 | Admin dapat melihat laporan penjualan harian per tanggal | A-01 | Sedang |
| FR-22 | Admin dapat melihat peringkat barang paling banyak terjual | A-01 | Sedang |
| FR-23 | Admin dapat melihat laporan mutasi stok agregat dengan filter tanggal/produk | A-01 | Sedang |

---

## 7. Kebutuhan Nonfungsional

| ID | Kebutuhan | Keterangan |
|---|---|---|
| NFR-01 | **Konsistensi konkuren** | Dua atau lebih transaksi pada barang yang sama tidak boleh menyebabkan stok akhir yang salah |
| NFR-02 | **Isolasi transaksi** | Transaksi lain tidak boleh melihat perubahan stok sebelum transaksi pertama selesai (`commit`) |
| NFR-03 | **Integritas stok** | Constraint database `stock >= 0` harus ada sebagai pertahanan terakhir, bukan hanya validasi aplikasi |
| NFR-04 | **Atomicity** | Transaksi multi-item bersifat **semua atau tidak sama sekali**; tidak boleh ada item yang terpotong stoknya saja |
| NFR-05 | **Keamanan akses** | Endpoint inventaris dan laporan hanya untuk Admin; transaksi hanya untuk Kasir/Admin |
| NFR-06 | **Validasi input** | Seluruh payload API divalidasi di server sebelum masuk ke service/database |
| NFR-07 | **Audit trail** | Setiap perubahan stok memiliki catatan waktu, referensi transaksi, dan nilai stok sesudahnya |
| NFR-08 | **Kinerja (target awal)** | Transaksi hingga 20 item selesai dalam ≤ 2 detik pada lingkungan lokal; target final perlu disetujui |
| NFR-09 | **Respons API konsisten** | Format JSON sukses/gagal seragam untuk seluruh endpoint |
| NFR-10 | **Keterlacakan error** | Kegagalan transaksi dicatat (log) tanpa mengganggu respons pengguna |
| NFR-11 | **Kompatibilitas** | Berjalan pada XAMPP (Apache, PHP, MySQL) dan browser modern |
| NFR-12 | **Dokumentasi sebagai konteks** | Setiap perubahan kebutuhan/arsitektur wajib memperbarui dokumen ini dan dokumen terkait |

---

## 8. Use Case

| ID | Use Case | Aktor | Tujuan | FR |
|---|---|---|---|---|
| UC-01 | Login | A-01, A-02 | Mendapatkan akses sesuai peran | FR-17 |
| UC-02 | Mengelola data barang | A-01 | Menambah/ubah/nonaktifkan barang beserta kategori | FR-01 s.d. FR-04, FR-18, FR-19 |
| UC-03 | Memantau stok | A-01, A-02 | Melihat stok terkini dan riwayatnya | FR-05, FR-06, FR-13 |
| UC-04 | Melakukan transaksi penjualan multi-item | A-02 | Mencatat penjualan dan memotong stok | FR-07 s.d. FR-12, FR-14 |
| UC-05 | Menangani stok tidak mencukupi | Sistem | Menolak transaksi tanpa perubahan sebagian | FR-11, FR-12 |
| UC-06 | Menangani transaksi bersamaan | Sistem | Menjaga stok tetap konsisten | NFR-01, NFR-02 |
| UC-07 | Melihat riwayat transaksi | A-01, A-02 | Menelusuri transaksi yang sudah terjadi | FR-14, FR-15 |
| UC-08 | Melihat laporan penjualan | A-01 | Memantau omzet dan penjualan per barang | FR-16 |
| UC-09 | Mengelola kategori | A-01 | Menambah/ubah/menghapus kategori yang tidak dipakai | FR-18, FR-19 |

---

## 9. Skenario Penggunaan

### UC-01 — Login
**Happy path**
1. Kasir membuka halaman login dan memasukkan email + kata sandi.
2. Sistem memvalidasi kredensial.
3. Sistem menghasilkan token sesi dan mengarahkan ke halaman kasir.
4. Sistem menolak akses ke endpoint admin jika peran bukan Admin.

**Alternatif:** kredensial salah → respons `401` dengan pesan "Kredensial tidak valid".

### UC-02 — Mengelola data barang
**Happy path**
1. Admin membuka halaman barang.
2. Admin memilih kategori, lalu mengisi nama, SKU, harga, dan stok awal.
3. Sistem memvalidasi: kategori valid, nama tidak kosong, SKU unik, harga ≥ 0, stok ≥ 0.
4. Sistem menyimpan barang dan menampilkannya pada daftar.

**Alternatif:** SKU sudah terpakai → `422`, barang tidak disimpan.

### UC-03 — Memantau stok
1. Admin/Kasir membuka daftar barang.
2. Sistem menampilkan stok terkini (bukan nilai cache yang usang).
3. Admin dapat melihat riwayat perubahan stok untuk satu barang.

### UC-04 — Melakukan transaksi penjualan multi-item (skenario utama)
**Happy path**
1. Kasir membuka halaman POS.
2. Kasir memilih Barang A (stok 10, harga Rp 5.000) sebanyak 2 dan Barang B (stok 3, harga Rp 8.000) sebanyak 1.
3. Sistem menampilkan subtotal: A = Rp 10.000, B = Rp 8.000; total = Rp 18.000.
4. Kasir menekan "Simpan Transaksi".
5. Sistem membuka satu transaksi database, mengunci baris Barang A dan B, memeriksa stok, menyimpan header + item, menurunkan stok (A → 8, B → 2), mencatat perubahan stok, lalu `commit`.
6. Sistem menampilkan nomor transaksi dan total.

**Alternatif A — stok kurang pada item ke-2 (lihat UC-05).**
**Alternatif B — gagal simpan di tengah proses → seluruh perubahan di-`rollback`.**

### UC-05 — Menangani stok tidak mencukupi
1. Kasir memasukkan Barang B sebanyak 5,_padahal stok hanya 3.
2. Sistem mendeteksi kekurangan sebelum perubahan apa pun ditulis.
3. Transaksi ditolak (`409 Conflict`), stok Barang A **tidak berubah** walaupun item pertama valid.
4. Kasir diperintahkan mengubah quantity.

### UC-06 — Menangani transaksi bersamaan (concurrency)
1. Tersedia Barang C dengan stok 1.
2. Kasir 1 dan Kasir 2 menekan "Simpan" hampir bersamaan, masing-masing membeli 1.
3. Sistem memproses kedua permintaan dengan kunci baris database (`SELECT ... FOR UPDATE`).
4. Permintaan pertama lolos dan stok menjadi 0; permintaan kedua menunggu, lalu menemukan stok 0 dan ditolak.
5. Tidak pernah terjadi stok `-1`.

### UC-07 — Melihat riwayat transaksi
1. Kasir membuka menu Riwayat.
2. Sistem menampilkan daftar transaksi (nomor, waktu, kasir, total).
3. Kasir membuka detail dan melihat item, harga saat transaksi, quantity, dan subtotal.

### UC-08 — Melihat laporan penjualan
1. Admin membuka menu Laporan.
2. Admin memilih rentang tanggal (opsional, default bulan berjalan).
3. Sistem menampilkan jumlah transaksi, total omzet, dan ringkasan penjualan per barang berdasarkan data transaksi yang sudah `commit`.

---

## 10. Acceptance Criteria

| ID | Kriteria | Given / When / Then |
|---|---|---|
| AC-01 | CRUD barang | **Given** Admin login, **when** menambah barang valid, **then** barang tersimpan dan muncul dengan stok awal |
| AC-02 | SKU unik | **Given** SKU "A-01" terpakai, **when** dibuat barang dengan SKU sama, **then** `422` dan tidak ada barang baru |
| AC-03 | Total otomatis | **Given** 2 item (2×5.000 dan 1×8.000), **when** transaksi disimpan, **then** total tercatat 18.000 |
| AC-04 | Harga tersimpan | **Given** harga barang diubah setelah penjualan, **when** detail transaksi lama dibuka, **then** harga lama tetap tampil |
| AC-05 | Stok berkurang tepat | **Given** stok 10 dan pembelian 2, **when** transaksi berhasil, **then** stok menjadi 8 |
| AC-06 | Stok negatif dicegah | **Given** stok 3 dan permintaan 5, **when** disimpan, **then** ditolak dan stok tetap 3 |
| AC-07 | Rollback multi-item | **Given** transaksi 2 item dengan item ke-2 gagal, **when** rollback, **then** **tidak ada** item tersimpan dan **tidak ada** stok yang berubah |
| AC-08 | Konsistensi konkuren | **Given** stok 1 dan 2 transaksi bersamaan masing-masing 1 item, **when** keduanya diproses, **then** tepat satu berhasil, satu ditolak, stok akhir 0 |
| AC-09 | Riwayat perubahan stok | **Given** transaksi berhasil, **when** riwayat stok dibuka, **then** terdapat catatan `-qty` dengan referensi transaksi tersebut |
| AC-10 | Hak akses | **Given** Kasir login, **when** mengakses endpoint laporan admin, **then** `403` |
| AC-11 | Riwayat transaksi | **Given** transaksi berhasil, **when** daftar riwayat dibuka, **then** transaksi tersebut tampil dengan total benar |
| AC-12 | Laporan penjualan | **Given** beberapa transaksi pada rentang tanggal, **when** laporan dibuka, **then** omzet = penjumlahan total transaksi pada rentang itu |
| AC-13 | Status respons | **Given** permintaan gagal validasi / unauthorized / konflik stok, **when** respons diterima, **then** status berturut-turut `422` / `401` / `409` |
| AC-14 | Pembayaran & kembalian | **Given** total 37.000 dan kasir menyerahkan 40.000, **when** transaksi disimpan, **then** `paid_amount` 40.000, `change_amount` 3.000; bayar < total ditolak `422` |
| AC-15 | Status stok | **Given** stok 0/3/20, **when** daftar barang dibuka, **then** `stock_status` berturut-turut `habis`/`menipis`/`tersedia` |

---

## 11. Tantangan Khusus: Transaksi Multi-Item

Ini adalah titik paling kritis dan wajib dijaga pada tahap implementasi.

**Skenario acuan (5 item, barang ke-4 habis):** kasir memasukkan lima jenis barang; saat diproses, stok barang ke-4 ternyata 0 karena dibeli transaksi lain. Sistem harus memvalidasi kelima item, mengunci baris stok yang relevan, menolak transaksi sebelum ada penulisan, dan melakukan rollback. Stok barang ke-1, ke-2, dan ke-3 **tidak boleh berkurang**; tidak boleh ada baris `sales`, `sale_items`, atau `stock_movements` yang tersimpan.

| Masalah | Dampak jika diabaikan | Penanganan (detail di `ARCHITECTURE.md` dan `RULES.md`) |
|---|---|---|
| Race condition dua kasir pada barang sama | Stok akhir salah / negatif | Kunci baris (`SELECT ... FOR UPDATE`) di dalam satu transaksi DB, urutkan `product_id` sebelum mengunci |
| Partial update | Item pertama terpotong stok, item kedua gagal | Seluruh operasi berada dalam satu transaction; `rollback` pada exception apa pun |
| Harga berubah setelah transaksi | Laporan dan riwayat tidak sesuai fakta saat jual | Simpan `product_name_snapshot` dan `unit_price_snapshot` di `sale_items` |
| Validasi stok dilakukan sebelum lock | Stok berubah antara pengecekan dan penulisan | Cek ulang stok **setelah** lock diperoleh |
| Deadlock saat banyak item | Transaksi gagal acak | Urutan lock konsisten berdasarkan `product_id` ascending |
| Total dihitung di frontend saja | Manipulasi payload mengubah total | Total dihitung ulang di backend dari data produk tersimpan |
| Respons sukses sebelum commit | Pengguna mengira berhasil padahal gagal | Kirim respons hanya setelah `commit` berhasil |

---

## 12. Konteks untuk AI / Agent Tahap Berikutnya

1. Gunakan dokumen ini sebagai **sumber kebenaran kebutuhan**. Jangan menambah fitur di luar Bagian 5.2 tanpa permintaan eksplisit.
2. Selalu sebut ID (`FR-…`, `AC-…`, `UC-…`) saat mengimplementasikan atau menguji.
3. Jika ada konflik antara dokumen, urutan prioritas: **RULES.md → REQUIREMENTS.md → ARCHITECTURE.md → TASKS.md**.
4. Stack yang disetujui: **Laravel + MySQL + JavaScript**; implementasi memakai MariaDB 10.4.32 via driver `mysql`. Jangan mengganti framework tanpa konfirmasi.
5. Backend dan frontend sudah dibuat; jangan mengubah kontrak API yang sudah teruji tanpa memperbarui dokumen.
6. Jika implementasi membuat keputusan baru (misalnya menambah tabel atau endpoint), perbarui keempat dokumen terlebih dahulu.
7. Nama tabel final: `users`, `categories`, `products`, `sales`, `sale_items`, `stock_movements`. Jangan memakai lagi `transactions`/`transaction_items`.
8. Endpoint final: `/api/auth/login`, `/api/auth/logout`, `/api/auth/me`, `/api/products/{id}/stock-movements`; frontend tidak mengirim harga/total.
