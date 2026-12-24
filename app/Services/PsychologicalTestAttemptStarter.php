<?php

namespace App\Services;

use App\Models\JobseekerProfile;
use App\Models\PsychologicalTest;
use App\Models\PsychologicalTestAttempt;
use DomainException;

class PsychologicalTestAttemptStarter
{
    public function __construct(
        private PsychologicalTestConfigurationValidator $configuration = new PsychologicalTestConfigurationValidator,
        private PsychologicalTestPolicyService $policy = new PsychologicalTestPolicyService,
    ) {}

    public function resumeOrStart(JobseekerProfile $profile): PsychologicalTestAttempt
    {
        return $profile->getConnection()->transaction(function () use ($profile): PsychologicalTestAttempt {
            // Serialize start requests for the same profile, even if the active package changes.
            $profile->newQuery()->lockForUpdate()->findOrFail($profile->getKey());

            // Periksa sesi belum terkumpul terbaru yang masih dalam rentang waktu pengerjaan.
            $attempt = PsychologicalTestAttempt::whereBelongsTo($profile)
                ->whereNull('submitted_at')
                ->orderByDesc('id')
                ->cursor()
                ->first(fn (PsychologicalTestAttempt $attempt): bool => ! $attempt->hasExpired());

            if ($attempt !== null) {
                return $attempt;
            }

            // Ambil paket tes aktif pertama yang disiapkan admin pemerintah untuk sesi baru.
            $test = PsychologicalTest::where('is_active', true)->orderBy('id')->first();

            if ($test === null) {
                throw new DomainException('Belum ada paket tes psikologi yang aktif.');
            }

            $this->policy->assertCanStartNewAttempt($profile, $test);

            return $this->start($profile, $test);
        }, 3);
    }

    public function start(JobseekerProfile $profile, PsychologicalTest $test): PsychologicalTestAttempt
    {
        return $test->getConnection()->transaction(function () use ($profile, $test): PsychologicalTestAttempt {
            $test = $test->newQuery()->lockForUpdate()->findOrFail($test->getKey());

            // Validasi konfigurasi paket dan buat snapshot soal agar tidak berubah saat tes.
            $questions = $test->questions()->get();
            $snapshots = $this->configuration->snapshots($test, $questions);

            $attempt = $test->attempts()->make([
                'jobseeker_profile_id' => $profile->getKey(),
                'test_title' => $test->title,
                'duration_minutes' => $test->duration_minutes,
                'started_at' => now(),
            ]);

            $attempt->scoring_version = $test->scoring_version;
            // Simpan salinan konfigurasi penilaian yang dinormalisasi untuk paket kustom.
            if ($test->scoring_version === PsychologicalTestConfigurableScoring::VERSION
                && $test->getConnection()->getSchemaBuilder()->hasColumn('psychological_test_attempts', 'scoring_config')) {
                $attempt->scoring_config = PsychologicalTestConfigurableScoring::normalizeConfig($test->scoring_config);
            }
            $attempt->save();

            $attempt->questions()->createMany($snapshots);

            return $attempt;
        });
    }
}
