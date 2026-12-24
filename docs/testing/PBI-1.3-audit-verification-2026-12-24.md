# Catatan Verifikasi Audit — Feature 1.3 (24 Desember 2026)

Dokumen ini merangkum hasil pengujian dan refactoring lokal untuk PBI 1.3.1 dan PBI 1.3.2. Seluruh eksekusi tes yang dicatat di bawah ini dijalankan pada branch lokal `Lan/fix-code-smell` (base commit `0263469`, sebelum integrasi PR #17 `bfc7272`).

## 1. Daftar File PHPUnit Feature Test

- `tests/Feature/PsychologicalTestInstructionsTest.php`
- `tests/Feature/PsychologicalTestAttemptTest.php`
- `tests/Feature/PsychologicalTestAttemptEndpointsTest.php`
- `tests/Feature/PsychologicalTestResultPageTest.php`
- `tests/Feature/PsychologicalTestWorkflowTest.php`

## 2. Hasil PHPUnit Feature Test

- **Environment:** PHP 8.4.27, PHPUnit 12.5.40, database SQLite `:memory:`
- **Status:** `PASS` — 89 tests, 867 assertions (`ExitCode: 0`)
- **Catatan:** Dijalankan pada branch lokal `Lan/fix-code-smell` setelah refactoring lokal; belum dijalankan ulang terhadap commit `bfc7272` (`origin/main`).

## 3. Skenario Laravel Dusk — PBI 1.3.1 (Lokal)

File lokal `tests/Browser/Pbi131PsychologicalTestTakingTest.php` (belum di-merge ke `main`) mencakup 2 skenario:

1. `test_jobseeker_sees_empty_state_when_no_active_package_exists`
2. `test_jobseeker_can_start_answer_and_submit_psychological_test`

## 4. Skenario Laravel Dusk — PBI 1.3.2 (Lokal)

File lokal `tests/Browser/Pbi132PsychologicalTestResultTest.php` (belum di-merge ke `main`) mencakup 2 skenario:

1. `test_jobseeker_can_view_own_psychological_test_score_result`
2. `test_other_jobseeker_cannot_view_another_users_psychological_test_result`

## 5. Isolasi Database dan Hasil Dusk

- Pengujian Dusk dijalankan pada server lokal sementara `127.0.0.1:8001` dengan file SQLite terisolasi (`database/dusk.sqlite`) dan validasi guard pada `setUp()` agar tidak menyentuh database MySQL.
- **Status:** `PASS` — 4 tests, 19 assertions (terverifikasi pada mode *headless* dan visual Chrome di branch lokal `Lan/fix-code-smell`).

## 6. Ringkasan Refactoring Code Smell (Lokal)

Pada branch lokal `Lan/fix-code-smell` (belum di-merge ke `main`), diterapkan refactoring *Extract Method* untuk menurunkan kompleksitas tanpa mengubah perilaku validasi/perhitungan:

- `app/Services/PsychologicalTestPracticeScoring.php` (`calculate()`): *max CC* turun dari 15 menjadi 3.
- `app/Services/PsychologicalTestConfigurationValidator.php` (`snapshots()`): *Cognitive Complexity* turun dari 23 menjadi maks 6 (batas 15). Perlu penyesuaian ulang dengan dukungan `scoring_config` dari PR #17 sebelum di-merge ke `main`.

## 7. Tindak Lanjut

1. Koordinasi dengan tim terkait eksekusi migrasi non-destruktif (`php artisan migrate --force`) pada environment deployment dan menonaktifkan `APP_DEBUG` setelah pengecekan selesai.
2. Menyelaraskan branch `Lan/fix-code-smell` terhadap `origin/main` (`bfc7272`), terutama pada `PsychologicalTestConfigurationValidator.php`, `composer.lock`, dan `phpunit.dusk.xml`.
3. Menjalankan ulang PHPUnit dan Laravel Dusk setelah sinkronisasi selesai.
