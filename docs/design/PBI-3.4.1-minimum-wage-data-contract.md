
# Kontrak benchmark upah minimum PBI 3.4.1

Task 3.4.1.2 · Si-KERJA · KF-15

Sebagai Admin Pemerintah, saya ingin membandingkan gaji yang dilaporkan dengan standar yang berlaku agar mengetahui indikasi ketidaksesuaian.

| Acceptance criterion | Kontribusi Task 3.4.1.2 | Bukti teknis | Gap |
|---|---|---|---|
| AC 1. Perbandingan menurut lokasi dan periode tampil | Benchmark per wilayah, jenis, tahun, dan interval efektif | Migration, model, resolver, pengujian batas periode | Atribusi lokasi aktual, API, evaluator, dan UI |
| AC 2. Data tidak lengkap ditangani | Hasil `unavailable` untuk standar hilang, invalid, ambigu, atau belum terverifikasi | Unit dan storage tests | Penanganan laporan aktual dan penyajian alasan |
| AC 3. Penanda bersifat indikatif | Resolver menghasilkan referensi benchmark umum numerik | Basis nominal dan proyeksi hasil terbatas | Persetujuan kesebandingan nominal, evaluator dan label UI |

## Aturan teknis yang diimplementasikan

### Penyimpanan dan isolasi

`minimum_wage_benchmarks` adalah master benchmark pemerintah yang terpisah dari `regional_minimum_wages`. Query produsen perusahaan melihat kota/provinsi serta tahun tanpa memahami metadata benchmark. Tabel terpisah mencegah versi, tipe atau status kurasi baru memengaruhi snapshot perusahaan. `salary_reports.minimum_wage_snapshot` tetap menjadi data historis produsen dan tidak menjadi input resolver. Tidak ada backfill atau sinkronisasi.

| Grup | Kolom |
|---|---|
| Identitas | `id`, `wage_type`, `region_key`, `region_code_edition` |
| Wilayah | `province_code`, `province_name`, `city_code`, `city_name`, `administrative_region_type` |
| Benchmark | `year`, `amount` DECIMAL(15,2), `currency`, `amount_basis`, `effective_from`, `effective_until` |
| Provenance | `source_document_number`, `source_document_title`, `source_issuer`, `source_url`, `source_locator`, `document_enacted_at` |
| Kurasi | `verification_status`, `verified_at`, `verified_by`, `version`, `supersedes_id`, `created_at`, `updated_at` |

PK `id` dan unique `mwb_identity_unique` atas `(wage_type, region_key, effective_from, version)` ditegakkan DB. Semua komponen unique non-null. Prefiks unique mendukung lookup jenis/wilayah tanpa indeks duplikat. Self-FK `mwb_supersedes_fk` mengizinkan NULL dan membatasi penghapusan baris yang dirujuk. Relasi ini mencatat riwayat, sementara pemilihan tetap bergantung pada interval efektif terverifikasi. Kolom verifikasi dikecualikan dari mass assignment dan status default DB adalah `unverified`. Model menyediakan cast tanggal immutable, integer, dan `decimal:2`.

Forward migration hanya membuat master. Rollback hanya menghapus master dan isinya. Integritas substantif sumber, positivity, versi positif, validitas administratif, dan overlap memerlukan validasi di aplikasi atau proses publikasi. SQLite tidak menegakkan skala DECIMAL seperti MySQL dan dapat menyimpan angka sebagai REAL. Saat PDO mengembalikan REAL, resolver memeriksa representasi round-trip dengan `serialize_precision=-1`, lalu memvalidasi skala sebelum normalisasi. Presisi atau bentuk literal yang sudah hilang di DB tidak dapat dipulihkan. Penulis produksi harus memvalidasi nominal desimal mentah sebelum menyimpan. MySQL belum diverifikasi melalui pengujian.

### Wilayah dan location input

Kunci bersifat case-sensitive pada evaluasi dan disusun dari kode yang telah dikurasi, dengan awalan `province:<province_code>`, `city:<province_code>:<city_code>`, atau `regency:<province_code>:<city_code>`. Setiap kode merupakan string kanonik 1–32 karakter, memakai huruf kapital ASCII, angka, titik atau tanda hubung. Pertahankan leading zero. UMP memiliki kota NULL dan administratif `province`. UMK membutuhkan kode dan nama kabupaten/kota serta tipe `city` atau `regency`. Nama digunakan sebagai label. Caller bertanggung jawab memvalidasi relasi induk dan kode terhadap edisi kamus resmi. Resolver memeriksa konsistensi kunci dan field serta kesamaan `region_code_edition`. Tidak ada konversi antar edisi maupun pemetaan lokasi free text.

`MinimumWageResolver::resolve(array $location, int $month, int $year, string $wageType, iterable $candidates)` menerima konteks internal yang telah diatestasi. Kunci lokasi terdiri dari `region_key`, `region_code_edition`, `province_code`, `city_code`, dan `administrative_region_type`. `location_resolution_status=verified` memenuhi syarat hanya dengan `location_source=verified_employment_record`, `location_evidence_reference` terisi, serta `location_effective_from` dan `location_effective_until` yang membuktikan cakupan penuh bulan. Kedua batas harus eksplisit, dalam kalender yang sama dengan periode laporan. Kontrak mengandalkan caller internal tepercaya untuk menyatakan bukti tersebut. Kode wilayah atau nilai status saja tidak membuktikan penempatan.

