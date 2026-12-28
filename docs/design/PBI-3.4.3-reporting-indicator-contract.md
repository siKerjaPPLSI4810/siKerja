# PBI 3.4.3 — Kontrak indikator pelaporan gaji

## Tujuan dan acceptance criteria

KF-15 membantu Admin Pemerintah melihat perusahaan yang telah atau belum memiliki laporan pembayaran gaji. Laporan harus tampil per perusahaan, periode, dan status. Penanda laporan belum masuk harus berfungsi pada cakupan yang dapat ditentukan. Dokumen ini menetapkan kontrak evaluator Task 3.4.3.2. Integrasi API, tampilan, dan penanda dilakukan pada task berikutnya.

## Sumber data dan batasan repository

| Sumber | Data yang dipakai |
|---|---|
| `company_profiles` dan `CompanyProfile` | Identitas perusahaan dan nama tampilan. |
| `hired_workers` dan `HiredWorker` | ID record kerja, perusahaan, tanggal mulai, dan status kerja terkini. Skema belum memiliki tanggal akhir efektif atau riwayat status. |
| `salary_reports` dan `SalaryReport` | ID record laporan, referensi record kerja dan perusahaan, bulan, tahun, tanggal pembayaran yang dilaporkan, serta status konfirmasi. Bukti pembayaran opsional. |
| `CompanySalaryReportController::store` | Memvalidasi bulan 1–12 dan tahun 2020–2035, membatasi pekerja ke perusahaan, memeriksa duplikasi sebelum insert, dan mengisi konfirmasi awal `pending`. |
| `CompanyWorkerController::updateStatus` | Menyimpan status terkini pada record kerja. Tanggal efektif perubahan tidak dicatat. |

Rujukan: `database/migrations/2026_11_06_073058_create_sikerja_table.php:32–45, 118–144`, `app/Models/SalaryReport.php:21–42, 71–85`, `app/Http/Controllers/Company/CompanySalaryReportController.php:155–222`, dan `app/Http/Controllers/Company/CompanyWorkerController.php:186–205`. FK perusahaan dan pekerja terpisah, dan skema tidak memiliki unique gabungan pekerja–periode. Controller saja belum menjamin integritas pada semua jalur tulis.

## Aturan teknis yang ditetapkan

- Kunci kelompok adalah `company_profile_id + period_year + period_month`. Bulan 1–12 dan tahun 2020–2035 mengikuti batas awal produsen. `payment_date` menyatakan tanggal pembayaran yang dilaporkan. `created_at` dan `updated_at` adalah timestamp record. `start_date` adalah awal hubungan kerja. Periode ditentukan hanya oleh bulan dan tahun laporan.
- Default daftar aktual adalah semua periode. Urutkan tahun menurun, bulan menurun, nama perusahaan, lalu ID perusahaan. Validasi periode, filter, grouping, dan pagination menjadi tanggung jawab task integrasi.
- **R** adalah kumpulan record laporan yang dapat diatribusikan secara konsisten ke kelompok. Masing-masing record menyumbang satu ID pekerja ke input, termasuk ketika beberapa record merujuk ID pekerja yang sama.
- **D** adalah himpunan ID unik dari R. Unitnya `hired_workers.id`. Orang dengan dua record kerja berbeda dapat menyumbang dua unit.
- **E** adalah himpunan ID record kerja yang diharapkan memiliki laporan. Pemanggil menyediakan E secara eksplisit. `null` berarti populasi tidak diketahui. `[]` berarti cakupan telah dinilai dan kosong.
- Laporan pekerja di luar E tetap masuk R dan D. Cakupan menggunakan irisan E dan D sehingga missing tidak berkurang dan persentase tidak melebihi 100%.

### Status keberadaan laporan

| Key | Label | Aturan |
|---|---|---|
| `recorded` | Laporan tercatat | R memuat minimal satu record yang dapat diatribusikan, termasuk bila pencocokan keseluruhan tidak andal. |
| `not_recorded` | Laporan belum tercatat | R kosong, E diketahui dan tidak kosong, serta pencocokan andal. |
| `unavailable` | Status tidak tersedia | R kosong dan syarat untuk `not_recorded` belum terpenuhi. |

