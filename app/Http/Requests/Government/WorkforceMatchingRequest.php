<?php

namespace App\Http\Requests\Government;

use Illuminate\Foundation\Http\FormRequest;

class WorkforceMatchingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'job_posting_id' => ['nullable', 'integer', 'min:1'],
            'category' => ['nullable', 'string', 'max:100'],
            'education' => ['nullable', 'string', 'max:50'],
            'skill' => ['nullable', 'string', 'max:150'],
            'requirement' => ['nullable', 'string', 'max:200'],
            'location' => ['nullable', 'string', 'max:100'],
            'min_score' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'job_posting_id.integer' => 'Pilihan lowongan industri tidak valid.',
            'min_score.integer' => 'Skor kecocokan minimum harus berupa angka bulat.',
            'min_score.min' => 'Skor kecocokan minimum bernilai 0 sampai 100.',
            'min_score.max' => 'Skor kecocokan minimum bernilai 0 sampai 100.',
        ];
    }
}
