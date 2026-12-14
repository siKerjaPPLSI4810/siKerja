<?php

namespace App\Http\Requests\Government;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PBI 3.5.1 - Sub-task 3.5.1.5: validasi filter dashboard pengawasan.
 */
class SupervisionDashboardRequest extends FormRequest
{
    public const PERIOD_OPTIONS = [
        'all' => 'Semua periode',
        '30_days' => '30 hari terakhir',
        '90_days' => '90 hari terakhir',
        'this_year' => 'Tahun ini',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period' => ['nullable', 'string', Rule::in(array_keys(self::PERIOD_OPTIONS))],
            'province' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'period.in' => 'Pilihan periode tidak valid.',
            'province.max' => 'Nama provinsi maksimal 100 karakter.',
            'category.max' => 'Nama kategori maksimal 100 karakter.',
        ];
    }
}