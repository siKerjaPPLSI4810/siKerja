<?php

namespace App\Services;

use App\Models\PsychologicalTestAttempt;
use DomainException;

class PsychologicalTestPracticeScoring
{
    public const VERSION = 'practice-min-max-v1';

    public function calculate(PsychologicalTestAttempt $attempt): array
    {
        $questions = $attempt->questions()->with('answer')->get();
        if ($questions->isEmpty()) {
            throw new DomainException('Snapshot tes tidak memiliki soal.');
        }

        $categories = [];
        foreach ($questions as $question) {
            $scores = $question->scores;
            $options = $question->options;
            $selected = $question->answer?->selected_option;
            $keys = ['a', 'b', 'c', 'd'];
            $category = $question->category;

            if (trim($category) === '' || trim($question->question_text) === ''
                || ! is_array($scores) || ! is_array($options)
                || count($scores) !== 4 || count($options) !== 4
                || array_diff($keys, array_keys($scores)) !== []
                || array_diff($keys, array_keys($options)) !== []
                || array_filter($scores, 'is_int') !== $scores
                || array_filter($options, fn ($option) => is_string($option) && trim($option) !== '') !== $options) {
                throw new DomainException('Snapshot soal atau bobot tidak valid.');
            }

            if (! in_array($selected, $keys, true)) {
                throw new DomainException('Pilihan jawaban snapshot belum lengkap atau tidak valid.');
            }

            $categories[$category] ??= ['earned' => 0, 'minimum' => 0, 'maximum' => 0];
            $categories[$category]['earned'] += $scores[$selected];
            $categories[$category]['minimum'] += min($scores);
            $categories[$category]['maximum'] += max($scores);
        }

        return [
            'total_score' => $this->normalize(
                array_sum(array_column($categories, 'earned')),
                array_sum(array_column($categories, 'minimum')),
                array_sum(array_column($categories, 'maximum')),
            ),
            'category_scores' => array_map(fn (array $points): int => $this->normalize(...$points), $categories),
        ];
    }

    private function normalize(int $earned, int $minimum, int $maximum): int
    {
        if ($minimum === $maximum) {
            throw new DomainException('Rentang skor tes atau kategori bernilai nol.');
        }

        return (int) round(1 + 99 * (($earned - $minimum) / ($maximum - $minimum)), 0, PHP_ROUND_HALF_UP);
    }
}
