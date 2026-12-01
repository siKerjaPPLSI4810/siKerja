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
            return PsychologicalTest::create([
                'title' => trim((string) $data['title']),
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                'duration_minutes' => (int) $data['duration_minutes'],
                'scoring_version' => filled($data['scoring_version'] ?? null) ? trim((string) $data['scoring_version']) : null,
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

            $locked->update([
                'title' => trim((string) $data['title']),
                'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                'duration_minutes' => (int) $data['duration_minutes'],
                'scoring_version' => filled($data['scoring_version'] ?? null) ? trim((string) $data['scoring_version']) : null,
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);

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

        $checks = [
            [
                'label' => 'Status Paket Aktif',
                'passed' => (bool) $test->is_active,
                'detail' => $test->is_active ? 'Paket aktif.' : 'Paket belum diaktifkan.',
            ],
            [
                'label' => 'Versi Aturan Penilaian',
                'passed' => $test->scoring_version === PsychologicalTestPracticeScoring::VERSION,
                'detail' => $test->scoring_version === PsychologicalTestPracticeScoring::VERSION
                    ? 'Terpasang: '.$test->scoring_version
                    : 'Belum ditetapkan secara eksplisit (wajib pilih '.PsychologicalTestPracticeScoring::VERSION.').',
            ],
            [
                'label' => 'Durasi & Judul Paket',
                'passed' => (int) $test->duration_minutes > 0 && trim((string) $test->title) !== '',
                'detail' => $test->duration_minutes.' menit.',
            ],
            [
                'label' => 'Ketersediaan Soal',
                'passed' => $questions->isNotEmpty(),
                'detail' => $questions->count().' soal tersedia.',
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
        $statusMessage = 'Paket valid dan siap digunakan oleh pencari kerja pada PBI 1.3.1.';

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
