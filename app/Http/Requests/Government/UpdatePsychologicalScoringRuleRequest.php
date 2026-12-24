<?php

namespace App\Http\Requests\Government;

use App\Services\PsychologicalTestConfigurableScoring;
use App\Services\PsychologicalTestPolicyService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePsychologicalScoringRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $scoringVersion = $this->input('scoring_version');
        if (is_string($scoringVersion) && trim($scoringVersion) === '') {
            $scoringVersion = null;
        }

        $passingScore = $this->input('scoring_passing_score');
        if (is_string($passingScore) && trim($passingScore) === '') {
            $passingScore = null;
        }

        $nullableInt = function (string $field): mixed {
            $val = $this->input($field);
            if ($val === null || (is_string($val) && trim($val) === '')) {
                return null;
            }

            return $val;
        };

        $cooldown = $nullableInt('cooldown_days');
        if ($cooldown === '0' || $cooldown === 0) {
            $cooldown = null;
        }

        $merge = [
            'scoring_version' => $scoringVersion,
            'scoring_passing_score' => $passingScore,
        ];

        if ($this->has('max_attempts')) {
            $merge['max_attempts'] = $nullableInt('max_attempts');
        }
        if ($this->has('cooldown_days')) {
            $merge['cooldown_days'] = $cooldown;
        }
        if ($this->has('recognized_score_policy')) {
            $merge['recognized_score_policy'] = filled($this->input('recognized_score_policy'))
                ? trim((string) $this->input('recognized_score_policy'))
                : PsychologicalTestPolicyService::SCORE_POLICY_LATEST;
        }
        if ($this->has('min_questions_per_package')) {
            $merge['min_questions_per_package'] = $nullableInt('min_questions_per_package');
        }
        if ($this->has('max_questions_per_package')) {
            $merge['max_questions_per_package'] = $nullableInt('max_questions_per_package');
        }
        if ($this->has('min_questions_per_category')) {
            $merge['min_questions_per_category'] = $nullableInt('min_questions_per_category');
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        $isConfigurable = $this->input('scoring_version') === PsychologicalTestConfigurableScoring::VERSION;

        return [
            'scoring_version' => ['nullable', 'string', 'max:40', Rule::in(array_keys(SavePsychologicalTestRequest::SUPPORTED_SCORING_VERSIONS))],
            'scoring_rule_label' => ['nullable', 'string', 'max:120'],
            'scoring_calculation_mode' => [
                $isConfigurable ? 'required' : 'nullable',
                'string',
                Rule::in(array_keys(PsychologicalTestConfigurableScoring::CALCULATION_MODES)),
            ],
            'scoring_scale_min' => [$isConfigurable ? 'required' : 'nullable', 'integer', 'min:0', 'max:9999'],
            'scoring_scale_max' => [$isConfigurable ? 'required' : 'nullable', 'integer', 'gt:scoring_scale_min', 'max:10000'],
            'scoring_passing_score' => [
                'nullable',
                'integer',
                ...($isConfigurable ? ['gte:scoring_scale_min', 'lte:scoring_scale_max'] : []),
            ],
            'scoring_category_weights' => ['nullable', 'array'],
            'scoring_category_weights.*' => ['nullable', 'integer', 'min:1', 'max:100'],
            'max_attempts' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
            'cooldown_days' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:365'],
            'recognized_score_policy' => ['sometimes', 'required', 'string', Rule::in(array_keys(PsychologicalTestPolicyService::SCORE_POLICIES))],
            'min_questions_per_package' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
            'max_questions_per_package' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
                'max:500',
                ...(filled($this->input('min_questions_per_package')) ? ['gte:min_questions_per_package'] : []),
            ],
            'min_questions_per_category' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return [
            'scoring_version.in' => 'Versi aturan penilaian yang dipilih belum didukung.',
            'scoring_calculation_mode.required' => 'Metode perhitungan skor wajib dipilih.',
            'scoring_calculation_mode.in' => 'Metode perhitungan skor tidak valid.',
            'scoring_scale_min.required' => 'Skala skor minimum wajib diisi.',
            'scoring_scale_max.required' => 'Skala skor maksimum wajib diisi.',
            'scoring_scale_max.gt' => 'Skala skor maksimum harus lebih besar dari skala minimum.',
            'scoring_passing_score.gte' => 'Ambang skor standar tidak boleh kurang dari skala minimum.',
            'scoring_passing_score.lte' => 'Ambang skor standar tidak boleh lebih dari skala maksimum.',
            'scoring_category_weights.*.integer' => 'Bobot kategori harus berupa bilangan bulat (1–100).',
            'scoring_category_weights.*.min' => 'Bobot kategori minimal 1.',
            'scoring_category_weights.*.max' => 'Bobot kategori maksimal 100.',
            'max_attempts.integer' => 'Batas percobaan harus berupa bilangan bulat.',
            'max_attempts.min' => 'Batas percobaan minimal 1 kali.',
            'cooldown_days.integer' => 'Masa tunggu harus berupa bilangan bulat (hari).',
            'recognized_score_policy.in' => 'Kebijakan skor yang diakui tidak valid.',
            'max_questions_per_package.gte' => 'Batas maksimal soal harus sama atau lebih besar dari batas minimal.',
        ];
    }
}
