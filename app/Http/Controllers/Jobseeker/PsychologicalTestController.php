<?php

namespace App\Http\Controllers\Jobseeker;

use App\Http\Controllers\Controller;
use App\Models\JobseekerProfile;
use App\Models\PsychologicalTest;
use App\Models\PsychologicalTestAttempt;
use App\Services\PsychologicalTestConfigurableScoring;
use App\Services\PsychologicalTestPolicyService;
use App\Services\PsychologicalTestPracticeScoring;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PsychologicalTestController extends Controller
{
    private const SUPPORTED_SCORING_VERSIONS = [
        PsychologicalTestPracticeScoring::VERSION,
        PsychologicalTestConfigurableScoring::VERSION,
    ];

    public function show(Request $request): View|Response
    {
        $profile = $request->user()->jobseekerProfile;

        // Jika ada parameter attempt, tampilkan halaman pengerjaan atau ringkasan selesai.
        if ($request->has('attempt')) {
            return $this->showAttempt($request, $profile);
        }

        // Ambil satu paket tes aktif beserta jumlah soalnya untuk halaman instruksi.
        $test = $this->findActiveTestSummary();
        $activeAttempt = null;
        $latestSubmission = null;

        if ($profile !== null && Schema::hasColumn('psychological_test_attempts', 'submitted_at')) {
            $activeAttempt = $this->findActiveAttempt($profile);
            $latestSubmission = $this->findLatestSubmission($profile);
        }

        [$attemptPolicy, $configurationNotice] = $this->resolveTestPolicyAndNotice($profile, $test, $activeAttempt);

        return view('jobseeker.psychological-test.show', [
            'test' => $test,
            'activeAttempt' => $activeAttempt,
            'latestSubmission' => $latestSubmission,
            'configurationNotice' => $configurationNotice,
            'attemptPolicy' => $attemptPolicy,
        ]);
    }

    private function showAttempt(Request $request, ?JobseekerProfile $profile): Response
    {
        $attemptId = $request->query('attempt');
        abort_unless(is_string($attemptId) && ctype_digit($attemptId) && $profile !== null, 404);

        $attempt = PsychologicalTestAttempt::whereBelongsTo($profile)->findOrFail($attemptId);

        // Sesi yang belum dikirim diarahkan kembali ke halaman soal dengan cache no-store.
        if ($attempt->submitted_at === null) {
            return response()->view('jobseeker.psychological-test.attempt', ['attempt' => $attempt])
                ->header('Cache-Control', 'no-store');
        }

        [$assessmentAvailable, $practiceResult] = $this->resolveAttemptResult($attempt, $profile);

        return response()->view('jobseeker.psychological-test.submitted', [
            'attempt' => $attempt,
            'assessmentAvailable' => $assessmentAvailable,
            'practiceResult' => $practiceResult,
        ])->header('Cache-Control', 'no-store');
    }

    private function resolveAttemptResult(PsychologicalTestAttempt $attempt, JobseekerProfile $profile): array
    {
        if (! Schema::hasColumn('psychological_test_results', 'psychological_test_attempt_id')) {
            return [false, null];
        }

        $resultQuery = $attempt->result()
            ->where('jobseeker_profile_id', $profile->id)
            ->where('psychological_test_id', $attempt->psychological_test_id);

        $assessmentAvailable = (clone $resultQuery)->exists();
        $practiceResult = null;

        if ($assessmentAvailable
            && Schema::hasColumn('psychological_test_results', 'scoring_version')
            && Schema::hasColumn('psychological_test_attempts', 'scoring_version')
            && in_array($attempt->scoring_version, self::SUPPORTED_SCORING_VERSIONS, true)) {
            $resultColumns = ['id', 'psychological_test_attempt_id', 'psychological_test_id', 'total_score', 'category_scores', 'scoring_version', 'passed_standard', 'assessment_summary'];
            if (Schema::hasColumn('psychological_test_results', 'scoring_snapshot')) {
                $resultColumns[] = 'scoring_snapshot';
            }

            $practiceResult = $resultQuery
                ->where('scoring_version', $attempt->scoring_version)
                ->first($resultColumns);
        }

        return [$assessmentAvailable, $practiceResult];
    }

    private function findActiveTestSummary(): ?object
    {
        return DB::table('psychological_tests')
            ->select('title', 'description', 'duration_minutes')
            ->selectSub(
                fn (Builder $query) => $query->from('psychological_questions')
                    ->selectRaw('count(*)')
                    ->whereColumn('psychological_test_id', 'psychological_tests.id'),
                'question_count',
            )
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    private function findActiveAttempt(JobseekerProfile $profile): ?PsychologicalTestAttempt
    {
        // Cari sesi aktif milik profil yang belum dikirim dan belum melewati batas waktu.
        return PsychologicalTestAttempt::whereBelongsTo($profile)
            ->whereNull('submitted_at')
            ->withCount(['questions', 'answers'])
            ->orderByDesc('id')
            ->get()
            ->first(fn (PsychologicalTestAttempt $attempt): bool => ! $attempt->hasExpired());
    }

    private function findLatestSubmission(JobseekerProfile $profile): ?PsychologicalTestAttempt
    {
        $latestQuery = PsychologicalTestAttempt::whereBelongsTo($profile)
            ->whereNotNull('submitted_at')
            ->select('id', 'psychological_test_id', 'test_title', 'submitted_at');

        if (Schema::hasColumn('psychological_test_attempts', 'scoring_version')
            && Schema::hasColumn('psychological_test_results', 'psychological_test_attempt_id')
            && Schema::hasColumn('psychological_test_results', 'scoring_version')) {
            $latestColumns = ['psychological_test_attempt_id', 'psychological_test_id', 'total_score', 'scoring_version', 'passed_standard'];
            if (Schema::hasColumn('psychological_test_results', 'scoring_snapshot')) {
                $latestColumns[] = 'scoring_snapshot';
            }

            $latestQuery->addSelect('scoring_version')->with([
                'result' => fn (HasOne $result) => $result
                    ->where('jobseeker_profile_id', $profile->id)
                    ->whereIn('scoring_version', self::SUPPORTED_SCORING_VERSIONS)
                    ->select($latestColumns),
            ]);
        }

        return $latestQuery
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->first();
    }

    private function resolveTestPolicyAndNotice(?JobseekerProfile $profile, ?object $test, ?PsychologicalTestAttempt $activeAttempt): array
    {
        if ($test === null || ! Schema::hasColumn('psychological_tests', 'scoring_version')) {
            return [null, null];
        }

        $activeModel = $this->findActiveTestModel();
        if ($activeModel === null) {
            return [null, null];
        }

        $attemptPolicy = null;
        if ($profile !== null && Schema::hasColumn('psychological_tests', 'max_attempts')) {
            $attemptPolicy = (new PsychologicalTestPolicyService)->evaluateEligibility($profile, $activeModel);
        }

        // Tampilkan pemberitahuan jika versi penilaian paket aktif belum didukung sistem.
        $configurationNotice = (int) $test->question_count > 0 && $activeAttempt === null
            ? $this->resolveConfigurationNotice($activeModel, (int) $test->question_count)
            : null;

        return [$attemptPolicy, $configurationNotice];
    }

    private function findActiveTestModel(): ?PsychologicalTest
    {
        $activeColumns = ['id', 'scoring_version'];
        if (Schema::hasColumn('psychological_tests', 'max_attempts')) {
            $activeColumns = array_merge($activeColumns, [
                'max_attempts',
                'cooldown_days',
                'recognized_score_policy',
                'min_questions_per_package',
                'max_questions_per_package',
                'min_questions_per_category',
            ]);
        }

        return PsychologicalTest::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first($activeColumns);
    }

    private function resolveConfigurationNotice(PsychologicalTest $activeModel, int $questionCount): ?string
    {
        if (! in_array($activeModel->scoring_version, self::SUPPORTED_SCORING_VERSIONS, true)) {
            return 'Versi penilaian paket tes ini belum ditetapkan oleh pengelola pemerintah. Sesi baru baru dapat dimulai setelah konfigurasi penilaian diaktifkan.';
        }

        if ($activeModel->min_questions_per_package !== null && $questionCount < (int) $activeModel->min_questions_per_package) {
            return "Jumlah soal pada paket ({$questionCount}) belum memenuhi target minimal ({$activeModel->min_questions_per_package} soal).";
        }

        if ($activeModel->max_questions_per_package !== null && $questionCount > (int) $activeModel->max_questions_per_package) {
            return "Jumlah soal pada paket ({$questionCount}) melebihi batas maksimal ({$activeModel->max_questions_per_package} soal).";
        }

        return null;
    }
}