Mode `UMP` secara eksplisit memproyeksikan lokasi terverifikasi ke provinsi induknya. Mode `UMK` memerlukan wilayah kabupaten/kota dari lokasi itu. `UMSP` dan `UMSK` menghasilkan `unsupported_wage_type`. Tidak ada fallback antarjenis, antardaerah atau antartahun. Candidate/proxy tertahan secara default dan belum memiliki opsi aktivasi.

### Nominal, verifikasi, dan interval

Basis tunggal `monthly_general_benchmark`, mata uang `IDR`. Nominal terpilih dikembalikan sebagai string desimal dengan dua digit pecahan. Resolver memeriksa atribut mentah sebelum cast Eloquent, menolak nol, negatif, skala di atas dua digit, representasi nonnumerik/scientific yang masih tampak pada masukan mentah, dan nilai di atas batas DECIMAL(15,2). Kesebandingan dengan `reported_amount` merupakan lingkup Task 3.4.1.4.

Benchmark terpilih memerlukan status `verified`, nomor, judul, penerbit, URL HTTPS, locator halaman/diktum/lampiran, tanggal penetapan, waktu verifikasi, serta referensi pemeriksa. `verified_by` adalah referensi internal stabil yang dipetakan ke identitas pemeriksa oleh pengelola kurasi, tanpa asumsi relasi ke akun `users`. Kehadiran string atau bentuk URL tidak membuktikan identitas, asal resmi, nominal, atau keberlakuan. Pemeriksa manusia yang berwenang melakukan verifikasi substantif. Status `unverified` dan `invalid` tidak dipilih. Resolver tidak mengakses jaringan.

Tahun laporan mengikuti batas produsen 2020–2035, bulan 1–12. Bandingkan interval bulan `[tanggal 1, tanggal 1 berikutnya)` dengan interval efektif `[effective_from, effective_until)`. Versi awal mensyaratkan tanggal akhir eksplisit. Awal dan akhir harus konsisten dengan tahun standar. Tanggal 1 Januari tahun berikutnya merupakan batas akhir eksklusif yang sah. Versi historis dapat dipilih dari intervalnya secara independen. `supersedes_id` tidak mengalahkan interval dan tanpa sendirinya tidak menyelesaikan konflik. Tak ada pilihan berdasarkan ID, versi, timestamp, atau nominal tertinggi. Duplikat relevan atau overlap tetap ditahan, termasuk konflik dari baris belum terverifikasi.

### Hasil, reason codes, dan retrieval

Hasil `resolved` memuat jenis, identitas wilayah, nominal, mata uang, basis, interval, status verifikasi, dan referensi sumber yang diproyeksikan eksplisit. Hasil `unavailable` membawa `amount: null` dan satu reason code. Identitas reviewer, foreign key internal dan koleksi kandidat tidak menjadi bagian kontrak.

| Prioritas | Kondisi / reason code |
|---|---|
| 1 | Lokasi tidak ada, ambigu, atau belum layak → `missing_work_location`, `ambiguous_work_location`, `unverified_location` |
| 2 | Bulan/tahun tidak valid → `invalid_report_period`. Setelah periode valid, cek cakupan bukti lokasi. |
| 3 | Tipe di luar cakupan → `unsupported_wage_type`. Mode UMK tanpa kabupaten/kota → `missing_work_location`. |
| 4 | Interval pada baris satu jenis/wilayah invalid, tanpa batas akhir, atau tidak konsisten dengan tahun deklarasi → `invalid_minimum_wage`. Tidak ada kandidat yang beririsan → `minimum_wage_not_found`. |
| 5 | Beberapa interval beririsan satu sama lain di bulan laporan → `ambiguous_minimum_wage`. Beberapa versi berurutan dalam satu bulan → `minimum_wage_period_change`. |
| 6 | Kandidat tunggal dengan identitas, nominal, basis, mata uang, versi atau status invalid → `invalid_minimum_wage`. Bukti verifikasi tidak lengkap → `unverified_minimum_wage`. Kandidat valid mencakup sebagian bulan saja → `minimum_wage_period_change`. |

Evaluasi tidak melakukan query atau perubahan data. Signature `candidates($wageType, $regionKey, $year)` dipertahankan, tetapi parameter tahun tidak lagi membatasi query. `candidatesForRegions($wageType, $regionKeys)` menjalankan bentuk batch untuk satu jenis. Filter tahun sebelumnya menyembunyikan kandidat yang efektif pada bulan laporan tetapi diberi tahun berbeda. Resolver sekarang membaca semua tahun pada pasangan jenis dan wilayah terkait. Hanya baris beda tahun dengan interval kalender valid, koheren dengan tahun deklarasinya, dan tidak beririsan yang dapat dilewati. Baris tahun lain dengan metadata tanggal invalid atau interval tak lengkap menahan hasil. Standar tahun lain tidak pernah menjadi fallback. Status verifikasi dan edisi tidak menyaring kandidat sebelum evaluasi konflik. Exception query diteruskan ke caller.

## API monitoring kesesuaian gaji (Task 3.4.1.3)

### Perilaku yang diimplementasikan

