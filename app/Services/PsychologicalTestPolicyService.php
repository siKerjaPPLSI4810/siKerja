<?php

namespace App\Services;

use App\Models\JobseekerProfile;
use App\Models\PsychologicalTest;
use App\Models\PsychologicalTestAttempt;
use DomainException;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class PsychologicalTestPolicyService
{
    public const SCORE_POLICY_LATEST = 'latest';

    public const SCORE_POLICY_HIGHEST = 'highest';

    public const SCORE_POLICY_FIRST = 'first';

    public const SCORE_POLICIES = [
        self::SCORE_POLICY_LATEST => 'Skor Terakhir (mencegah trial-and-error)',
        self::SCORE_POLICY_HIGHEST => 'Skor Tertinggi dari seluruh percobaan',
        self::SCORE_POLICY_FIRST => 'Skor Percobaan Pertama',
    ];

    public const SCORE_POLICY_SHORT_LABELS = [
        self::SCORE_POLICY_LATEST => 'Skor Terakhir',
        self::SCORE_POLICY_HIGHEST => 'Skor Tertinggi',
        self::SCORE_POLICY_FIRST => 'Skor Pertama',
    ];

    public static function policyLabel(?string $policy): string
    {
        return self::SCORE_POLICY_SHORT_LABELS[$policy ?? self::SCORE_POLICY_LATEST]
            ?? self::SCORE_POLICY_SHORT_LABELS[self::SCORE_POLICY_LATEST];
    }

    /**
     * Evaluasi kelayakan peserta untuk memulai percobaan baru pada paket tes tertentu.
     *
     * @return array{
     *     allowed: bool,
     *     reason: ?string,
     *     completed_attempts: int,
     *     max_attempts: ?int,
     *     remaining_attempts: ?int,
     *     cooldown_days: ?int,
     *     next_available_at: ?Carbon,
     *     recognized_score_policy: string,
     *     recognized_score_policy_label: string
     * }
     */
    public function evaluateEligibility(JobseekerProfile $profile, PsychologicalTest $test): array
    {
        $maxAttempts = $test->max_attempts !== null && $test->max_attempts > 0 ? (int) $test->max_attempts : null;
        $cooldownDays = $test->cooldown_days !== null && $test->cooldown_days > 0 ? (int) $test->cooldown_days : null;
        $scorePolicy = $test->recognized_score_policy ?: self::SCORE_POLICY_LATEST;

        $completedAttempts = 0;
        $latestSubmittedAt = null;

        if (Schema::hasColumn('psychological_test_attempts', 'submitted_at')) {
            $submittedQuery = PsychologicalTestAttempt::whereBelongsTo($profile)
                ->where('psychological_test_id', $test->id)
                ->whereNotNull('submitted_at');

            $completedAttempts = (clone $submittedQuery)->count();
            $latestAttempt = (clone $submittedQuery)
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->first(['id', 'submitted_at']);
            $latestSubmittedAt = $latestAttempt?->submitted_at;
        }

        $remainingAttempts = $maxAttempts !== null ? max(0, $maxAttempts - $completedAttempts) : null;
        $nextAvailableAt = null;
        $allowed = true;
        $reason = null;

        if ($maxAttempts !== null && $completedAttempts >= $maxAttempts) {
            $allowed = false;
            $reason = "Anda telah mencapai batas maksimal {$maxAttempts} kali percobaan untuk paket tes ini.";
        } elseif ($cooldownDays !== null && $latestSubmittedAt !== null) {
            $candidateNext = $latestSubmittedAt->copy()->addDays($cooldownDays);
            if (now()->lessThan($candidateNext)) {
                $allowed = false;
                $nextAvailableAt = $candidateNext;
                $formattedDate = $candidateNext->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMMM YYYY, HH:mm');
                $reason = "Masa tunggu antar-percobaan ({$cooldownDays} hari) masih berlaku. Anda dapat mengikuti tes kembali pada {$formattedDate} WIB.";
            }
        }

        return [
            'allowed' => $allowed,
            'reason' => $reason,
            'completed_attempts' => $completedAttempts,
            'max_attempts' => $maxAttempts,
            'remaining_attempts' => $remainingAttempts,
            'cooldown_days' => $cooldownDays,
            'next_available_at' => $nextAvailableAt,
            'recognized_score_policy' => $scorePolicy,
            'recognized_score_policy_label' => self::policyLabel($scorePolicy),
        ];
    }

    /**
     * Menolak percobaan baru jika batas percobaan atau masa tunggu belum terpenuhi.
     */
    public function assertCanStartNewAttempt(JobseekerProfile $profile, PsychologicalTest $test): void
    {
        $eligibility = $this->evaluateEligibility($profile, $test);

        if (! $eligibility['allowed']) {
            throw new DomainException($eligibility['reason'] ?? 'Anda belum dapat memulai sesi tes baru saat ini.');
        }
    }

    /**
     * Mengambil sesi tes yang skornya diakui untuk profil pencari kerja berdasarkan kebijakan paket terkait.
     */
    public function recognizedSubmissionForProfile(JobseekerProfile $profile, ?int $testId = null): ?PsychologicalTestAttempt
    {
        if (! Schema::hasColumn('psychological_test_attempts', 'submitted_at')
            || ! Schema::hasColumn('psychological_test_attempts', 'scoring_version')
            || ! Schema::hasColumn('psychological_test_results', 'psychological_test_attempt_id')
            || ! Schema::hasColumn('psychological_test_results', 'scoring_version')) {
            return null;
        }

        $supportedVersions = [
            PsychologicalTestPracticeScoring::VERSION,
            PsychologicalTestConfigurableScoring::VERSION,
        ];

        $resultColumns = [
            'psychological_test_attempt_id',
            'psychological_test_id',
            'total_score',
            'category_scores',
            'completed_at',
            'scoring_version',
            'passed_standard',
            'assessment_summary',
        ];
        if (Schema::hasColumn('psychological_test_results', 'scoring_snapshot')) {
            $resultColumns[] = 'scoring_snapshot';
        }

        $attemptQuery = PsychologicalTestAttempt::whereBelongsTo($profile)
            ->whereNotNull('submitted_at')
            ->whereIn('scoring_version', $supportedVersions)
            ->with([
                'test:id,title,recognized_score_policy',
                'result' => fn (HasOne $result) => $result
                    ->where('jobseeker_profile_id', $profile->id)
                    ->whereIn('scoring_version', $supportedVersions)
                    ->select($resultColumns),
            ])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        if ($testId !== null) {
            $attemptQuery->where('psychological_test_id', $testId);
        }

        $attempts = $attemptQuery->get([
            'id',
            'psychological_test_id',
            'test_title',
            'submitted_at',
            'scoring_version',
        ])->filter(
            fn (PsychologicalTestAttempt $attempt): bool => $attempt->result !== null
                && $attempt->result->psychological_test_id === $attempt->psychological_test_id
        )->values();

        if ($attempts->isEmpty()) {
            return null;
        }

        // Fokus pada paket terakhir yang diikuti peserta jika $testId tidak ditentukan
        $targetTestId = $testId ?? $attempts->first()->psychological_test_id;
        $packageAttempts = $attempts->where('psychological_test_id', $targetTestId)->values();

        return $this->pickRecognizedFromPackageAttempts($packageAttempts);
    }

    /**
     * Mengembalikan peta [psychological_test_id => recognized_attempt_id] untuk menandai hasil diakui di halaman riwayat.
     *
     * @return array<int, int>
     */
    public function recognizedAttemptIdsByTest(JobseekerProfile $profile): array
    {
        if (! Schema::hasColumn('psychological_test_attempts', 'submitted_at')
            || ! Schema::hasColumn('psychological_test_attempts', 'scoring_version')
            || ! Schema::hasColumn('psychological_test_results', 'psychological_test_attempt_id')
            || ! Schema::hasColumn('psychological_test_results', 'scoring_version')) {
            return [];
        }

        $supportedVersions = [
            PsychologicalTestPracticeScoring::VERSION,
            PsychologicalTestConfigurableScoring::VERSION,
        ];

        $attempts = PsychologicalTestAttempt::whereBelongsTo($profile)
            ->whereNotNull('submitted_at')
            ->whereIn('scoring_version', $supportedVersions)
            ->with([
                'test:id,recognized_score_policy',
                'result' => fn (HasOne $result) => $result
                    ->where('jobseeker_profile_id', $profile->id)
                    ->whereIn('scoring_version', $supportedVersions)
                    ->select('psychological_test_attempt_id', 'psychological_test_id', 'total_score'),
            ])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get(['id', 'psychological_test_id', 'submitted_at', 'scoring_version'])
            ->filter(
                fn (PsychologicalTestAttempt $attempt): bool => $attempt->result !== null
                    && $attempt->result->psychological_test_id === $attempt->psychological_test_id
            );

        $map = [];
        foreach ($attempts->groupBy('psychological_test_id') as $testId => $group) {
            $picked = $this->pickRecognizedFromPackageAttempts($group->values());
            if ($picked !== null) {
                $map[(int) $testId] = $picked->id;
            }
        }

        return $map;
    }

    /**
     * @param  Collection<int, PsychologicalTestAttempt>  $attempts
     */
    private function pickRecognizedFromPackageAttempts(Collection $attempts): ?PsychologicalTestAttempt
    {
        if ($attempts->isEmpty()) {
            return null;
        }

        $policy = $attempts->first()->test?->recognized_score_policy ?: self::SCORE_POLICY_LATEST;

        return match ($policy) {
            self::SCORE_POLICY_HIGHEST => $attempts->sort(function (PsychologicalTestAttempt $a, PsychologicalTestAttempt $b): int {
                $scoreCmp = ($b->result?->total_score ?? -1) <=> ($a->result?->total_score ?? -1);
                if ($scoreCmp !== 0) {
                    return $scoreCmp;
                }

                return $b->submitted_at <=> $a->submitted_at ?: $b->id <=> $a->id;
            })->first(),
            self::SCORE_POLICY_FIRST => $attempts->sort(function (PsychologicalTestAttempt $a, PsychologicalTestAttempt $b): int {
                return $a->submitted_at <=> $b->submitted_at ?: $a->id <=> $b->id;
            })->first(),
            default => $attempts->sort(function (PsychologicalTestAttempt $a, PsychologicalTestAttempt $b): int {
                return $b->submitted_at <=> $a->submitted_at ?: $b->id <=> $a->id;
            })->first(),
        };
    }
}
