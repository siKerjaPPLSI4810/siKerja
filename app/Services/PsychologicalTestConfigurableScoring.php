<?php

namespace App\Services;

use App\Models\PsychologicalTestAttempt;
use DomainException;

class PsychologicalTestConfigurableScoring
{
    public const VERSION = 'admin-configurable-v1';

    public const MODE_MIN_MAX = 'min_max';

    public const MODE_PERCENTAGE_MAX = 'percentage_max';

    public const MODE_CATEGORY_EQUAL = 'category_equal';

    public const CALCULATION_MODES = [
        self::MODE_MIN_MAX => 'Normalisasi Min–Maks (berdasarkan rentang bobot soal)',
        self::MODE_PERCENTAGE_MAX => 'Proporsi dari Skor Maksimum (skor diperoleh / skor maks)',
        self::MODE_CATEGORY_EQUAL => 'Rata-rata Setara Antar-Kategori (bobot kategori seimbang)',
    ];

    /**
     * @return array{
     *     rule_label: string,
     *     calculation_mode: string,
     *     scale_min: int,
     *     scale_max: int,
     *     passing_score: ?int,
     *     category_weights: array<string, int>
     * }
     */
    public static function defaults(): array
    {
        return [
            'rule_label' => 'Aturan Penilaian Kustom Admin',
            'calculation_mode' => self::MODE_MIN_MAX,
            'scale_min' => 1,
            'scale_max' => 100,
            'passing_score' => null,
            'category_weights' => [],
        ];
    }

    /**
     * Menormalisasi dan memvalidasi konfigurasi aturan penilaian kustom.
     *
     * @param  mixed  $raw
     * @return array{
     *     rule_label: string,
     *     calculation_mode: string,
     *     scale_min: int,
     *     scale_max: int,
     *     passing_score: ?int,
     *     category_weights: array<string, int>
     * }
     */
    public static function normalizeConfig(mixed $raw): array
    {
        $defaults = self::defaults();
        $data = is_array($raw) ? $raw : [];

        $label = isset($data['rule_label']) && is_string($data['rule_label']) && trim($data['rule_label']) !== ''
            ? mb_substr(trim($data['rule_label']), 0, 120)
            : $defaults['rule_label'];

        $mode = isset($data['calculation_mode']) && is_string($data['calculation_mode'])
            ? trim($data['calculation_mode'])
            : $defaults['calculation_mode'];

        if (! array_key_exists($mode, self::CALCULATION_MODES)) {
            throw new DomainException('Metode perhitungan aturan penilaian tidak didukung.');
        }

        $scaleMin = $data['scale_min'] ?? $defaults['scale_min'];
        $scaleMax = $data['scale_max'] ?? $defaults['scale_max'];

        if (! is_int($scaleMin) && ! (is_string($scaleMin) && preg_match('/^[0-9]+$/', $scaleMin) === 1)) {
            throw new DomainException('Skala skor minimum harus berupa bilangan bulat non-negatif.');
        }
        if (! is_int($scaleMax) && ! (is_string($scaleMax) && preg_match('/^[0-9]+$/', $scaleMax) === 1)) {
            throw new DomainException('Skala skor maksimum harus berupa bilangan bulat positif.');
        }

        $scaleMin = (int) $scaleMin;
        $scaleMax = (int) $scaleMax;

        if ($scaleMin < 0 || $scaleMax <= $scaleMin || $scaleMax > 10000) {
            throw new DomainException('Rentang skala skor tidak valid (maksimum harus lebih besar dari minimum, maks 10000).');
        }

        $passingScore = $data['passing_score'] ?? null;
        if ($passingScore === '' || $passingScore === null) {
            $passingScore = null;
        } else {
            if (! is_int($passingScore) && ! (is_string($passingScore) && preg_match('/^[0-9]+$/', $passingScore) === 1)) {
                throw new DomainException('Ambang skor standar harus berupa bilangan bulat.');
            }
            $passingScore = (int) $passingScore;
            if ($passingScore < $scaleMin || $passingScore > $scaleMax) {
                throw new DomainException("Ambang skor standar harus berada di antara {$scaleMin} dan {$scaleMax}.");
            }
        }

        $weights = [];
        if (isset($data['category_weights']) && is_array($data['category_weights'])) {
            foreach ($data['category_weights'] as $cat => $weight) {
                if (! is_string($cat) || trim($cat) === '' || $weight === '' || $weight === null) {
                    continue;
                }
                if (! is_int($weight) && ! (is_string($weight) && preg_match('/^[0-9]+$/', $weight) === 1)) {
                    throw new DomainException('Bobot kategori harus berupa bilangan bulat positif.');
                }
                $intWeight = (int) $weight;
                if ($intWeight < 1 || $intWeight > 100) {
                    throw new DomainException('Bobot kategori harus berada di antara 1 sampai 100.');
                }
                $weights[trim($cat)] = $intWeight;
            }
        }

        return [
            'rule_label' => $label,
            'calculation_mode' => $mode,
            'scale_min' => $scaleMin,
            'scale_max' => $scaleMax,
            'passing_score' => $passingScore,
            'category_weights' => $weights,
        ];
    }

