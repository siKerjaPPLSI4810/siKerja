<?php

namespace App\Http\Requests\Government;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PBI 3.5.2 - Sub-task 3.5.2.3: validasi periode laporan kepatuhan (bulan dan tahun).
 * Rentang tahun mengikuti batas input laporan gaji perusahaan (2020-2035).
 */
class ComplianceReportRequest extends FormRequest
{
    public const MIN_YEAR = 2020;

    public const MAX_YEAR = 2035;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:'.self::MIN_YEAR.','.self::MAX_YEAR],
        ];
    }

    public function messages(): array
    {
        return [
            'month.integer' => 'Bulan harus berupa angka.',
            'month.between' => 'Bulan harus antara 1 dan 12.',
            'year.integer' => 'Tahun harus berupa angka.',
            'year.between' => 'Tahun harus antara '.self::MIN_YEAR.' dan '.self::MAX_YEAR.'.',
        ];
    }

    /**
     * Periode yang dipilih; bulan dan tahun berjalan jika tidak diisi.
     *
     * @return array{month: int, year: int}
     */
    public function period(): array
    {
        return [
            'month' => (int) ($this->validated('month') ?? now()->month),
            'year' => (int) ($this->validated('year') ?? now()->year),
        ];
    }
}