<?php

namespace App\Services;

use App\Models\PsychologicalAttemptQuestion;
use App\Models\PsychologicalTestAttempt;
use DomainException;

class PsychologicalTestPracticeScoring
{
    public const VERSION = 'practice-min-max-v1';

    private const OPTION_KEYS = ['a', 'b', 'c', 'd'];

    public function calculate(PsychologicalTestAttempt $attempt): array
    {
        $questions = $attempt->questions()->with('answer')->get();
        if ($questions->isEmpty()) {
            throw new DomainException('Snapshot tes tidak memiliki soal.');
        }

        $categories = [];
        foreach ($questions as $question) {
            $selected = $this->validateQuestionAndAnswer($question);
            $scores = $question->scores;
            $category = $question->category;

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

    private function validateQuestionAndAnswer(PsychologicalAttemptQuestion $question): string
    {
        if (! $this->hasValidQuestion($question)) {
            throw new DomainException('Snapshot soal atau bobot tidak valid.');
        }

        $selected = $question->answer?->selected_option;
        if (! in_array($selected, self::OPTION_KEYS, true)) {
            throw new DomainException('Pilihan jawaban snapshot belum lengkap atau tidak valid.');
        }

        return $selected;
    }

    private function hasValidQuestion(PsychologicalAttemptQuestion $question): bool
    {
        return $this->hasValidTexts($question)
            && $this->hasValidOptions($question->options)
            && $this->hasValidScores($question->scores);
    }

    private function hasValidTexts(PsychologicalAttemptQuestion $question): bool
    {
        return trim($question->category) !== '' && trim($question->question_text) !== '';
    }

    private function hasValidOptions(mixed $options): bool
    {
        return $this->hasExpectedKeys($options)
            && array_filter($options, fn (mixed $option): bool => is_string($option) && trim($option) !== '') === $options;
    }

    private function hasValidScores(mixed $scores): bool
    {
        return $this->hasExpectedKeys($scores)
            && array_filter($scores, 'is_int') === $scores;
    }

    private function hasExpectedKeys(mixed $values): bool
    {
        return is_array($values)
            && count($values) === count(self::OPTION_KEYS)
            && array_diff(self::OPTION_KEYS, array_keys($values)) === [];
    }

    private function normalize(int $earned, int $minimum, int $maximum): int
    {
        if ($minimum === $maximum) {
            throw new DomainException('Rentang skor tes atau kategori bernilai nol.');
        }

        return (int) round(1 + 99 * (($earned - $minimum) / ($maximum - $minimum)), 0, PHP_ROUND_HALF_UP);
    }
}