### Status kelengkapan

| Key | Aturan |
|---|---|
| `complete` | E diketahui, nonkosong, pencocokan andal, dan semua anggota tercakup. |
| `partial` | E diketahui, nonkosong, pencocokan andal, dan hanya sebagian anggota tercakup. |
| `none` | E diketahui, nonkosong, pencocokan andal, dan tidak ada anggota yang tercakup. |
| `unavailable` | E tidak diketahui atau pencocokan tidak andal. |
| `not_required` | E diketahui kosong dan pencocokan andal. Status ini berlaku pada cakupan populasi yang diberikan. |

### Konfirmasi pekerja

`pending` berarti menunggu konfirmasi, `sesuai` dan `tidak_sesuai` adalah nilai konfirmasi yang tersimpan. Jika ditampilkan nanti, nilai kosong atau asing memakai `unavailable`. Evaluator menerima ID saja. Konfirmasi, bukti, kesesuaian upah, dan pembayaran aktual memiliki arti terpisah dari keberadaan atau kelengkapan laporan.

## Kebijakan produk yang masih berupa usulan

| Pendekatan | Cakupan dan batasan |
|---|---|
| **A — Existing Reports** | Dasar baca laporan aktual untuk periode berjalan dan historis. E tetap tidak diketahui jika sumber kewajiban belum tersedia. |
| **B — Current Employment Snapshot** | Kandidatnya record kerja `aktif` dengan `start_date` sudah tercapai pada tanggal pemeriksaan, untuk satu bulan berjalan yang dipilih eksplisit. Zona waktu usulan `Asia/Jakarta`. B perlu persetujuan sebelum diaktifkan. Snapshot tidak diterapkan pada periode historis atau mendatang. |
| **C — Historical Reporting Population** | Ditunda. Membutuhkan sumber kewajiban per periode, atau tanggal efektif dan riwayat kerja yang memadai. |

Pada B, status `cuti`, `selesai`, dan `phk` belum cukup untuk menetapkan kewajiban sepanjang bulan. Konfirmasikan perlakuan cuti serta pekerja yang masuk/keluar di tengah bulan, kelengkapan roster, zona waktu, cakupan akses wilayah, kebutuhan indikator perlu ditinjau, dan jangkauan historis. Indikator ini tidak menetapkan tenggat atau kewajiban hukum dan tidak menyimpulkan gagal bayar.

## Kontrak evaluator

`App\Services\SalaryReportIndicatorEvaluator::evaluate(array $reportedWorkerIds, ?array $expectedWorkerIds, bool $matchingReliable, array $dataQualityFlags = []): array` menerima satu kelompok yang sudah disiapkan. Berikan list integer positif tanpa casting dari input HTTP. List laporan memuat satu ID per record sumber yang berbeda. List E menerima ID berulang dan melakukan deduplikasi. Flag harus berupa list kode yang dikenal. Bentuk list, ID, dan kode yang tidak valid ditolak dengan `InvalidArgumentException`. Tipe argumen yang salah ditolak oleh signature PHP, dengan strict typing pada pemanggil untuk mencegah koersi skalar.

Pemanggil menentukan `matchingReliable` berdasarkan hasil pemeriksaan atribusi. Flag dibawa sebagai metadata dan tidak mengubah nilai boolean tersebut secara implisit. Evaluator menggunakan input saja dan tidak mengembalikan ID pekerja atau atribut individu.

