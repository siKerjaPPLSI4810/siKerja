# Panduan PBI 1.3.1 — Mengerjakan Tes Psikologi Standar Pemerintah

- **Feature:** 1.3 — Tes Psikologi Pencari Kerja
- **ID PBI / KF:** 1.3.1 / KF-05
- **Sprint:** Sprint 2
- **Penanggung Jawab:** Muhammad Jadzlan Luthfi
- **Referensi Kontrak:** `docs/design/psychological-test-scoring-version-contract.md`

## 1. User Story

> Sebagai pencari kerja, saya ingin mengerjakan tes psikologi standar pemerintah agar dapat mengikuti tes yang ditetapkan.

Modul ini memfasilitasi pencari kerja untuk membaca instruksi, memulai sesi pengerjaan, menyimpan jawaban per soal, serta mengumpulkan paket tes psikologi yang sedang aktif.

## 2. Kriteria Penerimaan

Berdasarkan Product Backlog resmi Kelompok C SI4810:

1. Soal tampil sesuai konfigurasi paket tes.
2. Jawaban peserta tersimpan selama proses pengerjaan.
3. Tes dapat diselesaikan dan dikirim oleh pencari kerja.

## 3. Aktor dan Batas Peran

- **Pencari Kerja (`pencari_kerja`):** Hanya dapat melihat dan mengerjakan paket tes psikologi yang berstatus aktif.
- **Admin Pemerintah (`pemerintah`):** Mengelola paket, soal, status aktif, dan aturan penilaian melalui PBI 3.3.3 (penanggung jawab: Bagaskoro Novian Widayanto). Paket soal tidak di-hardcode pada fitur pencari kerja.

## 4. Komponen Backend Terkait

- `app/Http/Controllers/Jobseeker/PsychologicalTestController.php`
- `app/Http/Controllers/Jobseeker/PsychologicalTestAttemptController.php`
- `app/Services/PsychologicalTestAttemptStarter.php`
- `app/Services/PsychologicalTestConfigurationValidator.php`

## 5. Komponen Tampilan dan Frontend

- `resources/views/jobseeker/psychological-test/show.blade.php`
- `resources/views/jobseeker/psychological-test/attempt.blade.php`
- `resources/views/jobseeker/psychological-test/submitted.blade.php`
- `public/js/psychological-test.js`
