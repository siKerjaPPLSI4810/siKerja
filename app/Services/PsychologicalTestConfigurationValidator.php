<?php

namespace App\Services;

use App\Models\PsychologicalTest;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class PsychologicalTestConfigurationValidator
{
    private const INVALID_CONFIGURATION = 'Konfigurasi paket tes belum siap digunakan. Hubungi pengelola tes.';

    public function snapshots(PsychologicalTest $test, Collection $questions): array
    {
        $configurableMode = $this->validatePackage($test, $questions);

        $snapshots = [];
        $categories = [];
        foreach ($questions as $question) {
            $snapshot = $this->buildQuestionSnapshot($test, $question);
            $category = $snapshot['category'];
            $scores = $snapshot['scores'];

            $categories[$category] ??= ['minimum' => 0, 'maximum' => 0, 'count' => 0];
            $categories[$category]['minimum'] += min($scores);
            $categories[$category]['maximum'] += max($scores);
            $categories[$category]['count']++;
            $snapshots[] = $snapshot;
        }

        $this->validateCategoryMinimums($test, $categories);
        $this->validateCategoryRanges($test, $categories, $configurableMode);

        return $snapshots;
    }

    private function validatePackage(PsychologicalTest $test, Collection $questions): ?string
    {
        if (! $test->is_active) {
            $this->reject($test, 'inactive', message: 'Paket tes psikologi belum aktif.');
        }
        if (! $this->integer($test->getRawOriginal('duration_minutes')) || $test->duration_minutes <= 0) {
            $this->reject($test, 'invalid_duration', message: 'Durasi paket tes psikologi tidak valid.');
        }
        $this->validatePackageQuestionCount($test, $questions);
        $configurableMode = $this->resolveScoringMode($test);
        if (! $this->text($test->title, 255)) {
            $this->reject($test, 'invalid_text', field: 'title');
        }

        return $configurableMode;
    }

    private function validatePackageQuestionCount(PsychologicalTest $test, Collection $questions): void
    {
        if ($questions->isEmpty()) {
            $this->reject($test, 'no_questions', message: 'Paket tes psikologi belum memiliki soal.');
        }
        $count = $questions->count();
        if ($test->min_questions_per_package !== null && $count < (int) $test->min_questions_per_package) {
            $this->reject($test, 'below_min_questions', message: "Jumlah soal pada paket ({$count}) belum memenuhi batas minimal ({$test->min_questions_per_package} soal).");
        }
        if ($test->max_questions_per_package !== null && $count > (int) $test->max_questions_per_package) {
            $this->reject($test, 'above_max_questions', message: "Jumlah soal pada paket ({$count}) melebihi batas maksimal ({$test->max_questions_per_package} soal).");
        }
    }

    private function resolveScoringMode(PsychologicalTest $test): ?string
    {
        $supportedVersions = [
            PsychologicalTestPracticeScoring::VERSION,
            PsychologicalTestConfigurableScoring::VERSION,
        ];
        if (! in_array($test->scoring_version, $supportedVersions, true)) {
            $this->reject($test, 'unsupported_scoring_version', message: 'Versi penilaian paket tes belum dikonfigurasi atau belum didukung. Hubungi pengelola tes.');
        }
        if ($test->scoring_version !== PsychologicalTestConfigurableScoring::VERSION) {
            return null;
        }

        try {
            return PsychologicalTestConfigurableScoring::normalizeConfig($test->scoring_config)['calculation_mode'];
        } catch (DomainException $exception) {
            $this->reject($test, 'invalid_scoring_config', message: $exception->getMessage());
        }
    }

    private function buildQuestionSnapshot(PsychologicalTest $test, object $question): array
    {
        $this->validateQuestionMetadata($test, $question);
        [$options, $scores] = $this->extractOptionsAndScores($test, $question);

        return [
            'source_question_id' => $question->getKey(),
            'question_text' => $question->question_text,
            'category' => $question->category,
            'question_order' => (int) $question->getRawOriginal('question_order'),
            'options' => $options,
            'scores' => $scores,
        ];
    }

    private function validateQuestionMetadata(PsychologicalTest $test, object $question): void
    {
        $id = $question->getKey();
        foreach (['question_text' => null, 'category' => 50] as $field => $length) {
            if (! $this->text($question->getAttribute($field), $length)) {
                $this->reject($test, 'invalid_text', $id, $field);
            }
        }
        if (! $this->integer($question->getRawOriginal('question_order'))) {
            $this->reject($test, 'invalid_integer', $id, 'question_order');
        }
    }

    private function extractOptionsAndScores(PsychologicalTest $test, object $question): array
    {
        $id = $question->getKey();
        $options = [];
        $scores = [];
        foreach (['a', 'b', 'c', 'd'] as $option) {
            if (! $this->text($question->getAttribute("option_{$option}"), 255)) {
                $this->reject($test, 'invalid_option', $id, "option_{$option}");
            }
            $rawScore = $question->getRawOriginal("score_{$option}");
            if (! $this->integer($rawScore)) {
                $this->reject($test, 'invalid_weight', $id, "score_{$option}");
            }
            $options[$option] = $question->getAttribute("option_{$option}");
            $scores[$option] = (int) $rawScore;
        }

        return [$options, $scores];
    }

    private function validateCategoryMinimums(PsychologicalTest $test, array $categories): void
    {
        if ($test->min_questions_per_category === null) {
            return;
        }

        $minPerCat = (int) $test->min_questions_per_category;
        foreach ($categories as $range) {
            if ($range['count'] < $minPerCat) {
                $this->reject($test, 'below_min_questions_per_category', message: "Setiap kategori soal pada paket wajib memiliki minimal {$minPerCat} soal.");
            }
        }
    }

    private function validateCategoryRanges(PsychologicalTest $test, array $categories, ?string $configurableMode): void
    {
        if ($configurableMode === PsychologicalTestConfigurableScoring::MODE_PERCENTAGE_MAX) {
            $this->validatePercentageMaxRanges($test, $categories);

            return;
        }

        foreach ($categories as $range) {
            $this->validateRange($test, $range['minimum'], $range['maximum']);
        }
        $this->validateRange($test, array_sum(array_column($categories, 'minimum')), array_sum(array_column($categories, 'maximum')));
    }

    private function validatePercentageMaxRanges(PsychologicalTest $test, array $categories): void
    {
        foreach ($categories as $range) {
            if (! is_int($range['maximum']) || $range['maximum'] <= 0) {
                $this->reject($test, 'invalid_score_range');
            }
        }
        $totalMaximum = array_sum(array_column($categories, 'maximum'));
        if (! is_int($totalMaximum) || $totalMaximum <= 0) {
            $this->reject($test, 'invalid_score_range');
        }
    }

    private function integer(mixed $value): bool
    {
        // PDO may return integer columns as decimal strings. Reject coercion of other types.
        return (is_int($value) || (is_string($value) && preg_match('/^[+-]?[0-9]+$/D', $value) === 1))
            && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => -2147483648, 'max_range' => 2147483647]]) !== false;
    }

    private function text(mixed $value, ?int $maximum = null): bool
    {
        return is_string($value) && trim($value) !== '' && ($maximum === null || mb_strlen($value) <= $maximum);
    }

    private function validateRange(PsychologicalTest $test, int|float $minimum, int|float $maximum): void
    {
        if (! is_int($minimum) || ! is_int($maximum) || ! is_int($maximum - $minimum) || $maximum <= $minimum) {
            $this->reject($test, 'invalid_score_range');
        }
    }

    private function reject(PsychologicalTest $test, string $reason, ?int $questionId = null, ?string $field = null, string $message = self::INVALID_CONFIGURATION): never
    {
        Log::warning('Psychological test configuration rejected.', [
            'psychological_test_id' => $test->getKey(),
            'source_question_id' => $questionId,
            'field' => $field,
            'reason' => $reason,
        ]);

        throw new DomainException($message);
    }
}