| Atribut hasil | Tipe | Unit dan aturan |
|---|---|---|
| `report_existence_status` | string non-null | Key keberadaan. |
| `recorded_report_count` | int non-null | Jumlah record, yaitu ukuran R. |
| `distinct_reported_worker_count` | int non-null | Jumlah record kerja unik, yaitu ukuran D. |
| `expected_worker_count` | int atau null | Ukuran E, termasuk jika diketahui secara independen saat pencocokan tidak andal. |
| `covered_worker_count` | int atau null | Ukuran irisan E dan D. Null jika E tidak diketahui atau pencocokan tidak andal. |
| `missing_worker_count` | int atau null | Ukuran selisih E terhadap D. Syarat sama dengan hitungan tercakup. |
| `reporting_completeness_status` | string non-null | Key kelengkapan. |
| `completeness_percentage` | float atau null | `100 × covered / expected` tanpa pembulatan UI. Null jika denominator kosong/tidak diketahui atau pencocokan tidak andal. |
| `data_quality_flags` | list string | Flag unik dalam urutan kemunculan. Duplikasi record pekerja menghasilkan `duplicate_worker_period`. |

Jika E kosong dan pencocokan andal, expected, covered, dan missing semuanya nol. Jika E tidak diketahui, ketiganya null. Jika pencocokan tidak andal, covered dan missing null, sementara jumlah record, jumlah pekerja unik, dan ukuran E yang diketahui tetap tersedia.

### Kualitas data

| Kode atau kondisi | Perlakuan |
|---|---|
| `company_mismatch` | Query mengeluarkan record dari R pada kedua atribusi dan menandai pencocokan tidak andal pada kelompok terdampak. |
| `missing_worker_reference` | Query mengeluarkan record dari R dan menahan kesimpulan negatif bila atribusi tidak andal. |
| `invalid_period` | Query mengeluarkan record dari agregasi periode. Timestamp tidak mengubah periode record tersebut. |
| `duplicate_worker_period` | Evaluator mendeteksi lebih dari satu record untuk ID pekerja yang sama. Hitung semua record di R, satu ID di D, dan maksimal satu kontribusi cakupan. |
| `period_before_employment` | Query dapat mempertahankan record yang dapat diatribusikan. Jangan memasukkan pekerja ke E bila masa kerja belum dimulai pada periode tersebut. |
| `unknown_confirmation` | Konfirmasi memakai fallback bila diperlukan. Keberadaan laporan tetap dihitung. |
| Bukti kosong | Bukti bersifat opsional dan tidak menghasilkan flag otomatis. |

### Matriks keputusan

Angka berikut merupakan fixture analitis. Tanda `—` berarti null.

| Skenario | Keberadaan | Kelengkapan | Record | Unik | Expected | Covered | Missing | % |
|---|---|---|---:|---:|---:|---:|---:|---:|
| Sepuluh dari sepuluh tercakup | recorded | complete | 10 | 10 | 10 | 10 | 0 | 100 |
| Tujuh dari sepuluh tercakup | recorded | partial | 7 | 7 | 10 | 7 | 3 | 70 |
| Sepuluh diharapkan tanpa laporan | not_recorded | none | 0 | 0 | 10 | 0 | 10 | 0 |
| Populasi tidak diketahui, ada laporan | recorded | unavailable | 1 | 1 | — | — | — | — |
| Populasi tidak diketahui, tanpa laporan | unavailable | unavailable | 0 | 0 | — | — | — | — |
| Populasi diketahui kosong, tanpa laporan | unavailable | not_required | 0 | 0 | 0 | 0 | 0 | — |
| Dua record untuk satu pekerja yang diharapkan | recorded | complete | 2 | 1 | 1 | 1 | 0 | 100 |
| Tujuh anggota dan satu pekerja luar E dilaporkan | recorded | partial | 8 | 8 | 10 | 7 | 3 | 70 |
| Pencocokan tidak andal, tanpa laporan teratribusi | unavailable | unavailable | 0 | 0 | 1 | — | — | — |
| Pencocokan tidak andal, ada laporan teratribusi | recorded | unavailable | 1 | 1 | 1 | — | — | — |
| Ada laporan, populasi diketahui kosong | recorded | not_required | 1 | 1 | 0 | 0 | 0 | — |
| E memuat ID berulang, satu dari dua ID unik tercakup | recorded | partial | 1 | 1 | 2 | 1 | 1 | 50 |