- `GET /pemerintah/api/monitoring-kesesuaian-gaji` bernama `government.salary-compliance-monitoring.api.index`. Middleware `web`, `auth`, dan `can:access-government` diikuti aktivasi fitur, grant nominal dan validasi scope, lalu validasi query dan pembacaan domain.
- Konfigurasi `salary_compliance_monitoring.enabled` default false. `SalaryComplianceAccessPolicy` default menolak seluruh grant. Grant terpercaya harus berisi daftar ID perusahaan positif yang tidak kosong, jenis yang dipilih server, dan mata uang laporan `IDR` dari kontrak akses. Scope yang tidak dapat diterjemahkan menjadi daftar perusahaan yang sah ditolak. Tidak ada parameter HTTP yang memberi hak atau mengubah scope.
- Scope SQL berlaku sebelum pencarian, grouping, count, sort, dan pagination. Populasi `attributable_recorded_worker_periods` berisi tuple worker, tahun, bulan dengan worker dan perusahaan valid serta perusahaan laporan sama dengan perusahaan worker. Status kerja saat ini tidak menyaring laporan historis. Urutan adalah tahun dan bulan turun, nama dan ID perusahaan, lalu ID worker naik.
- Query publik yang didukung hanya `q` (maksimum 255 karakter), `period_month` (1–12), `period_year` (2020–2035), `page` (1–100000, default 1), `per_page` (1–50, default 15). Filter bulan dan tahun dapat berdiri sendiri. Input array atau kunci di luar allowlist mendapat 422. Search menggunakan binding dengan escape literal `!`, `%`, `_`. Kapitalisasi dapat bergantung pada collation. Link pagination membawa filter yang tervalidasi.
- Ringkasan batch memakai tuple exact. Count hanya menghitung laporan yang lolos atribusi. Duplikat menahan nominal. Laporan mismatch pada tuple yang sama dengan kelompok valid menahan nominal dengan `report_attribution_unavailable`. Nominal dan jumlah baris mismatch tidak dibaca untuk proyeksi. Perubahan status tertahan tetap dapat memberi sinyal tentang keberadaan anomali lintas scope. Pemilik akses harus menyetujui pengungkapan ini sebelum aktivasi.
- Nominal laporan berasal dari atribut mentah `salary_reports.reported_amount`. Validasi memakai rentang produsen 1 sampai 999999999999.99, dengan skala maksimal dua, tanpa pembulatan. Input kosong atau null menghasilkan `missing_reported_amount`. Representasi invalid menghasilkan `invalid_reported_amount`. Hasil berupa string desimal atau null.
- Provider lokasi produksi mengembalikan tidak ada bukti. Provider internal batch menerima tuple yang diotorisasi dan mengembalikan daftar konteks per tuple. Beberapa bukti untuk satu tuple menghasilkan lokasi ambigu dan menahan benchmark. Tuple tak diminta atau struktur batch yang salah menghasilkan 503. Hanya bukti `verified_employment_record` dengan cakupan bulan lengkap dapat meminta kandidat. Lokasi profil dan lowongan tidak digunakan.
- Jenis adalah keputusan server. Satu query master per halaman membawa pasangan jenis dan kunci wilayah yang dideduplicasi, termasuk semua tahun, edisi, status, dan versi. Eloquent model diberikan kepada resolver. Batas operasional 5.000 kandidat per halaman diperiksa dengan mengambil satu baris tambahan. Jika terlampaui, kembalikan 503 tanpa menyajikan hasil dari kandidat yang terpotong.
- Resource mengembalikan `data`, `links`, dan `meta`. Field item adalah `company_name`, `period_month`, `period_year`, `period_label`, `reported_amount`, `currency`, `report_data_status`, `recorded_report_count`, `comparison_location`, `location_source`, `location_resolution_status`, `wage_type`, `minimum_wage_amount`, `standard_resolution_status`, `standard_effective_period`, `standard_source_reference`, dan `reason_codes`. Lokasi berisi kunci/edisi, kode provinsi, kode kota nullable, dan tipe administratif. Periode efektif berisi `from`/ `until`. Referensi berisi `issuer`, `document_number`, `url`, dan `locator`. Ketiga objek tersebut nullable. Alasan laporan mendahului alasan lokasi atau benchmark. Metadata memuat scope benchmark umum, tipe teknis, dan `comparison_available: false`. Proyeksi mengecualikan PII pekerja, reviewer, ID internal, referensi bukti lokasi, snapshot legacy, dan hasil evaluator.
- JSON error path khusus bekerja tanpa header Accept. Guest mendapat 401, akses ditolak 403, dan validasi 422. Fitur nonaktif, readiness skema gagal, serta inkonsistensi batch yang terdeteksi mendapat 503. Master kosong menghasilkan 200 dengan status standar sesuai konteks. Query failure yang tak terduga menghasilkan 500 generik. Respons memakai `private, no-store`. Callback exception reporting Laravel untuk path ini mengganti pelaporan standar dengan kode event dan kelas exception. Pesan exception, SQL, bindings, nominal, dan request tidak diteruskan sebagai konteks log.

### Bukti fixture dan hal yang masih terbuka

