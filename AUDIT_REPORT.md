# AUDIT_REPORT.md — Smart Koperasi System

> Tanggal audit: **2026-12-03** (finalisasi **2026-12-04**)
> Referensi: `REQUIREMENTS.md`, `RULES.md`, `ARCHITECTURE.md`, `TASKS.md`
> Lingkungan: Laravel 13.44.1, Sanctum 4.5.0, PHP 8.5, PHPUnit 12.5.45, MariaDB 10.4.32, Vue 3.5.46, Vite 8.4.0, Tailwind 4
> **Verdict: PASS** — 101/101 test lulus, 0 gagal, 683 assertions, build produksi frontend berhasil.

---

## 1. Ringkasan Eksekutif

| Item | Hasil |
|---|---|
| Baseline sebelum audit | 95 tests, 93 passed, **2 failed**, 568 assertions |
| Hasil akhir | **101 tests, 101 passed, 0 failed, 683 assertions** |
| Test dihapus/dilewati | Tidak ada; tidak ada `markTestSkipped`, `markTestIncomplete`, atau test yang dihapus |
| Database pengujian | MySQL/MariaDB nyata `koperasi_test`; tidak ada mock database untuk klaim integrasi |
| Frontend | Vue 3 SPA; `npm run build` berhasil (102 modul, manifest produksi dibuat) |
| Defect ditemukan | 9: normalisasi filter tanggal kosong; dokumentasi status frontend usang; stale `public/hot`; toast business error tidak jelas; POS float-cent drift; qty input POS tidak sinkron; laporan periode default bukan bulan berjalan + mutasi stok tanpa filter produk + `loadTop` tanpa error feedback; pesan batas 20 item; validasi sesi frontend saat hard reload |
| Defect kritis yang tersisa | Tidak ditemukan |
| Batasan audit | Tidak ada browser E2E/Dusk; integrasi diverifikasi lewat build, inspeksi wiring, dan HTTP nyata ke `artisan serve` |

### 1.1 Dua kegagalan baseline

1. Request riwayat/laporan dengan field tanggal yang dikosongkan browser (`from=&to=`) masih divalidasi sebagai wajib sehingga menghasilkan `422` palsu.
2. Dokumentasi menyatakan frontend T-09/T-10 ditunda, padahal implementasi Vue SPA sudah ada dan terhubung ke API.

Keduanya diperbaiki. Test yang gagal dipertahankan dan sekarang lulus; tidak ada acceptance criteria yang dilonggarkan.

---

## 2. Defect dan Perbaikan

