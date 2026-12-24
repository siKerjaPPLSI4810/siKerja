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

## 6. Alur Pengerjaan Tes

1. Pencari kerja membuka halaman `/pencari-kerja/tes-psikologi`.
2. Jika belum ada paket aktif, sistem menampilkan *empty state*.
3. Jika paket aktif tersedia, peserta melihat ringkasan paket (judul, jumlah soal, durasi) dan petunjuk pengerjaan.
4. Peserta memulai tes, memilih opsi jawaban (A–D) yang tersimpan otomatis (*auto-save*), lalu berpindah antarsoal.
5. Saat mengumpulkan, peserta mengonfirmasi dialog `window.confirm` sebelum jawaban dikunci sebagai terkumpul.

## 7. Validasi Konfigurasi Sebelum Mulai

`PsychologicalTestConfigurationValidator` memeriksa kesiapan paket sebelum sesi dimulai, meliputi:

- Status paket aktif (`is_active`) dan durasi bernilai integer positif (`duration_minutes > 0`).
- Ketersediaan soal dalam paket (tidak kosong).
- Versi penilaian (`scoring_version`) yang didukung (`practice-min-max-v1` serta dukungan konfigurasi penilaian baru pada PR #17).
- Kelengkapan teks judul, pertanyaan, kategori, urutan soal (`question_order`), opsi A–D, bobot integer, serta validitas rentang skor.
