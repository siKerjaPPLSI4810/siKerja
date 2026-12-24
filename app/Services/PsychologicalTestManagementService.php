<?php

namespace App\Services;

use App\Models\PsychologicalQuestion;
use App\Models\PsychologicalTest;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PsychologicalTestManagementService
{
    public function __construct(
        private PsychologicalTestConfigurationValidator $validator = new PsychologicalTestConfigurationValidator
    ) {}

    /**
     * Paket aktif utama yang akan disajikan ke pencari kerja pada PBI 1.3.1.
     */
    public function currentServedPackage(): ?PsychologicalTest
    {
        return PsychologicalTest::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * Membuat paket tes psikologi baru.
     *
     * @param  array<string, mixed>  $data
     */
    public function createTest(array $data, User $actor): PsychologicalTest
    {
        return DB::transaction(function () use ($data, $actor): PsychologicalTest {
            $scoringVersion = filled($data['scoring_version'] ?? null) ? trim((string) $data['scoring_version']) : null;

            return PsychologicalTest::create([
                'title' => trim((string) $data['title']),
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                'duration_minutes' => (int) $data['duration_minutes'],
                'scoring_version' => $scoringVersion,
                'scoring_config' => $this->extractScoringConfig($scoringVersion, $data),
                'max_attempts' => isset($data['max_attempts']) ? (int) $data['max_attempts'] : null,
                'cooldown_days' => isset($data['cooldown_days']) && (int) $data['cooldown_days'] > 0 ? (int) $data['cooldown_days'] : null,
                'recognized_score_policy' => $data['recognized_score_policy'] ?? PsychologicalTestPolicyService::SCORE_POLICY_LATEST,
                'min_questions_per_package' => isset($data['min_questions_per_package']) ? (int) $data['min_questions_per_package'] : null,
                'max_questions_per_package' => isset($data['max_questions_per_package']) ? (int) $data['max_questions_per_package'] : null,
                'min_questions_per_category' => isset($data['min_questions_per_category']) ? (int) $data['min_questions_per_category'] : null,
                'is_active' => (bool) ($data['is_active'] ?? false),
                'created_by' => $actor->id,
            ]);
        }, 3);
    }

    /**
     * Memperbarui konfigurasi paket tes dalam transaction dengan row lock pada paket (kontrak PBI 3.3.3).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateTest(PsychologicalTest $test, array $data): PsychologicalTest
    {
        return DB::transaction(function () use ($test, $data): PsychologicalTest {
            $locked = PsychologicalTest::query()->lockForUpdate()->findOrFail($test->getKey());
            $scoringVersion = filled($data['scoring_version'] ?? null) ? trim((string) $data['scoring_version']) : null;

            $locked->update([
                'title' => trim((string) $data['title']),
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                'duration_minutes' => (int) $data['duration_minutes'],
                'scoring_version' => $scoringVersion,
                'scoring_config' => $this->extractScoringConfig($scoringVersion, $data, $locked->scoring_config),
                'max_attempts' => array_key_exists('max_attempts', $data)
                    ? ($data['max_attempts'] !== null ? (int) $data['max_attempts'] : null)
                    : $locked->max_attempts,
                'cooldown_days' => array_key_exists('cooldown_days', $data)
                    ? ($data['cooldown_days'] !== null && (int) $data['cooldown_days'] > 0 ? (int) $data['cooldown_days'] : null)
                    : $locked->cooldown_days,
                'recognized_score_policy' => $data['recognized_score_policy'] ?? ($locked->recognized_score_policy ?: PsychologicalTestPolicyService::SCORE_POLICY_LATEST),
                'min_questions_per_package' => array_key_exists('min_questions_per_package', $data)
                    ? ($data['min_questions_per_package'] !== null ? (int) $data['min_questions_per_package'] : null)
                    : $locked->min_questions_per_package,
                'max_questions_per_package' => array_key_exists('max_questions_per_package', $data)
                    ? ($data['max_questions_per_package'] !== null ? (int) $data['max_questions_per_package'] : null)
                    : $locked->max_questions_per_package,
                'min_questions_per_category' => array_key_exists('min_questions_per_category', $data)
                    ? ($data['min_questions_per_category'] !== null ? (int) $data['min_questions_per_category'] : null)
                    : $locked->min_questions_per_category,
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);

            return $locked->refresh();
        }, 3);
    }

    /**
     * Memperbarui aturan penilaian paket secara langsung (inline) dalam transaction dengan row lock pada paket.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateScoringRule(PsychologicalTest $test, array $data): PsychologicalTest
    {
        return DB::transaction(function () use ($test, $data): PsychologicalTest {
            $locked = PsychologicalTest::query()->lockForUpdate()->findOrFail($test->getKey());
            $scoringVersion = filled($data['scoring_version'] ?? null) ? trim((string) $data['scoring_version']) : null;

            $payload = [
                'scoring_version' => $scoringVersion,
                'scoring_config' => $this->extractScoringConfig($scoringVersion, $data, $locked->scoring_config),
            ];

            if (array_key_exists('max_attempts', $data)) {
                $payload['max_attempts'] = $data['max_attempts'] !== null ? (int) $data['max_attempts'] : null;
            }
            if (array_key_exists('cooldown_days', $data)) {
                $payload['cooldown_days'] = $data['cooldown_days'] !== null && (int) $data['cooldown_days'] > 0 ? (int) $data['cooldown_days'] : null;
            }
            if (array_key_exists('recognized_score_policy', $data)) {
                $payload['recognized_score_policy'] = $data['recognized_score_policy'] ?: PsychologicalTestPolicyService::SCORE_POLICY_LATEST;
            }
            if (array_key_exists('min_questions_per_package', $data)) {
                $payload['min_questions_per_package'] = $data['min_questions_per_package'] !== null ? (int) $data['min_questions_per_package'] : null;
            }
            if (array_key_exists('max_questions_per_package', $data)) {
                $payload['max_questions_per_package'] = $data['max_questions_per_package'] !== null ? (int) $data['max_questions_per_package'] : null;
            }
            if (array_key_exists('min_questions_per_category', $data)) {
                $payload['min_questions_per_category'] = $data['min_questions_per_category'] !== null ? (int) $data['min_questions_per_category'] : null;
            }

            $locked->update($payload);

            return $locked->refresh();
        }, 3);
    }

    /**
     * Mengubah status aktif paket tanpa secara diam-diam menetapkan scoring_version (kontrak PBI 3.3.3).
     */
    public function toggleActive(PsychologicalTest $test): PsychologicalTest
    {
        return DB::transaction(function () use ($test): PsychologicalTest {
            $locked = PsychologicalTest::query()->lockForUpdate()->findOrFail($test->getKey());
            $locked->is_active = ! $locked->is_active;
            $locked->save();

            return $locked->refresh();
        }, 3);
    }

    /**
     * Menjadikan paket terpilih sebagai satu-satunya paket aktif utama untuk PBI 1.3.1
     * tanpa secara diam-diam menetapkan scoring_version (kontrak PBI 3.3.3).
     */
    public function setPrimaryActive(PsychologicalTest $test): PsychologicalTest
    {
        return DB::transaction(function () use ($test): PsychologicalTest {
            $lockedPackages = PsychologicalTest::query()
                ->where(function ($query) use ($test): void {
                    $query->where('is_active', true)
                        ->orWhereKey($test->getKey());
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $target = $lockedPackages->firstWhere('id', $test->getKey());
            if ($target === null) {
                $target = PsychologicalTest::query()->lockForUpdate()->findOrFail($test->getKey());
            }

            foreach ($lockedPackages as $package) {
                if ($package->id !== $target->id && $package->is_active) {
                    $package->is_active = false;
                    $package->save();
                }
            }

            if (! $target->is_active) {
                $target->is_active = true;
                $target->save();
            }

            return $target->refresh();
        }, 3);
    }

    /**
     * Menghapus paket tes jika belum memiliki sesi pengerjaan (attempts) atau hasil tes.
     */
    public function deleteTest(PsychologicalTest $test): void
    {
        DB::transaction(function () use ($test): void {
            $locked = PsychologicalTest::query()->lockForUpdate()->findOrFail($test->getKey());

            if ($locked->attempts()->exists() || $locked->results()->exists()) {
                throw new DomainException('Paket tes tidak dapat dihapus karena sudah memiliki riwayat pengerjaan atau hasil peserta. Nonaktifkan paket jika tidak lagi digunakan.');
            }

            $locked->delete();
        }, 3);
    }

    /**
     * Menambahkan soal baru ke paket dengan row lock pada baris paket sebelum membaca/menulis soal.
     *
     * @param  array<string, mixed>  $data
     */
    public function addQuestion(PsychologicalTest $test, array $data): PsychologicalQuestion
    {
        return DB::transaction(function () use ($test, $data): PsychologicalQuestion {
            $locked = PsychologicalTest::query()->lockForUpdate()->findOrFail($test->getKey());

            return $locked->questions()->create($this->formatQuestionPayload($data));
        }, 3);
    }

    /**
     * Mengubah soal dalam transaction yang mengunci baris paket terlebih dahulu.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateQuestion(PsychologicalTest $test, PsychologicalQuestion $question, array $data): PsychologicalQuestion
    {
        return DB::transaction(function () use ($test, $question, $data): PsychologicalQuestion {
            $locked = PsychologicalTest::query()->lockForUpdate()->findOrFail($test->getKey());
            $target = $locked->questions()->findOrFail($question->getKey());
            $target->update($this->formatQuestionPayload($data));

            return $target->refresh();
        }, 3);
    }

    /**
     * Menghapus soal dalam transaction yang mengunci baris paket terlebih dahulu.
     * Snapshot pada attempt lama tetap utuh sesuai kontrak PBI 1.3.1.
     */
    public function deleteQuestion(PsychologicalTest $test, PsychologicalQuestion $question): void
    {
        DB::transaction(function () use ($test, $question): void {
            $locked = PsychologicalTest::query()->lockForUpdate()->findOrFail($test->getKey());
            $target = $locked->questions()->findOrFail($question->getKey());
            $target->delete();
        }, 3);
    }

    /**
     * Evaluasi kesiapan paket untuk digunakan oleh PBI 1.3.1 beserta ringkasan rentang skor per kategori.
     *
     * @return array{
     *     ready_for_pbi_131: bool,
     *     status_message: string,
     *     checks: list<array{label: string, passed: bool, detail: string}>,
     *     category_summary: array<string, array{question_count: int, min_score: int, max_score: int, range_valid: bool}>,
     *     total_min_score: int,
     *     total_max_score: int,
     *     total_range_valid: bool
     * }
     */
    public function evaluateReadiness(PsychologicalTest $test, ?Collection $questions = null): array
    {
        $questions ??= $test->questions()->get();
        $categorySummary = [];

        foreach ($questions as $q) {
            $cat = (string) $q->category;
            $scores = [(int) $q->score_a, (int) $q->score_b, (int) $q->score_c, (int) $q->score_d];
            $categorySummary[$cat] ??= [
                'question_count' => 0,
                'min_score' => 0,
                'max_score' => 0,
                'range_valid' => false,
            ];
            $categorySummary[$cat]['question_count']++;
            $categorySummary[$cat]['min_score'] += min($scores);
            $categorySummary[$cat]['max_score'] += max($scores);
        }

        $invalidCategories = [];
        foreach ($categorySummary as $cat => &$info) {
            $info['range_valid'] = $info['max_score'] > $info['min_score'];
            if (! $info['range_valid']) {
                $invalidCategories[] = $cat;
            }
        }
        unset($info);

        $totalMin = array_sum(array_column($categorySummary, 'min_score'));
        $totalMax = array_sum(array_column($categorySummary, 'max_score'));
        $totalRangeValid = $questions->isNotEmpty() && $totalMax > $totalMin && $invalidCategories === [];

        $supportedVersions = [
            PsychologicalTestPracticeScoring::VERSION,
            PsychologicalTestConfigurableScoring::VERSION,
        ];
        $versionSupported = in_array($test->scoring_version, $supportedVersions, true);
        $versionDetail = 'Belum ditetapkan secara eksplisit.';
        if ($test->scoring_version === PsychologicalTestPracticeScoring::VERSION) {
            $versionDetail = 'Terpasang: '.$test->scoring_version.' (Min-Max 1–100)';
        } elseif ($test->scoring_version === PsychologicalTestConfigurableScoring::VERSION) {
            $cfg = PsychologicalTestConfigurableScoring::normalizeConfig($test->scoring_config);
            $versionDetail = $cfg['rule_label'].' ('.$cfg['calculation_mode'].', skala '.$cfg['scale_min'].'–'.$cfg['scale_max']
                .($cfg['passing_score'] !== null ? ', ambang '.$cfg['passing_score'] : '').')';
        }

        $checks = [
            [
                'label' => 'Status Paket Aktif',
                'passed' => (bool) $test->is_active,
                'detail' => $test->is_active ? 'Paket aktif.' : 'Paket belum diaktifkan.',
            ],
            [
                'label' => 'Versi Aturan Penilaian',
                'passed' => $versionSupported,
                'detail' => $versionDetail,
            ],
            [
                'label' => 'Durasi & Judul Paket',
                'passed' => (int) $test->duration_minutes > 0 && trim((string) $test->title) !== '',
                'detail' => $test->duration_minutes.' menit.',
            ],
            [
                'label' => 'Ketersediaan & Target Jumlah Soal',
                'passed' => $questions->isNotEmpty()
                    && ($test->min_questions_per_package === null || $questions->count() >= (int) $test->min_questions_per_package)
                    && ($test->max_questions_per_package === null || $questions->count() <= (int) $test->max_questions_per_package)
                    && ($test->min_questions_per_category === null || collect($categorySummary)->every(fn (array $c): bool => $c['question_count'] >= (int) $test->min_questions_per_category)),
                'detail' => $this->formatQuestionTargetDetail($test, $questions->count(), $categorySummary),
            ],
            [
                'label' => 'Rentang Bobot Penilaian (Min < Max per Kategori)',
                'passed' => $totalRangeValid,
                'detail' => $questions->isEmpty()
                    ? 'Tambahkan minimal 1 soal dengan variasi bobot.'
                    : ($totalRangeValid
                        ? "Valid (total rentang {$totalMin} s.d. {$totalMax})."
                        : 'Kategori dengan rentang skor nol: '.implode(', ', $invalidCategories).'.'),
            ],
        ];

        $ready = true;
        $statusMessage = 'Paket valid dan siap dikerjakan oleh pencari kerja.';

        try {
            $this->validator->snapshots($test, $questions);
        } catch (DomainException $exception) {
            $ready = false;
            $statusMessage = $exception->getMessage();
        }

        return [
            'ready_for_pbi_131' => $ready,
            'status_message' => $statusMessage,
            'checks' => $checks,
            'category_summary' => $categorySummary,
            'total_min_score' => $totalMin,
            'total_max_score' => $totalMax,
            'total_range_valid' => $totalRangeValid,
        ];
    }

    /**
     * @param  array<string, array{question_count: int, min_score: int, max_score: int, range_valid: bool}>  $categorySummary
     */
    private function formatQuestionTargetDetail(PsychologicalTest $test, int $count, array $categorySummary): string
    {
        $parts = ["{$count} soal tersedia"];

        if ($test->min_questions_per_package !== null || $test->max_questions_per_package !== null) {
            $min = $test->min_questions_per_package ?? 1;
            $max = $test->max_questions_per_package !== null ? (string) $test->max_questions_per_package : '∞';
            $parts[] = "target paket: {$min}–{$max} soal";
        }

        if ($test->min_questions_per_category !== null) {
            $shortCats = [];
            foreach ($categorySummary as $cat => $info) {
                if ($info['question_count'] < (int) $test->min_questions_per_category) {
                    $shortCats[] = "{$cat} ({$info['question_count']})";
                }
            }
            $parts[] = $shortCats === []
                ? "minimal {$test->min_questions_per_category} soal/kategori terpenuhi"
                : "kategori kurang dari {$test->min_questions_per_category} soal: ".implode(', ', $shortCats);
        }

        return implode(' · ', $parts).'.';
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $existingConfig
     * @return array<string, mixed>|null
     */
    private function extractScoringConfig(?string $scoringVersion, array $data, ?array $existingConfig = null): ?array
    {
        if ($scoringVersion !== PsychologicalTestConfigurableScoring::VERSION) {
            return null;
        }

        $existing = is_array($existingConfig) ? $existingConfig : [];
        $weights = array_key_exists('scoring_category_weights', $data)
            ? ($data['scoring_category_weights'] ?? [])
            : ($existing['category_weights'] ?? []);

        return PsychologicalTestConfigurableScoring::normalizeConfig([
            'rule_label' => $data['scoring_rule_label'] ?? ($existing['rule_label'] ?? null),
            'calculation_mode' => $data['scoring_calculation_mode'] ?? ($existing['calculation_mode'] ?? PsychologicalTestConfigurableScoring::MODE_MIN_MAX),
            'scale_min' => $data['scoring_scale_min'] ?? ($existing['scale_min'] ?? 1),
            'scale_max' => $data['scoring_scale_max'] ?? ($existing['scale_max'] ?? 100),
            'passing_score' => array_key_exists('scoring_passing_score', $data)
                ? $data['scoring_passing_score']
                : ($existing['passing_score'] ?? null),
            'category_weights' => $weights,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function formatQuestionPayload(array $data): array
    {
        return [
            'question_text' => trim((string) $data['question_text']),
            'category' => trim((string) $data['category']),
            'question_order' => (int) $data['question_order'],
            'option_a' => trim((string) $data['option_a']),
            'option_b' => trim((string) $data['option_b']),
            'option_c' => trim((string) $data['option_c']),
            'option_d' => trim((string) $data['option_d']),
            'score_a' => (int) $data['score_a'],
            'score_b' => (int) $data['score_b'],
            'score_c' => (int) $data['score_c'],
            'score_d' => (int) $data['score_d'],
        ];
    }
}