| ID | Severity | Area | Bukti sebelum perbaikan | Perbaikan | Verifikasi | Status |
|---|---|---|---|---|---|---|
| DEF-01 | High | Filter tanggal kosong | `GET /api/sales?from=&to=` dan endpoint laporan mengembalikan `422` dengan `"The from field is required."` / `"The to field is required."` | `RemovesEmptyDateFilters::validationData()` membuang hanya key `from`/`to`/`date` yang `null` atau string kosong. Nilai tanggal yang tidak valid **tidak** dibuang sehingga tetap divalidasi dan menghasilkan `422`. | `ReportEndpointAuditTest::test_cleared_date_inputs_are_treated_as_absent`; `SaleEndpointAuditTest::test_sale_history_filters_by_date_and_show_missing_sale_returns_404`; suite penuh lulus. | **PASS** |
| DEF-02 | Medium | Dokumentasi | `TASKS.md`, `REQUIREMENTS.md`, `RULES.md`, dan `ARCHITECTURE.md` masih menyebut frontend ditunda/tidak dibuat dan memakai total test lama (`39`/`44`). | Status dan struktur frontend aktual diperbarui ke Vue 3 SPA, total test 101/683, dan build Vite. | Dokumen disinkronkan; grep tidak menemukan status `ditunda`/test count lama. | **PASS** |
| DEF-03 | High | Frontend runtime | `public/hot` stale menunjuk ke `http://127.0.0.1:5173` saat dev server mati; Laravel `@vite` akan memuat asset dev server dan SPA blank/broken. | Menghapus `public/hot` stale. `public/hot` tetap di-ignore oleh `.gitignore`. | `Test-Path public/hot` false; `npm run build` sukses; manifest produksi valid. | **PASS** |
| DEF-04 | Medium | Frontend error handling | `getErrorMessage()` mengutamakan nilai field `errors` sehingga exception bisnis seperti stok kurang/pembayaran kurang/koreksi stok negatif tampil sebagai potongan data, bukan pesan jelas. | `client.js` memprioritaskan `data.message` kecuali pesan generik `Validasi gagal.`; field errors tetap dipakai untuk validasi field. | Inspeksi `resources/js/api/client.js`; build sukses. | **PASS** |
| DEF-05 | Medium | Frontend POS | Total/validasi bayar POS memakai floating-point JS; harga desimal valid bisa ditolak UI walau backend cent-precise. | `format.js` menambah `toCents()` dan format mata uang menampilkan 2 desimal bila perlu; `PosPage.vue` membandingkan integer cents. | Inspeksi `PosPage.vue`/`format.js`; build sukses. | **PASS** |
| DEF-06 | Low | Frontend POS | Input qty POS one-way; nilai invalid/over-stock bisa tetap tampil berbeda dari state cart. | `updateQty` menerima target input dan mereset nilai DOM ke qty valid saat input ditolak. | Inspeksi `PosPage.vue`; build sukses. | **PASS** |
| DEF-07 | Low | Frontend laporan | Periode default bukan bulan berjalan (UC-08) dan tab mutasi stok tidak punya filter produk (FR-23) meski API mendukung. `loadTop` tidak menangani error. | `ReportsPage.vue` default `from=monthStartDate()`, menambah filter produk mutasi stok, dan memberi try/catch pada `loadTop`/`loadStock`. | Inspeksi `ReportsPage.vue`; build sukses. | **PASS** |
| DEF-08 | Low | Validasi sale | Batas 20 item tidak punya pesan Indonesia khusus. | `StoreSaleRequest` menambah pesan `items.max`; test endpoint diperbarui. | `SaleEndpointAuditTest` lulus (9 tests, 74 assertions). | **PASS** |
| DEF-09 | Low | Frontend session hygiene | Router hanya memanggil `fetchMe()` saat token ada tapi `user` kosong; user cache di localStorage membuat token expired/revoked tidak divalidasi pada hard reload sampai request API pertama `401`. | `auth` store menambah `sessionValidated`; router memvalidasi token yang belum divalidasi. | Inspeksi `stores/auth.js` dan `router/index.js`; build sukses. | **PASS** |

Catatan: dugaan awal bahwa pencarian produk dengan wildcard `%`/`_` tidak aman **tidak terbukti** sebagai defect. `ProductService` meng-escape wildcard sebelum query terikat; test `AuditCoverageGapTest::test_product_search_treats_like_wildcards_as_literal_characters` membuktikan pencarian `%` hanya mengembalikan produk yang namanya benar-benar mengandung `%`.

---

## 3. Metode Audit

- Membaca seluruh dokumen sumber dan membandingkannya dengan route, controller, FormRequest, service, resource, model, migration, dan frontend.
- Menjalankan test terhadap database MySQL/MariaDB nyata `koperasi_test` dengan `RefreshDatabase`.
- Menjalankan request HTTP nyata melalui `artisan serve` untuk login, CRUD, stok, checkout, riwayat, laporan, logout, dan dua worker PHP paralel untuk konkurensi/idempotency.
- Memeriksa ketiadaan mock/fake database dan test yang dilewati:
  `markTestSkipped|markTestIncomplete|Mockery|Http::fake|Bus::fake|Event::fake|Queue::fake|Storage::fake|withoutMiddleware|withoutExceptionHandling` → tidak ada hasil.
