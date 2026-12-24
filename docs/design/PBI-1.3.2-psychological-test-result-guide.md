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
