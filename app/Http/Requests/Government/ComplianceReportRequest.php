<?php

namespace App\Http\Requests\Government;

use App\Services\ComplianceEvaluationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PBI 3.5.2 - Sub-task 3.5.2.3: validasi periode laporan kepatuhan (bulan dan tahun).
 * Sub-task 3.5.2.5: validasi filter provinsi dan hasil evaluasi.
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
            'province' => ['nullable', 'string', 'max:100'],
            'result' => ['nullable', 'string', Rule::in(array_keys(ComplianceEvaluationService::RESULT_LABELS))],
        ];
    }

    public function messages(): array
    {
        return [
            'month.integer' => 'Bulan harus berupa angka.',
            'month.between' => 'Bulan harus antara 1 dan 12.',
            'year.integer' => 'Tahun harus berupa angka.',
            'year.between' => 'Tahun harus antara '.self::MIN_YEAR.' dan '.self::MAX_YEAR.'.',
            'province.max' => 'Nama provinsi maksimal 100 karakter.',
            'result.in' => 'Pilihan hasil evaluasi tidak valid.',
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
            'month' => (int) ($this->validated('month') ?? now('Asia/Jakarta')->month),
            'year' => (int) ($this->validated('year') ?? now('Asia/Jakarta')->year),
        ];
    }

    /**
     * Filter tambahan; nilai kosong berarti tidak difilter.
     *
     * @return array{province: ?string, result: ?string}
     */
    public function filters(): array
    {
        return [
            'province' => filled($this->validated('province')) ? trim((string) $this->validated('province')) : null,
            'result' => filled($this->validated('result')) ? (string) $this->validated('result') : null,
        ];
    }
}