- Menjalankan `npm run build` untuk memvalidasi Vue, Vite, dan Tailwind.
- Audit statis wiring frontend (route API, payload, field respons, guard peran) menemukan dan memperbaiki stale `public/hot`, toast error bisnis, presisi cents POS, sinkronisasi qty, default/filter laporan, dan validasi sesi.
- `vendor/bin/pint --dirty` tidak tersedia karena repository bukan Git; file PHP yang diubah diformat dengan `vendor/bin/pint --format agent` dan lulus.

---

## 4. Hasil per Area

Legenda: **PASS** berarti seluruh test pada baris tersebut lulus dan perilaku sesuai kontrak. `Actual` merujuk pada hasil suite final 2026-12-03.

### 4.1 Autentikasi dan Otorisasi — PASS

| Test | Skenario / expected | Actual | Status | Evidence |
|---|---|---|---|---|
| `AuthApiTest::test_login_returns_token_and_user_role` | Login valid → token + role | Token dan role benar | PASS | Suite final; 101/683 |
| `AuthApiTest::test_login_with_wrong_password_returns_401` | Password salah → `401` | `401` | PASS | Suite final |
| `AuthApiTest::test_unauthenticated_request_returns_401` | Request tanpa token → `401` | `401` | PASS | Suite final |
| `AuthApiTest::test_kasir_cannot_access_admin_report` | Kasir ke laporan admin → `403` | `403` | PASS | Suite final |
| `AuthApiTest::test_logout_revokes_the_current_token` | Logout → token dicabut | Token lama `401` | PASS | Suite final |
| `AuthApiTest::test_password_is_stored_hashed` | Password tidak plain text | Hash tersimpan | PASS | Suite final |
| `AuthenticationAuditTest::test_all_protected_api_routes_return_401_without_a_token` | Seluruh route terlindungi tanpa token → `401` | Semua route `401` | PASS | 24 route diuji |
| `AuthenticationAuditTest::test_login_returns_422_for_invalid_payload` | Payload login invalid → `422` | `422` + error field | PASS | Suite final |
| `AuthenticationAuditTest::test_login_returns_401_for_unknown_user_with_consistent_error_shape` | User tidak dikenal → `401` konsisten | `401` + envelope | PASS | Suite final |
| `AuthenticationAuditTest::test_login_is_rate_limited_after_five_failures` | 6 percobaan gagal → `429` | `429` | PASS | Suite final |
| `AuthenticationAuditTest::test_me_returns_the_authenticated_users_role` | `/auth/me` → data user + role | Benar | PASS | Suite final |
| `AuthenticationAuditTest::test_kasir_is_forbidden_from_every_admin_only_endpoint` | Kasir ke seluruh endpoint admin → `403` | Semua `403` | PASS | 14 endpoint diuji |
| `AuthenticationAuditTest::test_admin_can_create_a_sale_while_kasir_and_admin_can_read_sales` | Admin membuat sale; kasir/admin membaca riwayat | `201`, stok turun, riwayat terlihat | PASS | Test eksplisit admin sale |

### 4.2 Kategori — PASS