## Integrasi task berikutnya

3.4.3.3 menyiapkan laporan teratribusi per kelompok untuk API. 3.4.3.4 menampilkan laporan tersebut di Blade. 3.4.3.5 menyediakan snapshot dan penanda review di balik konfigurasi yang nonaktif secara default. Verifikasi keseluruhan PBI tetap berada pada 3.4.3.6.

## Implementasi teknis Task 3.4.3.5

### Aktivasi dan cakupan produk

`config/salary_report_monitoring.php` memiliki dua capability independen. Keduanya default `false`. Pengujian mengaktifkan capability dengan `config()` hanya dalam aplikasi tes. Implementasi teknis ini belum mendapat persetujuan aktivasi produk.

| Config | Environment | Default |
|---|---|---|
| `snapshot_enabled` | `SALARY_REPORT_SNAPSHOT_ENABLED` | `false` |
| `review_indicator_enabled` | `SALARY_REPORT_REVIEW_INDICATOR_ENABLED` | `false` |

Setelah persetujuan, pengelola dapat menetapkan environment variable yang disetujui ke `true`, lalu memuat ulang konfigurasi deployment. Jika config cache dipakai, bangun ulang dengan `php artisan config:cache`. Untuk menonaktifkan kembali, set `false` atau hapus nilai override, lalu bangun ulang cache yang digunakan. Pada instalasi tanpa config cache, muat ulang proses yang menyimpan konfigurasi jika diperlukan. Tidak ada pengaturan UI untuk mengubah capability.

- **Approach A** tetap default. `population_scope` kosong berarti `existing_reports`, dengan default status `recorded` dan metrik populasi `null`.
- **Approach B** memerlukan flag server dan `population_scope=current_snapshot` dengan bulan dan tahun berjalan eksplisit. Satu `as_of` dibekukan pada objek kebijakan request dengan zona `Asia/Jakarta`. Snapshot memakai tanggal lokal tersebut pada validasi dan query. Scope historis dan mendatang mendapat 422 jika snapshot diminta.
- **Approach C** ditunda. Record kerja hanya memiliki keadaan terkini dan tanggal mulai. Tanggal akhir efektif, riwayat status, dan verifikasi kelengkapan roster belum tersedia.

### Kandidat kebijakan populasi

Unit populasi adalah `hired_workers.id`. Status `aktif` dengan tanggal mulai valid dan sudah tercapai masuk cakupan, termasuk jika mulai tepat hari pemeriksaan. Tanggal mulai setelah pemeriksaan serta status `cuti`, `selesai`, dan `phk` berada di luar snapshot aktif. Status asing atau tanggal invalid yang membuat keanggotaan tidak pasti menjadikan E `null` pada kelompok terdampak. E kosong berarti populasi snapshot dapat dievaluasi dan hasilnya kosong. Perusahaan tanpa dasar roster kandidat atau laporan tidak membentuk kelompok.

Batas tersebut menjelaskan record kerja aktif yang tercatat dalam sistem saat pemeriksaan. Kewajiban sepanjang bulan, hak atas upah, tenggat, dan pembayaran aktual memerlukan dasar tersendiri.

### Query, pemblokir, dan paritas

Cabang snapshot menggabungkan fakta laporan, roster, dan anomali dengan `UNION ALL`, lalu mengagregasikannya ke satu tuple per perusahaan pada periode snapshot. Mismatch dan orphan ditahan sebelum filter status. Mismatch dapat memengaruhi sisi perusahaan laporan dan pekerja. Periode invalid memblokir penanda jika bagian periode yang valid belum menyingkirkan bulan snapshot. Record invalid tidak dipindahkan ke bulan lain. Roster ambigu menahan E secara terpisah dari keandalan atribusi laporan.