Binding akses dan lokasi sintetis hanya dipasang oleh test harness lewat container. Fixture membuktikan scope sebelum count, no N+1, nominal string dan nullable, resolved UMP/UMK, serta pencegahan konflik lintas tahun dari storage hingga respons. Pada ukuran halaman 1, 15, dan 50, masing-masing terukur enam query domain dengan konteks verified. Rinciannya satu query readiness, satu count, satu page, satu ringkasan termasuk blocker, satu singleton, dan satu benchmark. Binding akses dan lokasi sintetis masing-masing menggunakan nol query. Query count ini berasal dari SQLite in-memory dan tidak mengukur latency produksi.

| Suite PHP 8.4.27 | Lulus | Gagal | Peringatan | Dilewati | Assertions | Durasi |
|---|---:|---:|---:|---:|---:|---:|
| Resolver dan storage | 73 | 0 | 0 | 0 | 160 | 0,744 s |
| API kesesuaian gaji | 62 | 0 | 0 | 0 | 748 | 3,737 s |
| Regresi gabungan dengan API lowongan dan inspeksi perusahaan | 292 | 0 | 0 | 0 | 2.808 | 12,597 s |
| Produsen dan isolasi legacy | 2 | 0 | 0 | 0 | 130 | 0,740 s |

Pembacaan menggunakan satu koneksi dan transaksi baca tanpa row lock. Pemeriksaan count, identitas, dan tuple mendeteksi inkonsistensi tertentu. Perubahan bersamaan dengan jumlah yang sama dan pergeseran offset antar-request tetap mungkin bergantung pada isolation level. MySQL, collation produksi, kueri akses/lokasi nyata, presisi yang sudah hilang saat penyimpanan, dan performa produksi belum diverifikasi.

Aktivasi produksi menunggu sumber hak baca nominal dan yurisdiksi, persetujuan inference blocker, lokasi kerja untuk periode laporan, pilihan dan basis benchmark, mata uang/basis nominal laporan, kamus wilayah, serta data sumber yang telah dikurasi. Endpoint dapat menyediakan data laporan dan standar pada fixture untuk AC 1 dan alasan data unavailable untuk AC 2. Payload membatasi hasil pada data sumber untuk AC 3. Evaluator numerik dan integrasi Blade tetap mengikuti task selanjutnya.

## Evaluator perbandingan nominal (Task 3.4.1.4)

`SalaryComplianceEvaluator::evaluate(array $input, ?array $approvedContext): array` adalah evaluator murni. Query memanggilnya sekali per kelompok halaman setelah resolver dan sebelum Resource. Scope, atribusi, singleton, lokasi verified-only, pemilihan benchmark, dan provenance tetap menjadi tanggung jawab upstream. Evaluator tidak mengakses DB maupun HTTP dan tidak memilih ulang standar.

Input internal membawa ID perusahaan untuk pencocokan scope, tahun/bulan, jenis, status laporan, count, nominal dan currency laporan, status lokasi dan `location_period` dari lookup verified, serta status, nominal, currency, jenis, basis, verifikasi, `standard_period`, dan interval efektif dari hasil resolver. Hasil resolver berasal dari pemanggilan untuk tuple yang sama. Evaluator memeriksa ikatan bulan dan cakupan interval penuh tanpa mengulangi seleksi kandidat. Referensi bukti mentah, user, dan model tidak dibutuhkan. `report_data_status` dibentuk satu kali di service dan dipakai oleh evaluator dan Resource.

Nominal harus berupa string desimal kanonik dengan tepat dua pecahan. Rentang laporan mengikuti produsen, `1.00` sampai `999999999999.99`. Benchmark positif memakai `0.01` sampai `9999999999999.99`. Leading zero nonkanonik, angka float atau integer, scientific notation, whitespace, pemisah ribuan, simbol currency, dan skala yang salah ditolak sebelum aritmetika. `Brick\Math\BigDecimal` 1.0.0 adalah dependency transitif existing. Evaluator menghitung `reported_amount - minimum_wage_amount` secara eksak dengan skala 2 tanpa pembulatan. Hasilnya `below_standard`, `equal_to_standard`, atau `above_standard`. Selisih memakai string bertanda minus, `0.00`, atau string positif tanpa tanda plus. SQLite dapat menormalkan representasi atau kehilangan presisi sebelum nilai mencapai evaluator.

`SalaryComplianceComparisonContextPolicy::approval(User $actor): ?array` merupakan keputusan server yang independen dari grant membaca nominal dan default `null`. Bentuk approval mencakup mode `general_numeric`, interpretasi laporan `reported_paid_amount`, basis `monthly_general_benchmark`, currency, daftar jenis dan perusahaan, batas bulan inklusif `period_from` dan `period_until` dalam format YYYY-MM, serta `can_view_derived`. Approval dipanggil sekali setelah grant dan validasi request. Evaluator mencocokkan approval dengan setiap perusahaan, periode, dan jenis yang telah lolos scope akses. Kewenangan derived harus eksplisit. Fixture mengikat policy melalui container test. Grant nominal, aktivasi fitur, atau input HTTP tidak memberi approval. Approval ini tidak membuktikan komponen upah laporan.