| Test | Skenario / expected | Actual | Status | Evidence |
|---|---|---|---|---|
| `CategoryApiTest::test_admin_can_create_and_list_categories` | Admin create/list kategori | `201`, data tampil | PASS | Suite final |
| `CategoryApiTest::test_duplicate_category_name_returns_422` | Nama duplikat → `422` | `422` | PASS | Suite final |
| `CategoryApiTest::test_kasir_cannot_create_category` | Kasir create → `403` | `403` | PASS | Suite final |
| `CategoryApiTest::test_category_used_by_product_cannot_be_deleted` | Kategori terpakai → ditolak | Ditolak | PASS | Suite final |
| `CategoryApiTest::test_unused_category_can_be_deleted` | Kategori tak terpakai → terhapus | Terhapus | PASS | Suite final |
| `CategoryApiTest::test_kasir_can_read_categories` | Kasir boleh membaca | `200` | PASS | Suite final |
| `CategoryEndpointAuditTest::test_admin_can_show_update_and_patch_a_category` | Show, PUT, PATCH kategori | `200` dan data berubah | PASS | Suite final |
| `CategoryEndpointAuditTest::test_updating_a_category_to_its_own_name_is_allowed` | Update nama sendiri | Diizinkan | PASS | Suite final |
| `CategoryEndpointAuditTest::test_category_validation_rejects_empty_long_and_duplicate_names` | Nama kosong/terlalu panjang/duplikat → `422` | `422` | PASS | Suite final |
| `CategoryEndpointAuditTest::test_show_and_update_missing_category_return_404` | Resource tidak ada → `404` | `404` | PASS | Suite final |
| `CategoryEndpointAuditTest::test_kasir_can_read_but_cannot_mutate_categories` | Kasir read-only | `200` baca, `403` tulis | PASS | Suite final |
| `CategoryEndpointAuditTest::test_delete_rejects_category_still_referenced_by_a_product` | Delete kategori terpakai | Ditolak | PASS | Suite final |

### 4.3 Produk — PASS

| Test | Skenario / expected | Actual | Status | Evidence |
|---|---|---|---|---|
| `ProductApiTest::test_admin_can_create_product_with_decimal_price` | Harga desimal tersimpan | `DECIMAL(12,2)` benar | PASS | Suite final |
| `ProductApiTest::test_duplicate_sku_returns_422` | SKU duplikat → `422` | `422` | PASS | Suite final |
| `ProductApiTest::test_negative_price_and_stock_are_rejected` | Harga/stok negatif → `422` | `422` | PASS | Suite final |
| `ProductApiTest::test_search_by_name_or_sku_and_filter_by_category` | Search/filter katalog | Hasil tepat | PASS | Suite final |
| `ProductApiTest::test_stock_status_is_exposed` | Status stok 0/3/20 | `habis`/`menipis`/`tersedia` | PASS | Suite final |
| `ProductApiTest::test_kasir_cannot_create_product` | Kasir create → `403` | `403` | PASS | Suite final |
| `ProductApiTest::test_product_with_history_is_deactivated_instead_of_deleted` | Produk punya riwayat → nonaktif | `is_active=false` | PASS | Suite final |
| `ProductApiTest::test_product_without_history_can_be_deleted` | Produk tanpa riwayat → hapus | Terhapus | PASS | Suite final |
| `ProductEndpointAuditTest::test_admin_can_show_and_update_product_without_touching_stock` | Update produk tidak mengubah stok | Stok tetap | PASS | Suite final |
| `ProductEndpointAuditTest::test_stock_is_prohibited_in_product_update_to_preserve_audit_trail` | Kirim `stock` saat update → `422` | `422`, stok tetap | PASS | Suite final |
| `ProductEndpointAuditTest::test_product_validation_rejects_unknown_category_duplicate_sku_and_bad_filters` | Kategori/SKU/filter invalid → `422` | `422` | PASS | Suite final |
| `ProductEndpointAuditTest::test_toggle_active_changes_only_status_and_is_admin_only` | Toggle status; kasir `403` | Status berubah, stok tetap | PASS | Suite final |
| `ProductEndpointAuditTest::test_show_missing_product_returns_404` | Produk tidak ada → `404` | `404` | PASS | Suite final |
| `ProductEndpointAuditTest::test_product_with_stock_movement_is_deactivated_not_deleted` | Produk punya movement → nonaktif | Nonaktif | PASS | Suite final |
| `AuditCoverageGapTest::test_admin_can_patch_a_product_without_changing_stock` | PATCH produk | `200`, stok tetap | PASS | Test audit baru |
| `AuditCoverageGapTest::test_product_search_treats_like_wildcards_as_literal_characters` | Cari `%` | Hanya nama berisi `%` | PASS | Test audit baru |
| `AuditCoverageGapTest::test_mutating_admin_endpoints_return_404_for_missing_resources` | Update/delete/toggle/adjustment resource tidak ada | `404` konsisten | PASS | 8 endpoint diuji |

