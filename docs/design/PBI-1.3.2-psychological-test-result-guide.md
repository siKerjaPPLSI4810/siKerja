# Panduan PBI 1.3.2 — Melihat Hasil Tes Psikologi

- **Feature:** 1.3 — Tes Psikologi Pencari Kerja
- **ID PBI / KF:** 1.3.2 / KF-05
- **Sprint:** Sprint 2
- **Penanggung Jawab:** Muhammad Jadzlan Luthfi

## 1. User Story dan Kriteria Penerimaan

> Sebagai pencari kerja, saya ingin melihat hasil tes psikologi agar mengetahui hasil tes saya.

**Kriteria Penerimaan:**

1. Hasil ditampilkan sesuai aturan penilaian yang berlaku.
2. Hanya pihak berwenang yang dapat mengakses hasil tes.

## 2. Komponen Terkait

- **Route utama:** `/pencari-kerja/tes-psikologi/hasil`
- **Controller:** `app/Http/Controllers/Jobseeker/PsychologicalTestResultController.php`
- **Services:** `app/Services/PsychologicalTestAssessment.php`, `app/Services/PsychologicalTestPracticeScoring.php`
- **View:** `resources/views/jobseeker/psychological-test/result.blade.php`

## 3. Pembatasan Akses

- Pencari kerja hanya dapat melihat hasil tes milik akunnya sendiri setelah sesi dikumpulkan.
- Akun pencari kerja lain yang belum mengumpulkan tes akan melihat informasi bahwa tes belum dikumpulkan dan tidak dapat mengakses hasil maupun detail paket peserta lain.

## 4. Keterkaitan dengan PBI 3.3.3

Fitur PBI 1.3.1 dan 1.3.2 bergantung pada PBI 3.3.3 (KF-14, *Mengelola Tes Psikologi Standar Pemerintah*) untuk penyediaan paket soal dan aturan penilaian. Pada `main` terbaru (PR #17), `DatabaseSeeder` telah memanggil `GovernmentWorkforceMappingSeeder` yang memuat paket uji *Tes Psikologi Standar Pemerintah - Paket A*.

## 5. Daftar Migrasi Terkait

- `2026_11_13_000001_create_psychological_test_attempt_tables`
- `2026_11_13_000002_add_submitted_at_to_psychological_test_attempts`
- `2026_11_13_000003_link_psychological_test_results_to_attempts`
- `2026_11_13_000004_version_psychological_test_scoring`
- `2026_12_01_000001_add_scoring_version_to_psychological_tests`
- `2026_12_24_000001_add_scoring_config_to_psychological_tests_and_attempts`

## 6. Pembaruan Skema Scoring Config (PR #17)

Pada PR #17, ditambahkan service `PsychologicalTestConfigurableScoring` serta tiga kolom JSON *nullable*:

- `scoring_config` pada tabel `psychological_tests`
- `scoring_config` pada tabel `psychological_test_attempts`
- `scoring_snapshot` pada tabel `psychological_test_results`

Seluruh environment (lokal maupun deployment) perlu menjalankan migrasi non-destruktif (`php artisan migrate`) agar kolom dan tabel tersebut tersedia.
