<?php

namespace App\Http\Requests\Government;

use App\Services\PsychologicalTestConfigurableScoring;
use App\Services\PsychologicalTestPracticeScoring;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePsychologicalTestRequest extends FormRequest
{
    public const SUPPORTED_SCORING_VERSIONS = [
        PsychologicalTestPracticeScoring::VERSION => 'practice-min-max-v1 — Standar Latihan Min-Max (1–100, tetap)',
        PsychologicalTestConfigurableScoring::VERSION => 'admin-configurable-v1 — Aturan Penilaian Kustom (Dapat Diatur Admin)',
    ];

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

        $this->merge([
            'scoring_version' => $scoringVersion,
            'is_active' => $this->boolean('is_active'),
            'scoring_passing_score' => $passingScore,
        ]);
    }

    public function rules(): array
    {
        $isConfigurable = $this->input('scoring_version') === PsychologicalTestConfigurableScoring::VERSION;

        return [
            'title' => ['required', 'string', 'max:255', 'regex:/\S/'],
            'description' => ['nullable', 'string', 'max:5000'],
            'duration_minutes' => ['required', 'regex:/^[0-9]+$/', 'integer', 'min:1', 'max:1440'],
            'scoring_version' => ['nullable', 'string', 'max:40', Rule::in(array_keys(self::SUPPORTED_SCORING_VERSIONS))],
            'is_active' => ['required', 'boolean'],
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
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul paket tes psikologi wajib diisi.',
            'title.max' => 'Judul paket tes maksimal 255 karakter.',
            'title.regex' => 'Judul paket tes tidak boleh hanya berisi spasi.',
            'duration_minutes.required' => 'Durasi pengerjaan tes wajib diisi.',
            'duration_minutes.regex' => 'Durasi harus berupa bilangan bulat positif.',
            'duration_minutes.integer' => 'Durasi harus berupa bilangan bulat positif.',
            'duration_minutes.min' => 'Durasi pengerjaan minimal 1 menit.',
            'duration_minutes.max' => 'Durasi pengerjaan maksimal 1440 menit.',
            'scoring_version.in' => 'Versi aturan penilaian yang dipilih belum didukung oleh kalkulator penilaian.',
            'scoring_calculation_mode.required' => 'Metode perhitungan skor wajib dipilih untuk aturan kustom.',
            'scoring_calculation_mode.in' => 'Metode perhitungan skor tidak valid.',
            'scoring_scale_min.required' => 'Skala skor minimum wajib diisi.',
            'scoring_scale_max.required' => 'Skala skor maksimum wajib diisi.',
            'scoring_scale_max.gt' => 'Skala skor maksimum harus lebih besar dari skala minimum.',
            'scoring_passing_score.gte' => 'Ambang skor standar tidak boleh lebih kecil dari skala minimum.',
            'scoring_passing_score.lte' => 'Ambang skor standar tidak boleh melebihi skala maksimum.',
        ];
    }
}