Proyeksi SQL menghasilkan `recorded` jika R positif, `not_recorded` jika R kosong, E diketahui nonkosong, dan atribusi andal, atau `unavailable` pada kondisi lain. Count serta page memakai proyeksi yang sama. Batch laporan cocok dengan tuple persis dan batch roster dibatasi ke perusahaan halaman pada satu periode snapshot. Evaluator existing menentukan hasil final. Service membandingkan jumlah laporan, hitungan dan ambiguitas roster, serta status proyeksi dengan hasil batch/evaluator. Ketidaksesuaian menghasilkan kegagalan baca yang disanitasi.

Query menggunakan satu transaksi baca tanpa lock baris. Fixture SQLite mengukur empat query data untuk Approach A pada satu dan dua kelompok. Snapshot juga memakai empat query pada variasi halaman hingga empat kelompok dan filter status, termasuk data yang memiliki blocker. Fakta kualitas snapshot masuk ke dalam SQL count dan page sehingga tidak memerlukan probe terpisah pada cabang tersebut. Biaya produksi, MySQL, dan penulis paralel belum diukur.

### API dan Blade

Default status API tetap `recorded` pada kedua scope. Snapshot menerima `all`, `recorded`, `not_recorded`, dan `unavailable`. `all` menghapus predikat status, tanpa mengubah status item. Scope lain tetap membatasi status pada `recorded`. Validasi tidak sah mendapat HTML 422 langsung pada web biasa dan JSON 422 pada API.

Envelope JSON dan allowlist item dipertahankan. Metadata snapshot menambah `snapshot_assessment_available`, `as_of`, `timezone`, `scope_period`, dan `included_employment_statuses`. `obligation_assessment_available` tetap `false`. Capability review yang aktif diinformasikan melalui metadata scope.

Blade menampilkan kontrol snapshot hanya saat capability aktif. Admin memilih scope dan periode, lalu dapat memilih semua status pada hasil snapshot. Filter yang tidak kompatibel mendapat validasi dan Reset filter kembali ke laporan aktual. Tabel menyajikan jumlah record laporan dan keterangan cakupan record kerja secara terpisah. Nilai cakupan yang tidak diketahui ditampilkan sebagai belum dapat dinilai.

Badge **Perlu ditinjau** memakai allowlist `company_mismatch`, `missing_worker_reference`, `duplicate_worker_period`, `period_before_employment`, `unknown_confirmation`, dan `invalid_period` yang relevan dengan snapshot. Label kualitas tetap tampil saat badge dinonaktifkan. Status `not_recorded`, konfirmasi `tidak_sesuai`, dan bukti kosong tidak otomatis memicu badge.

### Verifikasi dan keputusan terbuka

Suite snapshot membekukan jam pada batas Jakarta, menguji default capability, validasi scope, populasi kosong dan ambigu, penanda negatif, blocker dua sisi, paritas sebelum pagination, query batch, review, dan respons error. Suite terarah fitur serta evaluator lulus **98 tes dan 969 assertions** pada PHP 8.4 dan SQLite in-memory. Suite gabungan yang mencakup regresi Company Inspection dan Company Verification Monitoring lulus **157 tes dan 1.626 assertions**.

Product Owner atau kelompok masih perlu menyetujui aktivasi, definisi roster aktif, perlakuan cuti dan pekerja yang masuk atau keluar, kelengkapan roster, pemicu review, perlakuan record periode invalid, cakupan wilayah, dan kebutuhan penilaian historis.

## Verifikasi integrasi Task 3.4.3.6

`GovernmentSalaryReportMonitoringIntegrationTest` memakai SQLite in-memory, migration produksi yang relevan, akun sintetis, dan waktu beku di Asia/Jakarta. Snapshot diaktifkan hanya melalui config aplikasi tes. Approach A tetap menjadi default produk.