Hasil domain yang belum dapat dibandingkan memakai `comparison_status: unavailable`, `difference_amount: null`, dan alasan terstruktur. Kode upstream dipertahankan dan dideduplikasi dalam urutan laporan, lokasi, standar, lalu konteks. Jika blocker upstream sudah menjelaskan kegagalan, diagnosis konteks tidak ditambahkan. Jika konteks dinilai, `comparison_context_not_approved` berarti approval belum tersedia dan `unsupported_comparison_context` berarti currency, basis, mode, cakupan, atau hak derived tidak cocok. Status tak dikenal, reason tak dikenal, tipe internal yang salah, nominal nonkanonik yang diklaim valid, metadata terpilih saat benchmark unavailable, atau ikatan periode bertentangan menghasilkan exception generik. Jalur API existing mengembalikan 500 tersanitasi. Gangguan query tetap ditangani upstream.

Resource menambah hanya `comparison_status` dan `difference_amount`, serta memproyeksikan reason hasil evaluator. `meta.comparison_available: false` menyatakan kesiapan produksi belum diberikan. `meta.comparison_evaluator_supported: true` menyatakan kemampuan teknis. Filter `comparison_status` tetap mendapat 422. Tidak ada perbandingan berbasis persentase, hitung status, atau hasil yang disimpan. Selisih dan status merupakan data turunan sensitif dan mengikuti hak serta scope nominal.

Pengujian PHP 8.4.27 menggunakan SQLite in-memory dengan konfigurasi tanpa cache, URL kosong, FK aktif, serta session/cache array. Pada halaman 1, 15, dan 50, baik approval sintetis maupun default tanpa approval menggunakan enam query domain, termasuk satu query benchmark. Evaluator dan binding approval menyumbang nol query.

| Suite Task 3.4.1.4 | Lulus | Gagal | Peringatan | Dilewati | Assertions | Durasi |
|---|---:|---:|---:|---:|---:|---:|
| Unit evaluator | 77 | 0 | 0 | 0 | 140 | 0,327 s |
| API kesesuaian gaji | 65 | 0 | 0 | 0 | 879 | 6,801 s |
| Regresi gabungan, termasuk API lowongan dan inspeksi perusahaan | 372 | 0 | 0 | 0 | 3.079 | 24,401 s |

Perbandingan produksi menunggu persetujuan makna/basis laporan, currency, cakupan UMP/UMK, bukti lokasi historis, edisi wilayah, dataset sumber, hak nominal dan hasil turunannya, yurisdiksi, serta risiko inference. Bukti pengujian sintetis tidak membuktikan kesiapan dataset atau kebijakan. Integrasi Blade dan verifikasi penerimaan akhir mengikuti task selanjutnya.

## Integrasi Web monitoring kesesuaian gaji (Task 3.4.1.5)

`GET /pemerintah/monitoring-kesesuaian-gaji` (`government.salary-compliance-monitoring.index`) memakai SSR. Urutannya adalah autentikasi dan Government Gate, aktivasi, grant serta validasi scope, validasi query, approval terpisah, monitoring query, proyeksi Resource, lalu Blade. Controller memanggil service internal secara langsung dan mengganti koleksi paginator dengan hasil `SalaryComplianceMonitoringResource::toArray()`. Blade hanya menerima proyeksi publik serta metadata pagination dan filter. Scope SQL, atribusi, resolver, dan evaluator sama dengan API.

`ListSalaryComplianceMonitoringWebRequest` memakai otorisasi dan rules request API sebagai parent pada jalur enabled. Untuk form HTML, hanya `period_month` dan `period_year` yang benar-benar kosong dinormalisasi menjadi parameter absen. Array, nol, dan parameter tidak dikenal tetap divalidasi. Error validasi menghasilkan HTML 422 tanpa redirect, tanpa query domain atau lookup approval, serta tanpa menampilkan hasil parsial. Ringkasan menggunakan pesan validator, dan kontrol yang dikenal menautkan feedback melalui `aria-invalid` dan `aria-describedby`. Input array, terlalu panjang, atau bernilai markup pada respons invalid tidak dipertahankan. API tetap mengembalikan JSON 422 untuk parameter bulan atau tahun kosong.

Filter GET yang didukung adalah `q`, `period_month`, `period_year`, `page`, dan `per_page`. Submit form memulai halaman pertama. Reset menuju route bersih. Pagination hanya membawa filter tervalidasi. Provinsi, kabupaten/kota, dan status perbandingan belum tersedia sebagai filter, sehingga kontrol tersebut disabled dan tidak mempunyai `name`.

Tujuh kolom menampilkan perusahaan, lokasi, periode, nominal laporan, standar, selisih, dan status/alasan. Lokasi memakai label administratif dan kode kanonik sesuai proyeksi. Nama lokasi, alamat mentah, dan fallback dari profil perusahaan atau lowongan berada di luar kontrak. Benchmark menampilkan jenis, nominal, serta dokumen dalam teks escaped. Elemen `details` memuat penerbit, locator, dan interval inklusif–eksklusif. URL sumber tidak dirender sebagai tautan.

Formatter IDR bekerja pada string kanonik atau null. Ia mempertahankan dua angka pecahan, memisahkan ribuan dengan titik, dan menggunakan tanda minus Unicode atau tanda plus untuk selisih positif. Nol menjadi `Rp0,00`, sedangkan null menjadi em dash dengan teks aksesibel “Belum tersedia”. Tidak ada konversi ke float, pembulatan, atau perhitungan ulang di view. Status memakai label indikatif dan warna Bootstrap. Alasan mengikuti urutan evaluator dan ditampilkan melalui label aman. Tabel memiliki caption, tujuh header kolom, header perusahaan per baris, dan region responsif yang dapat difokuskan. Disclaimer menyatakan bahwa benchmark umum UMP/UMK menghasilkan perbandingan numerik dan hasil bukan keputusan pelanggaran.

