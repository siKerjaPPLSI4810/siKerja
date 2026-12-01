<?php

namespace App\Http\Requests\Government;

use App\Services\PsychologicalTestPracticeScoring;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePsychologicalTestRequest extends FormRequest
{
    public const SUPPORTED_SCORING_VERSIONS = [
        PsychologicalTestPracticeScoring::VERSION => 'practice-min-max-v1 — Normalisasi Min-Max (1–100, pembulatan half-up)',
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

        $this->merge([
            'scoring_version' => $scoringVersion,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255', 'regex:/\S/'],
            'description' => ['nullable', 'string', 'max:5000'],
            'duration_minutes' => ['required', 'regex:/^[0-9]+$/', 'integer', 'min:1', 'max:1440'],
            'scoring_version' => ['nullable', 'string', 'max:40', Rule::in(array_keys(self::SUPPORTED_SCORING_VERSIONS))],
            'is_active' => ['required', 'boolean'],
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
        ];
    }
}