    /**
     * Menghitung skor sesi berdasarkan konfigurasi snapshot yang diatur admin.
     *
     * @return array{
     *     total_score: int,
     *     category_scores: array<string, int>,
     *     passed_standard: ?bool,
     *     assessment_summary: string,
     *     scoring_snapshot: array<string, mixed>
     * }
     */
    public function calculate(PsychologicalTestAttempt $attempt): array
    {
        $config = self::normalizeConfig($attempt->scoring_config);
        $questions = $attempt->questions()->with('answer')->get();

        if ($questions->isEmpty()) {
            throw new DomainException('Snapshot tes tidak memiliki soal.');
        }

        $categories = [];
        $keys = ['a', 'b', 'c', 'd'];

        foreach ($questions as $question) {
            $scores = $question->scores;
            $options = $question->options;
            $selected = $question->answer?->selected_option;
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

        $categoryScores = [];
        foreach ($categories as $category => $points) {
            $categoryScores[$category] = $this->scorePoints(
                $points['earned'],
                $points['minimum'],
                $points['maximum'],
                $config['calculation_mode'],
                $config['scale_min'],
                $config['scale_max'],
            );
        }

        if ($config['calculation_mode'] === self::MODE_CATEGORY_EQUAL || $config['category_weights'] !== []) {
            $weightedSum = 0.0;
            $totalWeight = 0;

            foreach ($categoryScores as $category => $score) {
                $weight = $config['category_weights'][$category] ?? 1;
                $weightedSum += $score * $weight;
                $totalWeight += $weight;
            }

            $totalScore = $totalWeight > 0
                ? (int) round($weightedSum / $totalWeight, 0, PHP_ROUND_HALF_UP)
                : $config['scale_min'];
        } else {
            $totalScore = $this->scorePoints(
                array_sum(array_column($categories, 'earned')),
                array_sum(array_column($categories, 'minimum')),
                array_sum(array_column($categories, 'maximum')),
                $config['calculation_mode'],
                $config['scale_min'],
                $config['scale_max'],
            );
        }

        $passedStandard = $config['passing_score'] !== null
            ? $totalScore >= $config['passing_score']
            : null;

        $summary = $this->buildSummary($config, $totalScore, $passedStandard);

        return [
            'total_score' => $totalScore,
            'category_scores' => $categoryScores,
            'passed_standard' => $passedStandard,
            'assessment_summary' => $summary,
            'scoring_snapshot' => $config,
        ];
    }

    private function scorePoints(
        int $earned,
        int $minimum,
        int $maximum,
        string $mode,
        int $scaleMin,
        int $scaleMax
    ): int {
        if ($mode === self::MODE_PERCENTAGE_MAX) {
            if ($maximum <= 0) {
                throw new DomainException('Skor maksimum harus bernilai positif untuk mode persentase.');
            }

            $ratio = max(0.0, min(1.0, $earned / $maximum));

            return (int) round($scaleMin + ($scaleMax - $scaleMin) * $ratio, 0, PHP_ROUND_HALF_UP);
        }

        if ($maximum <= $minimum) {
            throw new DomainException('Rentang skor tes atau kategori bernilai nol.');
        }

        $ratio = ($earned - $minimum) / ($maximum - $minimum);

        return (int) round($scaleMin + ($scaleMax - $scaleMin) * $ratio, 0, PHP_ROUND_HALF_UP);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function buildSummary(array $config, int $totalScore, ?bool $passedStandard): string
    {
        $label = $config['rule_label'];
        $scale = "{$config['scale_min']}–{$config['scale_max']}";

        if ($passedStandard === true) {
            return "{$label} (skala {$scale}): Memenuhi ambang standar minimal ({$config['passing_score']}).";
        }

        if ($passedStandard === false) {
            return "{$label} (skala {$scale}): Belum mencapai ambang standar minimal ({$config['passing_score']}).";
        }

        return "{$label} (skala {$scale}): Skor total {$totalScore} / {$config['scale_max']}.";
    }
}