Halaman informasi disabled mengembalikan HTML 200 bagi pemerintah aktif, tanpa grant, approval, pembacaan domain, nominal, atau count. API disabled tetap 503. Guest Web diarahkan ke login, sedangkan API mengembalikan 401. Grant atau scope Web yang ditolak menghasilkan HTML 403. Pada jalur data, state dapat berupa comparable, mixed, all unavailable pada halaman, dataset kosong, filter tanpa hasil, atau halaman di luar jangkauan. Halaman di luar jangkauan mempertahankan total dan tautan halaman pertama. Skema belum siap dan inkonsistensi baca memakai satu halaman generik 503. Query failure dan kontradiksi internal memakai halaman generik 500. Error 500 dan 503 tidak menampilkan hasil parsial.

Perlindungan exception Web dibatasi ke path exact. Callback mencatat kode event dan kelas exception tanpa pesan mentah atau bindings, lalu menghentikan reporting default untuk path tersebut. HTML generik dipertahankan ketika Accept meminta JSON. `private, no-store` berlaku pada 200, redirect login, 403, 422, 500, dan 503. Redirect login mempertahankan Location. API memakai handler yang sama seperti sebelumnya untuk path API. Metadata API tetap membedakan kesiapan produksi (`comparison_available: false`) dan kemampuan teknis (`comparison_evaluator_supported: true`).

Tes sintetis memeriksa parity terhadap proyeksi API di dua halaman dalam scope terbatas, termasuk data di luar scope yang juga cocok dengan pencarian. Tes memverifikasi escaping, reason, nilai batas, urutan, pagination, no derived permission, dan pembacaan tanpa perubahan record. Pada ukuran halaman 1, 15, dan 50, Web memakai enam query domain baik dengan approval sintetis maupun approval null. Satu query benchmark sudah termasuk. Evaluator, Resource, formatter, dan render tidak menambah query. Disabled, denied, dan invalid berhenti sebelum query domain.

| Suite Task 3.4.1.5 | Lulus | Gagal | Peringatan | Dilewati | Assertions | Durasi |
|---|---:|---:|---:|---:|---:|---:|
| Web dan skeleton | 34 | 0 | 0 | 0 | 699 | 12,563 s |
| Formatter rupiah | 23 | 0 | 0 | 0 | 36 | 0,121 s |
| API kesesuaian gaji | 65 | 0 | 0 | 0 | 879 | 9,255 s |
| Regresi terarah gabungan, termasuk Web dan API pemerintah terkait | 471 | 0 | 0 | 0 | 4.244 | 58,680 s |

Hasil SSR berasal dari feature test dan inspeksi DOM, belum dari browser desktop/mobile, screen reader, atau UAT. Keterbacaan kode wilayah perlu diuji pada penerimaan produk. Aktivasi produksi tetap bergantung pada hak nominal dan derived, yurisdiksi, makna basis laporan, lokasi historis, data benchmark, edisi wilayah, migration deployment, dan penerimaan risiko inference. MySQL, konkurensi deployment, serta performa produksi belum diverifikasi.

## Verifikasi integrasi akhir (Task 3.4.1.6)

`GovernmentSalaryComplianceMonitoringIntegrationTest` membuat worker dari lamaran diterima melalui `company.workers.store` dan menyimpan laporan melalui `company.salaries.store`. Tes memeriksa relasi perusahaan, lamaran dan pencari kerja, nominal, periode, tanggal bayar, dan perilaku snapshot produsen. Satu worker berpindah ke status selesai melalui `company.workers.status.update`; laporan historis tetap tampil. Kontrak serta bukti pembayaran opsional disimpan pada disk fake. Akun, accepted application, data benchmark, grant, lokasi verified, dan approval merupakan fixture sintetis. Grant, lokasi, dan approval hanya diikat di test container.

- **T1.** Tiga laporan periode Desember 2025 dibuat dan dibayar Januari 2026 pada clock yang dibekukan. Benchmark Desember `5000000.00` tetap dipilih meski benchmark Januari berbeda. Hasil kanonik API dan proyeksi Web sama. Laporan `4500000.00`, `5000000.00`, dan `5500000.00` menghasilkan selisih `-500000.00`, `0.00`, dan `500000.00`. Blade menampilkan tanda yang benar dan `Rp0,00` untuk kesetaraan. Snapshot legacy sintetis berbeda dari benchmark. Perusahaan di luar grant tetap dikeluarkan dari hasil dan total, meski tercantum dalam approval.
- **T2.** Laporan hasil POST tetap terlihat ketika benchmark atau lokasi tidak tersedia. Snapshot tidak dipakai sebagai fallback. Status PBI 3.4.3 tetap `recorded` ketika kandidat hilang, lokasi hilang, approval valid, dan approval null. Perubahan approval diuji setelah lokasi dan benchmark memenuhi syarat, dan hanya mengubah hasil perbandingan. Snapshot dan review PBI 3.4.3 tetap disabled.
- **T3.** Producer menolak nominal di bawah minimum, nominal malformed, dan periode invalid. Submit duplikat sekuensial tidak mengganti nominal sah atau menambah kelompok. Kedua consumer tetap menghitung satu laporan. Regresi PBI 3.4.3 mempertahankan bukti penolakan cross-company.
- **T4.** API feature test menyimpan versi sintetis dengan tipe dan wilayah exact, constraint tetap aktif, dan memakai retrieval asli. Tepat 5.000 kandidat mencapai resolver dan menghasilkan ambiguity. Pada 5.001 kandidat, query benchmark `LIMIT 5001` diikuti HTTP 503 generik dengan `private, no-store`. Respons tidak memuat data, metadata parsial, perusahaan, nominal, atau hasil perbandingan.
- **T5.** POST `5000000.01` menghasilkan nominal tersimpan dan proyeksi kanonik `5000000.01`. Benchmark `5000000.00` menghasilkan `above_standard` dengan selisih `0.01`. Blade menampilkan `+Rp0,01`.