### 4.4 Stok — PASS

| Test | Skenario / expected | Actual | Status | Evidence |
|---|---|---|---|---|
| `StockApiTest::test_admin_can_adjust_stock_and_movement_is_recorded` | Adjustment + movement | Movement `adjustment`, `sale_id=NULL`, note | PASS | Suite final |
| `StockApiTest::test_adjustment_resulting_in_negative_stock_is_rejected_without_write` | Hasil negatif → ditolak | Tidak ada write | PASS | Suite final |
| `StockApiTest::test_kasir_cannot_adjust_stock` | Kasir adjustment → `403` | `403` | PASS | Suite final |
| `StockApiTest::test_stock_history_returns_movements_for_one_product` | Riwayat per produk | Data benar | PASS | Suite final |
| `StockEndpointAuditTest::test_adjustment_rejects_zero_quantity_with_a_clear_message` | Qty 0 → `422` | Pesan jelas, stok tetap | PASS | Suite final |
| `StockEndpointAuditTest::test_adjustment_requires_a_non_empty_note` | Note kosong → `422` | `422` | PASS | Suite final |
| `StockEndpointAuditTest::test_negative_adjustment_exactly_to_zero_is_allowed_and_recorded` | Adjustment tepat ke 0 | Diizinkan, tercatat | PASS | Suite final |
| `StockEndpointAuditTest::test_adjustment_beyond_available_stock_is_atomic_and_logged_as_failure` | Adjustment melebihi stok | Ditolak, atomik, log | PASS | Suite final |
| `StockEndpointAuditTest::test_stock_history_for_missing_product_returns_404` | Produk tidak ada → `404` | `404` | PASS | Suite final |
| `StockEndpointAuditTest::test_sale_movement_history_includes_the_invoice_reference` | Movement penjualan punya invoice | Referensi benar | PASS | Suite final |
| `StockEndpointAuditTest::test_stock_movement_report_shape_contains_stock_after_and_timestamps` | Shape laporan movement | `stock_after` + timestamp | PASS | Suite final |
| `AuditCoverageGapTest::test_stock_movement_report_applies_the_requested_date_range` | Filter tanggal laporan movement | Hanya movement dalam rentang | PASS | Test audit baru |

### 4.5 Penjualan, Total, Rollback, Locking — PASS

