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
        if (! $test->is_active) {
            $this->reject($test, 'inactive', message: 'Paket tes psikologi belum aktif.');
        }
        if (! $this->integer($test->getRawOriginal('duration_minutes')) || $test->duration_minutes <= 0) {
            $this->reject($test, 'invalid_duration', message: 'Durasi paket tes psikologi tidak valid.');
        }
        if ($questions->isEmpty()) {
            $this->reject($test, 'no_questions', message: 'Paket tes psikologi belum memiliki soal.');
        }
        if ($test->min_questions_per_package !== null && $questions->count() < (int) $test->min_questions_per_package) {
            $this->reject($test, 'below_min_questions', message: "Jumlah soal pada paket ({$questions->count()}) belum memenuhi batas minimal ({$test->min_questions_per_package} soal).");
        }
        if ($test->max_questions_per_package !== null && $questions->count() > (int) $test->max_questions_per_package) {
            $this->reject($test, 'above_max_questions', message: "Jumlah soal pada paket ({$questions->count()}) melebihi batas maksimal ({$test->max_questions_per_package} soal).");
        }
        $supportedVersions = [
            PsychologicalTestPracticeScoring::VERSION,
            PsychologicalTestConfigurableScoring::VERSION,
        ];
        if (! in_array($test->scoring_version, $supportedVersions, true)) {
            $this->reject($test, 'unsupported_scoring_version', message: 'Versi penilaian paket tes belum dikonfigurasi atau belum didukung. Hubungi pengelola tes.');
        }

        $configurableMode = null;
        if ($test->scoring_version === PsychologicalTestConfigurableScoring::VERSION) {
            try {
                $normalizedConfig = PsychologicalTestConfigurableScoring::normalizeConfig($test->scoring_config);
                $configurableMode = $normalizedConfig['calculation_mode'];
            } catch (DomainException $exception) {
                $this->reject($test, 'invalid_scoring_config', message: $exception->getMessage());
            }
        }
        if (! $this->text($test->title, 255)) {
            $this->reject($test, 'invalid_text', field: 'title');
        }

        $snapshots = [];
        $categories = [];
        foreach ($questions as $question) {
            $id = $question->getKey();
            foreach (['question_text' => null, 'category' => 50] as $field => $length) {
                if (! $this->text($question->getAttribute($field), $length)) {
                    $this->reject($test, 'invalid_text', $id, $field);
                }
            }
            if (! $this->integer($question->getRawOriginal('question_order'))) {
                $this->reject($test, 'invalid_integer', $id, 'question_order');
            }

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

            $category = $question->category;
            $categories[$category] ??= ['minimum' => 0, 'maximum' => 0, 'count' => 0];
            $categories[$category]['minimum'] += min($scores);
            $categories[$category]['maximum'] += max($scores);
            $categories[$category]['count']++;
            $snapshots[] = [
                'source_question_id' => $id,
                'question_text' => $question->question_text,
                'category' => $category,
                'question_order' => (int) $question->getRawOriginal('question_order'),
                'options' => $options,
                'scores' => $scores,
            ];
        }

        if ($test->min_questions_per_category !== null) {
            $minPerCat = (int) $test->min_questions_per_category;
            foreach ($categories as $range) {
                if ($range['count'] < $minPerCat) {
                    $this->reject($test, 'below_min_questions_per_category', message: "Setiap kategori soal pada paket wajib memiliki minimal {$minPerCat} soal.");
                }
            }
        }

        if ($configurableMode === PsychologicalTestConfigurableScoring::MODE_PERCENTAGE_MAX) {
            foreach ($categories as $range) {
                if (! is_int($range['maximum']) || $range['maximum'] <= 0) {
                    $this->reject($test, 'invalid_score_range');
                }
            }
            $totalMaximum = array_sum(array_column($categories, 'maximum'));
            if (! is_int($totalMaximum) || $totalMaximum <= 0) {
                $this->reject($test, 'invalid_score_range');
            }
        } else {
            foreach ($categories as $range) {
                $this->validateRange($test, $range['minimum'], $range['maximum']);
            }
            $this->validateRange($test, array_sum(array_column($categories, 'minimum')), array_sum(array_column($categories, 'maximum')));
        }

        return $snapshots;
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