Sesi producer diinvalidasi dalam harness sebelum berganti aktor. Flash producer diverifikasi mengandung nama sintetis pada saat POST, dan sentinel identitas, bukti lokasi, reviewer, path dokumen, snapshot, serta informasi scope tidak muncul di response pemerintah. Snapshot deterministic atas `salary_reports`, `hired_workers`, `minimum_wage_benchmarks`, dan `regional_minimum_wages` identik sebelum dan sesudah kelompok request monitoring. Pengujian ini tidak mengubah behavior autentikasi, session, atau logging produksi.

### Lingkungan dan regresi terarah

Preflight mengonfirmasi PHP 8.4.27, memory limit 512M, SQLite `:memory:`, DB_URL kosong, FK aktif, konfigurasi tanpa cache, dan session/cache array. Feature kesesuaian gaji, snapshot, dan review ditetapkan false pada proses tes. Skenario enabled memakai override test container. Integration class juga memeriksa koneksi SQLite tersendiri sebelum menjalankan migration fixture. Hasil suite yang bertumpang tindih tidak dijumlahkan.

| Suite | Lulus | Gagal | Peringatan | Dilewati | Assertions | Durasi | Exit |
|---|---:|---:|---:|---:|---:|---:|---:|
| Integrasi producer-to-consumer | 4 | 0 | 0 | 0 | 430 | 2,492 s | 0 |
| API, termasuk overflow | 66 | 0 | 0 | 0 | 901 | 10,497 s | 0 |
| Regresi terarah gabungan | 379 | 0 | 0 | 0 | 3.693 | 36,708 s | 0 |

### Full repository regression

Setelah preflight ulang, full suite dijalankan dengan `C:\php84\php.exe vendor/phpunit/phpunit/phpunit --configuration phpunit.xml --display-skipped --display-warnings --log-junit <path-sementara>`. PHPUnit 12.5.40 menemukan 1.020 kasus. Runner melaporkan 1.019 lulus, 0 failure, 0 error, 0 warning, 1 skip, 9.536 assertions, durasi 193,812 detik, dan exit code 0. Tidak ada risky atau incomplete yang dilaporkan. JUnit `sikerja-pbi341-10a24482-1419-4b4e-af2f-5ca8e226fe34.xml` tersimpan di direktori sementara di luar repository. JUnit mencatat 1.020 kasus, 9.536 assertions, dan waktu suite 193,403671 detik.

Satu-satunya skip adalah `CompanyDocumentSecurityTest::test_symlink_outside_root_is_rejected_when_platform_supports_links`. JUnit mengonfirmasi identitas. Rerun diagnostik `--debug` mengonfirmasi alasan “OS does not permit creating synthetic symbolic links.” Identitas dan alasan cocok dengan skip lingkungan Windows yang dicatat sebelumnya. Baseline historis PBI 3.4.3 adalah 742 lulus, 1 skip, 7.170 assertions, 152,431 detik, dan exit code 0. Baseline JUnit lengkap tidak tersedia untuk rekonsiliasi semua identitas. Tidak ditemukan defect produksi dalam regresi ini dan tidak ada perbaikan source produksi dalam Task 3.4.1.6.

### Traceability teknis

| AC | Bukti integrasi | Status teknis | Gap produksi/UAT |
|---|---|---|---|
| 1. Perbandingan menurut lokasi dan periode tampil | T1 dan T5 memakai POST resmi, lokasi fixture, periode tersimpan, benchmark efektif, exact comparison, dan parity SSR/API. | Lulus pada fixture | Sumber lokasi aktual, dataset, akses, approval, dan UAT. |
| 2. Data tidak lengkap ditangani | T2–T4 membuktikan unavailable, selisih null, alasan, no legacy fallback, ketetapan recorded pada PBI 3.4.3, dan overflow aman. Regresi mencakup duplikat serta atribusi. | Lulus pada fixture | Data produksi dan verifikasi operasional. |
| 3. Penanda bersifat indikatif | T1/T2 memeriksa label numerik, disclaimer, ketiadaan keputusan legal di proyeksi, dan domain tanpa write dari GET. | Lulus pada fixture | Penerimaan wording melalui UAT. |

### Batas bukti dan checklist UAT

Browser desktop/mobile, keyboard, dan screen reader belum diuji. Untuk halaman default, masuk sebagai pemerintah aktif, buka menu Kesesuaian Gaji, periksa navigasi aktif dan state informasi tanpa nominal, count, atau derived data. Untuk data, gunakan demo terisolasi dengan akses yang sah. Periksa filter, pagination, scroll tabel, tanda negatif, nol versus placeholder, provenance, status dan alasan, serta error state.