| Test | Skenario / expected | Actual | Status | Evidence |
|---|---|---|---|---|
| `SaleApiTest::test_five_item_scenario_with_item_four_out_of_stock_rolls_back_everything` | 5 item, item 4 stok 0 → `409`, tidak ada write | `409`, stok A-E tetap, 0 sales/items/movements | PASS | Bukti rollback kritis |
| `SaleApiTest::test_successful_five_item_sale_calculates_totals_snapshots_and_movements` | 5 item cukup → total/snapshot/movement | `201`, total benar, 5 movement | PASS | Suite final |
| `SaleApiTest::test_price_from_frontend_is_ignored` | Harga frontend dimanipulasi | Total dari DB | PASS | Suite final |
| `SaleApiTest::test_duplicate_product_quantities_are_aggregated` | Produk sama beberapa baris | Qty digabung | PASS | Suite final |
| `SaleApiTest::test_insufficient_payment_is_rejected_without_any_write` | Bayar kurang → `422` | Tidak ada write | PASS | Suite final |
| `SaleApiTest::test_inactive_product_cannot_be_sold` | Produk nonaktif → ditolak | Ditolak | PASS | Suite final |
| `SaleApiTest::test_kasir_can_view_sale_history_and_detail` | Riwayat + detail | Data benar | PASS | Suite final |
| `SaleApiTest::test_empty_cart_is_rejected` | `items` kosong → `422` | `422` | PASS | Suite final |
| `SaleApiTest::test_idempotency_key_returns_same_sale_without_double_deduction` | Retry key sama | Sale sama, stok tidak dobel | PASS | Suite final |
| `SaleApiTest::test_quantity_exceeding_stock_is_rejected_and_no_data_written` | Qty > stok | Ditolak tanpa write | PASS | Suite final |
| `SaleEndpointAuditTest::test_sale_validation_rejects_missing_or_invalid_payload_fields` | Payload invalid → `422` | `422` | PASS | Suite final |
| `SaleEndpointAuditTest::test_more_than_twenty_items_is_rejected_without_any_write` | >20 item → `422` + pesan Indonesia | `422`, pesan batas 20 item | PASS | Suite final; `tests/Feature/SaleEndpointAuditTest.php` diperbarui |
| `SaleEndpointAuditTest::test_decimal_prices_are_totaled_in_cents_without_float_drift` | Harga desimal | Total tanpa drift | PASS | Suite final |
| `SaleEndpointAuditTest::test_exact_payment_is_accepted_with_zero_change` | Bayar pas | `change=0` | PASS | Suite final |
| `SaleEndpointAuditTest::test_reusing_an_idempotency_key_with_different_items_returns_409_and_does_not_deduct_twice` | Key sama, item beda → `409` | `409`, tidak dobel | PASS | Suite final |
| `SaleEndpointAuditTest::test_idempotency_key_is_scoped_per_kasir` | Key sama kasir beda | Sale terpisah sesuai scope | PASS | Suite final |
| `SaleEndpointAuditTest::test_header_idempotency_key_takes_precedence_over_body_key` | Header vs body | Header menang | PASS | Suite final |
| `SaleEndpointAuditTest::test_invoice_collision_is_retried_without_duplicating_the_sale` | Bentrok invoice | Retry tanpa duplikasi | PASS | Suite final |
| `SaleEndpointAuditTest::test_sale_history_filters_by_date_and_show_missing_sale_returns_404` | Filter tanggal + sale tidak ada | Filter benar; `404` | PASS | Baseline failure sekarang lulus |
| `SaleIntegrationTest::test_five_item_atomic_checkout_persists_sale_items_and_movements_together` | Checkout atomik | Header/item/movement konsisten | PASS | Suite final |
| `SaleIntegrationTest::test_detail_save_failure_rolls_back_entire_sale` | Gagal simpan detail | Rollback penuh | PASS | Bukti atomicity |
| `SaleConcurrencyTest::test_real_http_login_and_authenticated_read_smoke` | HTTP nyata login/read | `200` | PASS | `artisan serve` |
| `SaleConcurrencyTest::test_real_http_crud_checkout_reports_and_logout_flow` | HTTP nyata CRUD → checkout → laporan → logout | Semua status sesuai | PASS | Test integrasi baru |
| `SaleConcurrencyTest::test_two_kasir_buy_last_stock_concurrently_only_one_commits` | Dua kasir stok 1 | `[201,409]`, stok 0, 1 sale | PASS | Dua proses PHP paralel |
| `SaleConcurrencyTest::test_duplicate_idempotency_key_does_not_create_double_transaction` | Dua proses key sama | 1 sale, stok turun sekali | PASS | Dua proses PHP paralel |

### 4.6 Riwayat dan Laporan — PASS

