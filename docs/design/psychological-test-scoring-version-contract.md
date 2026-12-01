# Kontrak versi penilaian paket tes psikologi

## Konfigurasi paket — PBI 3.3.3

- `psychological_tests.scoring_version`: string nullable, maksimum 40 karakter.
- Nilai yang didukung saat ini hanya `practice-min-max-v1`, dengan kecocokan persis.
- Pengelola wajib memilih versi secara eksplisit sebelum paket dapat dipakai untuk sesi baru. Aktivasi paket saja tidak menetapkan versi.
- NULL mempertahankan keterbacaan paket lama, bukan memilih aturan bawaan. Migration tidak mengisi atau memperbarui versi paket lama.
- Modul Bagas perlu memvalidasi versi terhadap implementasi penilaian yang tersedia. Jangan menerima versi bebas dari peserta atau menganggap label versi baru sudah didukung kalkulator.
- Rumus versi ini tetap normalisasi minimum–maksimum 1–100 dan pembulatan half-up. Ini latihan internal, bukan asesmen psikologi resmi pemerintah. Tidak ada grade atau ambang kelulusan.

## Kontrak sesi dan hasil — PBI 1.3.1 / 1.3.2

1. Starter membaca ulang paket dengan row lock di dalam transaction, memeriksa paket aktif, durasi, soal, lalu versi yang didukung.
2. Versi paket disalin ke `psychological_test_attempts.scoring_version` bersama snapshot judul, durasi, soal, opsi, kategori, urutan, dan bobot. Browser tidak memilih aturan penilaian.
3. Versi kosong atau tidak dikenal menolak sesi baru dengan HTTP 409 dan pesan konfigurasi; tidak ada sesi maupun snapshot parsial.
4. Sesi belum dikumpulkan dan belum kedaluwarsa tetap dilanjutkan sebelum memeriksa konfigurasi paket saat ini. Perubahan atau pengosongan versi paket tidak mengubah sesi tersebut.
5. Penilaian membaca versi, soal, bobot, dan jawaban snapshot sesi. Hasil menyimpan versi sesi, terhubung unik ke attempt, dan tidak berubah saat konfigurasi paket diubah. Retake menggunakan attempt baru serta konfigurasi paket saat retake dimulai.
6. Sesi lama tanpa versi tidak otomatis dinilai dengan versi baru. Hasil lama tidak diubah atau dipasangkan ulang oleh migration ini.

## Penerapan dan kompatibilitas

Migration tambahan `2026_12_01_000001_add_scoring_version_to_psychological_tests.php` harus diterapkan melalui proses deployment yang disetujui sebelum pengelola menyimpan konfigurasi paket. Tidak ada perubahan migration lama, seeder produksi, atau backfill otomatis.

Paket lama yang aktif masih dapat dibaca, tetapi sesi baru ditolak sampai pengelola menetapkan versi secara eksplisit. Saat ini konfigurasi tersebut disediakan melalui model; UI pengelolaan merupakan integrasi Bagas. Tahap ini tidak membuat endpoint administrasi atau mengubah paket yang tersimpan, termasuk SQLite browser 8014.

Jika formula berubah, sepakati identitas versi baru dan implementasikan dukungannya sebelum paket menggunakannya. Jangan mengganti makna `practice-min-max-v1` atau menulis ulang versi snapshot sesi dan hasil yang sudah ada.

## Validasi konfigurasi sebelum sesi baru — Tahap 2

`PsychologicalTestConfigurationValidator` memeriksa seluruh paket sebelum attempt atau snapshot ditulis. Satu soal rusak menolak seluruh paket; soal tidak dibuang diam-diam.

- Paket aktif, judul tidak kosong (maksimal 255 karakter), durasi berupa integer positif, dan versi didukung.
- Sedikitnya satu soal. Setiap soal memiliki teks dan kategori string tidak kosong; kategori maksimal 50 karakter sesuai skema existing. Tidak ada daftar kategori wajib baru; nama kategori dipertahankan persis seperti sumber.
- Empat opsi A–D berupa string tidak kosong, maksimal 255 karakter sesuai kolom sumber. Konten disalin tanpa mengubah isi.
- Bobot sumber diperiksa sebelum casting: integer atau string desimal integer dari PDO yang dapat direpresentasikan sebagai integer bertanda 32 bit, sesuai kolom `integer` MySQL existing. NULL, boolean, float, pecahan, notasi eksponen, nilai nonnumerik, dan overflow ditolak. Nilai nol dan negatif diperbolehkan; tidak ada batas psikometrik 1–5 yang ditambahkan.
- Urutan soal harus berupa integer sesuai kolom sumber. Urutan yang sama tetap menggunakan ID sebagai pembeda sesuai relasi existing; tidak ada syarat urutan harus unik atau berurutan.
- Jumlah maksimum bobot dikurangi jumlah minimum bobot harus positif untuk setiap kategori dan seluruh tes, serta aman untuk aritmetika integer kalkulator. Soal dengan bobot konstan tetap diperbolehkan jika kategori secara keseluruhan memiliki rentang positif. Tidak ada perubahan rumus penilaian.

Kegagalan konfigurasi menghasilkan HTTP 409. Kesalahan isi soal menggunakan pesan umum agar bobot dan detail internal tidak bocor. Log server mencatat ID paket, ID soal bila relevan, nama field, serta kode alasan; tidak mencatat bobot, isi soal, atau jawaban peserta. Validasi tidak dapat mendeteksi nilai yang sudah dipotong atau dikoersi database sebelum dibaca: modul admin juga wajib memvalidasi input asli sebelum menyimpannya.

## Koordinasi perubahan oleh modul Bagas

Starter mempertahankan transaction dan `lockForUpdate` pada baris paket sebelum membaca soal. Seluruh operasi admin untuk menambah, mengubah, menghapus, memindahkan, atau mengurutkan soal dan mengubah konfigurasi paket harus berada dalam transaction yang mengunci baris paket yang sama **sebelum** membaca/menulis soal. Saat memindahkan soal antar-paket, kunci kedua paket dalam urutan ID yang konsisten. Lock soal saja atau penulisan soal tanpa lock paket tidak menjamin snapshot konsisten.

Kontrak lock ini harus diterapkan oleh modul admin Bagas; Tahap 2 tidak mengubah modul tersebut. SQLite tidak menyediakan row lock setara MySQL, sehingga tests SQLite membuktikan validasi dan rollback atomis, bukan konkurensi MySQL. Sesi yang sudah berjalan dilanjutkan dari snapshot tanpa divalidasi ulang terhadap sumber yang mungkin telah berubah.