Aktivasi produksi masih menunggu hak nominal dan derived, yurisdiksi, basis nominal, lokasi historis, edisi wilayah, dataset resmi dan kurasi, serta penerimaan risiko inference. Migration deployment, presisi dan isolation MySQL, concurrent writes, dan performa produksi belum diverifikasi. Producer masih memakai pemeriksaan duplikat sebelum insert. Tes membuktikan penolakan sekuensial dan penahanan duplikat di consumer, sementara concurrent duplicate prevention belum dibuktikan. Limit 5.000 adalah guard operasional.

## Kandidat sumber dan proses kurasi

Daftar ini memakai bukti Prompt 18 per 2 Desember 2026. Tidak dilakukan verifikasi eksternal tambahan untuk implementasi ini.

- Kerangka pengupahan nasional PP 49/2025, dibaca dengan riwayat yang relevan. [JDIH Kemnaker](https://jdih.kemnaker.go.id/peraturan/detail/2802), [JDIH BPK](https://peraturan.bpk.go.id/Details/339037/pp-no-49-tahun-2025)
- UMP Jawa Barat 2026, nomor 561/Kep.859-Kesra/2025 berdasarkan naskah. Judul katalog memiliki ketidaksesuaian nomor. [Katalog](https://jdih.jabarprov.go.id/page/info/produk/53539), [naskah](https://jdih.jabarprov.go.id/page/eksekusi_download/32/2025kg00320859.pdf)
- UMK Jawa Barat 2026 dan pembanding sumber historis 2025. Prompt 18 memeriksa nomor dan awal pembayaran di naskah. Riwayat perubahan dan cakupan publikasi per baris tetap perlu diperiksa sebelum pengisian. [UMK 2026](https://jdih.jabarprov.go.id/page/info/produk/53541), [UMK 2025](https://jdih.jabarprov.go.id/page/info/produk/53084), [informasi pendukung Disnakertrans](https://disnakertrans.jabarprov.go.id/)
- Rujukan kode administrasi. Edisi kode dan pemetaan historis pilot belum dipilih atau diverifikasi. [Permendagri 58/2021](https://ditjenbinaadwil.kemendagri.go.id/download/file/PMDN_Nomor_58_tahun_20211.pdf), [PELITA](https://pelita.kemendagri.go.id/)
- Naskah UMSK tahun 2026 menunjukkan perubahan sumber sektoral. Rantai historis dan waktu penerapan sektoral belum lengkap dan berada di luar cakupan resolver. [JDIH Jawa Barat](https://jdih.jabarprov.go.id/page/info/produk/66666)

Kandidat pilot adalah benchmark umum UMP/UMK Jawa Barat tahun 2026. Belum ada dataset produksi yang dimuat. Usulan manifest memuat penerbit, nomor dan versi naskah, URL dan locator, checksum artefak bila tersedia, jenis, kode dan edisi wilayah, tahun/interval efektif, basis, mata uang, nominal mentah serta waktu dan referensi pemeriksa. Identitas idempoten mengikat penerbit dan nomor/versi dokumen, locator, jenis, wilayah, serta tanggal mulai. Isi yang sama boleh diimpor ulang tanpa membuat versi baru. Perubahan isi membutuhkan kurasi eksplisit dan riwayat versi.

Jalur publikasi, validasi saat tulis, pencegahan overlap dengan serialisasi transaksi per jenis/wilayah, penanganan koreksi, dan penanggung jawab kurasi masih perlu ditetapkan sebelum pengisian master aktual. Kesetaraan dokumen duplikat ditangani melalui kurasi, bukan pilihan otomatis oleh resolver.

## Kebijakan produk yang masih terbuka

Cakupan benchmark yang ditampilkan, lokasi lowongan, proxy profil, bukti historis, basis `reported_amount`, kewenangan nominal dan yurisdiksi, edisi kode, pemilik verifikasi, serta cakupan pilot masih memerlukan persetujuan. Task ini mencakup master, kontrak, dan pemilihan referensi teknis. Resolusi lokasi aktual, query gaji, API, evaluator, UI, dan keputusan pelanggaran berada di luar scope.

## Bukti pengujian

Pengujian menggunakan fixture sintetis dan SQLite in-memory dengan konfigurasi testing tanpa cache. Storage suite menggunakan koneksi SQLite tersendiri, URL kosong, foreign key aktif, dan session/cache array. Uji mencakup forward dan rollback, unique key dengan kota NULL, foreign key, raw decimal sebelum cast, overlap, kegagalan query, serta route produsen perusahaan. Tes MySQL tidak dijalankan.

| Suite PHP 8.4 | Lulus | Gagal | Peringatan | Dilewati | Assertions | Durasi |
|---|---:|---:|---:|---:|---:|---:|
| Resolver dan storage | 69 | 0 | 0 | 0 | 144 | 0,990 s |
| Regresi gabungan, termasuk skeleton dan PBI 3.4.3 | 177 | 0 | 0 | 0 | 1.527 | 9,184 s |
| Jalur produsen dan isolasi snapshot | 2 | 0 | 0 | 0 | 130 | 1,720 s |
