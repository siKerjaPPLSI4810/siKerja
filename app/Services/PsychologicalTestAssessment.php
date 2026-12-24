<?php

namespace App\Services;

use App\Models\PsychologicalTestAttempt;
use App\Models\PsychologicalTestResult;
use DomainException;

class PsychologicalTestAssessment
{
    public function __construct(
        private PsychologicalTestPracticeScoring $practiceScoring,
        private PsychologicalTestConfigurableScoring $configurableScoring = new PsychologicalTestConfigurableScoring,
    ) {}

    public function assess(PsychologicalTestAttempt $attempt): PsychologicalTestResult
    {
        return $attempt->getConnection()->transaction(function () use ($attempt): PsychologicalTestResult {
            // Kunci baris sesi dalam transaksi agar perhitungan hasil tidak berjalan ganda.
            $attempt = $attempt->newQuery()->lockForUpdate()->findOrFail($attempt->getKey());
            if ($attempt->submitted_at === null) {
                throw new DomainException('Tes belum dikumpulkan.');
            }

            // Kembalikan hasil tersimpan jika cocok dengan sesi untuk mencegah duplikasi.
            $existing = $attempt->result()->first();
            if ($existing !== null) {
                if ($existing->jobseeker_profile_id !== $attempt->jobseeker_profile_id
                    || $existing->psychological_test_id !== $attempt->psychological_test_id
                    || $existing->scoring_version !== $attempt->scoring_version) {
                    throw new DomainException('Hasil tersimpan tidak cocok dengan sesi.');
                }

                return $existing;
            }

            // Pilih mesin perhitungan skor sesuai versi penilaian yang tercatat pada sesi.
            $scores = match ($attempt->scoring_version) {
                PsychologicalTestPracticeScoring::VERSION => $this->practiceScoring->calculate($attempt) + [
                    'passed_standard' => null,
                ],
                PsychologicalTestConfigurableScoring::VERSION => $this->configurableScoring->calculate($attempt),
                default => throw new DomainException('Versi aturan penilaian sesi belum tersedia.'),
            };

            // Simpan hasil akhir penilaian yang terikat pada profil, paket, dan sesi tes.
            return $attempt->result()->create($scores + [
                'jobseeker_profile_id' => $attempt->jobseeker_profile_id,
                'psychological_test_id' => $attempt->psychological_test_id,
                'scoring_version' => $attempt->scoring_version,
                'completed_at' => $attempt->submitted_at,
            ]);
        }, 3);
    }
}