| Test | Skenario / expected | Actual | Status | Evidence |
|---|---|---|---|---|
| `ReportApiTest::test_admin_can_view_period_sales_report` | Laporan periode | Ringkasan + omzet benar | PASS | Suite final |
| `ReportApiTest::test_admin_can_view_daily_sales_report` | Laporan harian | Data hari itu | PASS | Suite final |
| `ReportApiTest::test_admin_can_view_top_products_report` | Top products | Ranking/quantity/revenue | PASS | Suite final |
| `ReportApiTest::test_admin_can_view_stock_movement_report_filtered_by_product` | Mutasi stok per produk | Terfilter | PASS | Suite final |
| `ReportApiTest::test_kasir_cannot_access_all_report_endpoints` | Kasir ke laporan | `403` | PASS | Suite final |
| `ReportEndpointAuditTest::test_application_and_reports_use_the_indonesian_timezone` | Timezone Asia/Jakarta | Tanggal benar | PASS | Suite final |
| `ReportEndpointAuditTest::test_sales_report_rejects_invalid_dates_and_reversed_ranges` | Tanggal invalid/rentang terbalik → `422` | `422` | PASS | Suite final |
| `ReportEndpointAuditTest::test_cleared_date_inputs_are_treated_as_absent` | `from=&to=` dianggap absen | `200` | PASS | Baseline failure sekarang lulus |
| `ReportEndpointAuditTest::test_top_products_limit_must_be_between_one_and_fifty` | Limit invalid → `422` | `422` | PASS | Suite final |
| `ReportEndpointAuditTest::test_stock_movement_report_rejects_unknown_product` | Produk tidak ada → `422` | `422` | PASS | Suite final |
| `ReportEndpointAuditTest::test_daily_report_defaults_to_today_and_includes_only_that_day` | Default harian | Hanya hari ini | PASS | Suite final |
| `ReportEndpointAuditTest::test_period_report_calculates_summary_from_the_requested_range` | Omzet rentang | Σ total_amount | PASS | Suite final |
| `ReportEndpointAuditTest::test_stock_movement_report_without_product_filter_returns_all_movements` | Tanpa filter produk | Semua movement | PASS | Suite final |
| `AuditCoverageGapTest::test_all_report_endpoints_reject_malformed_date_filters` | Tanggal malformed di semua laporan → `422` | Semua `422` | PASS | Test audit baru |

### 4.7 Integritas Database dan Constraint — PASS

| Test | Skenario / expected | Actual | Status | Evidence |
|---|---|---|---|---|
| `DatabaseConstraintAuditTest::test_database_rejects_negative_product_price_and_stock` | CHECK harga/stok negatif | Ditolak DB | PASS | MariaDB nyata |
| `DatabaseConstraintAuditTest::test_database_rejects_product_with_unknown_category` | FK kategori | Ditolak DB | PASS | MariaDB nyata |
| `DatabaseConstraintAuditTest::test_database_rejects_duplicate_product_sku_and_category_name` | UNIQUE SKU/nama | Ditolak DB | PASS | MariaDB nyata |
| `DatabaseConstraintAuditTest::test_database_rejects_inconsistent_sale_amounts` | CHECK total/paid/change | Ditolak DB | PASS | MariaDB nyata |
| `DatabaseConstraintAuditTest::test_database_rejects_sale_item_subtotal_that_does_not_match_price_times_quantity` | Konsistensi subtotal | Ditolak DB | PASS | MariaDB nyata |
| `DatabaseConstraintAuditTest::test_database_rejects_adjustment_movement_without_note` | Adjustment wajib note | Ditolak DB | PASS | MariaDB nyata |

### 4.8 Frontend dan Integrasi End-to-End — PASS (dengan batasan browser E2E)

| Pemeriksaan | Skenario / expected | Actual | Status | Evidence |
|---|---|---|---|---|
| Build produksi | Vue/Vite/Tailwind dapat dibangun | 102 modul, manifest + asset dibuat | PASS | `npm run build` |
| Routing/guard | Login, dashboard, POS, riwayat, laporan; role admin untuk halaman admin | Route dan guard terpasang | PASS | `resources/js/router/index.js` |
| API client | Token Bearer, `401` redirect, pesan validasi | Terpasang di `resources/js/api/client.js` | PASS | Inspeksi kode |
| POS | Katalog aktif, cart, checkout, struk, idempotency retry, perbandingan bayar cent-precise | Terhubung ke `/api/sales`; cart tidak dikosongkan saat gagal; bayar dibandingkan integer cents | PASS | Inspeksi `PosPage.vue`; build |
| Riwayat/laporan | Filter tanggal mengirim param hanya jika terisi; periode default bulan berjalan; mutasi stok filter produk | Tidak mengirim field kosong; `from=monthStartDate()`; filter produk mutasi stok ditambah | PASS | Inspeksi `TransactionsPage.vue`/`ReportsPage.vue`; build |
| Integrasi HTTP nyata | Login → CRUD → stok → checkout → laporan → logout | Semua status sesuai | PASS | `SaleConcurrencyTest::test_real_http_crud_checkout_reports_and_logout_flow` |
| Browser E2E | Klik setiap tombol di browser | Tidak dijalankan; tidak ada Dusk/browser automation di proyek | **Tidak dinilai** | Batasan audit |