| Bukti | Hasil |
|---|---|
| Pencatatan pekerja melalui `company.workers.store` | Record kerja tersimpan dengan FK perusahaan, lamaran, dan profil pencari kerja yang benar. Posisi, tanggal mulai, dan status sesuai input. |
| Pelaporan melalui `company.salaries.store` | FK pekerja dan perusahaan konsisten. Periode yang diminta tetap tersimpan ketika bulan tanggal pembayaran berbeda. Bukti opsional dapat kosong dan konfirmasi awal tetap `pending`. |
| Transisi snapshot | Sebelum POST, kelompok berstatus `not_recorded`, dengan expected 1, covered 0, dan missing 1. Sesudah POST, status `recorded`, covered 1, dan missing 0. Kelompok keluar dari filter negatif, tampil pada filter tercatat serta Approach A, dan badge Blade mengikuti hasil evaluator. |
| Perubahan melalui `company.workers.status.update` | PATCH dari aktif ke cuti mengeluarkan pekerja dari snapshot aktif. Laporan tetap `recorded`. Cakupan menjadi `not_required` untuk roster yang diketahui kosong. Laporan historis tetap dikelompokkan menurut periode tersimpan dan expected historis tetap `null`. |
| Perlindungan lintas perusahaan dan duplikasi | POST pencatatan lamaran lintas perusahaan mendapat 403. POST laporan dengan pekerja perusahaan lain mendapat 404 tanpa insert. Pengiriman berulang berurutan ditolak dan hitungan monitoring tetap satu. Perlombaan antar-request belum diuji. |
| Paritas API dan Blade | Fixture campuran pada halaman nonawal membuktikan paritas identitas kelompok, periode, status, hitungan, flag, scope, `as_of`, filter, urutan, dan metadata pagination. Kedua route memakai link masing-masing dengan parameter tervalidasi. |
| Privasi dan baca-saja | Tes memeriksa allowlist item, data sensitif sintetis, kode anomali, header privat, dan ketiadaan perubahan row pekerja dan laporan setelah GET. Regresi existing tetap memeriksa otorisasi, escaping, error generik, dan filter literal. |

Tes produsen menemukan defect SQLite pada pembacaan roster. Eloquent menyimpan cast tanggal `start_date` sebagai timestamp tengah malam, sementara query snapshot sebelumnya mengharuskan string tanggal saja. Record aktif yang dibuat melalui POST dapat dianggap ambigu. Query monitoring kini menerima kedua bentuk tanggal valid dan membandingkan hari kalender dengan tanggal pemeriksaan. Fixture tanggal invalid tetap tertahan. Produsen, model, dan skema tidak diubah.

Run terarah akhir pada PHP 8.4.27 dan PHPUnit 12.5.40 lulus **4 tes integrasi / 358 assertions**, **102 tes PBI / 1.327 assertions**, dan **161 tes gabungan regresi Sprint 1 / 1.984 assertions**. Suite tersebut saling mencakup. Masing-masing mencatat 0 failed, warnings, dan skipped.

Regresi penuh melalui `C:\php84\php.exe artisan test --display-warnings --display-skipped` selesai dengan exit 0. Guard sebelum runner memverifikasi environment testing, SQLite `:memory:`, DB_URL kosong, konfigurasi tanpa cache, session/cache array, kedua capability nonaktif, dan batas memori 512M. Hasilnya **743 tes, 742 passed, 0 failed, 0 warnings dilaporkan, 1 skipped, 7.170 assertions, dan 152,431 detik**.

Warning temporary `.env` dari baseline tidak muncul pada ringkasan run ini. Log detail baseline tidak tersedia untuk pencocokan per identitas. Run langsung PHPUnit untuk `CompanyDocumentSecurityTest` mengonfirmasi skip `test_symlink_outside_root_is_rejected_when_platform_supports_links` (23 passed, 1 skipped). Cabang skip berlaku ketika OS tidak mengizinkan pembuatan symlink sintetis. Ini konsisten dengan dugaan skip Windows pada baseline. Durasi baseline dan run akhir belum diukur sebagai benchmark sebanding.

Empat query data tetap terukur pada fixture Approach A dan snapshot melalui suite regresi. Hasil ini belum mengukur latency produksi, memori kelompok besar, penulis paralel, atau kompatibilitas MySQL. UAT browser, persetujuan kebijakan, dan aktivasi produk tetap pending.