Catatan: perbaikan frontend (toast error, integer cents, qty input, filter/default laporan, validasi sesi) diverifikasi lewat `npm run build` dan inspeksi wiring; proyek tidak memiliki unit test JavaScript atau browser E2E, sehingga perilaku klik-nyata belum dinilai otomatis.

### 4.9 Smoke Test — PASS

| Test | Skenario / expected | Actual | Status | Evidence |
|---|---|---|---|---|
| `ExampleTest::test_the_application_returns_a_successful_response` | Root aplikasi merespons sukses | `200` | PASS | Suite final |
| `Tests\Unit\ExampleTest::test_that_true_is_true` | Unit smoke | Lulus | PASS | Suite final |

---

## 5. Bukti Perintah

```text
php artisan test --compact
→ 101 tests, 101 passed, 0 failed, 683 assertions

php artisan test --compact tests/Feature/SaleApiTest.php tests/Feature/SaleIntegrationTest.php tests/Feature/SaleConcurrencyTest.php
→ 16 tests, 16 passed, 144 assertions

vendor/bin/phpunit --list-tests
→ 101 test terdaftar

npm run build
→ vite v8.4.0, 102 modules transformed, built in 1.55s
→ public/build/manifest.json dan asset produksi dibuat

vendor/bin/pint --format agent <file yang diubah>
→ passed
```

Catatan: `vendor/bin/pint --dirty --format agent` tidak dapat dijalankan karena direktori ini bukan repository Git. Formatter dijalankan eksplisit pada file yang diubah.

---

## 6. Kesimpulan PASS/FAIL

| Area | Status |
|---|---|
| Autentikasi | PASS |
| Otorisasi per peran | PASS |
| CRUD kategori | PASS |
| CRUD produk | PASS |
| Koreksi dan riwayat stok | PASS |
| Transaksi penjualan multi-item | PASS |
| Perhitungan total, pembayaran, kembalian | PASS |
| Pengurangan stok otomatis | PASS |
| Riwayat dan laporan | PASS |
| Rollback multi-item | PASS |
| Race condition dua kasir | PASS |
| Idempotency | PASS |
| Konsistensi respons/error | PASS |
| Constraint database | PASS |
| Integrasi frontend/backend (build + wiring + HTTP) | PASS |
| Browser E2E klik tombol | Tidak dinilai (tidak ada Dusk/browser automation) |

**Kesimpulan: sistem PASS untuk seluruh kriteria yang dapat diuji dengan stack proyek saat ini. Tidak ada test yang dihapus, dilewati, atau di-mock untuk klaim integrasi.**

---

## 7. Finalisasi Deliverable (2026-12-04)

| Deliverable | Status | Bukti |
|---|---|---|
| Repository kode (frontend/backend/database) | Lulus | Build Vite sukses; API + MySQL nyata; test 101/101 |
| Dokumentasi markdown wajib | Lulus | `README.md`, `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, `TASKS.md` |
| Bukti pengujian | Lulus | Tabel PASS/FAIL di laporan ini + `FINAL_REPORT.md` |
| Demonstrasi final | Siap | Urutan demo dan skenario ada di `FINAL_REPORT.md` Bagian 9 |
| Audit akhir acceptance criteria | Lulus | Pemetaan AC-01 s.d. AC-15 di `FINAL_REPORT.md` Bagian 7 |
| Konfigurasi rahasia | Lulus | `.env` di `.gitignore`; `.env.example` tanpa secret; `public/hot` di `.gitignore` |
