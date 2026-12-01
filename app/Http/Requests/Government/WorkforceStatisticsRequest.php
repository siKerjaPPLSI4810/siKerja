<?php

namespace App\Http\Requests\Government;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WorkforceStatisticsRequest extends FormRequest
{
    public const PERIOD_OPTIONS = [
        'all' => 'Semua Periode',
        '7_days' => '7 Hari Terakhir',
        '30_days' => '30 Hari Terakhir',
        '90_days' => '90 Hari Terakhir',
        'this_year' => 'Tahun Ini',
        'custom' => 'Rentang Tanggal Kustom',
    ];

    public const CATEGORY_TYPE_OPTIONS = [
        'all' => 'Semua Kategori (Lokasi, Pendidikan, Kompetensi)',
        'location' => 'Lokasi (Provinsi & Kota)',
        'education' => 'Pendidikan (Jenjang & Jurusan)',
        'skill' => 'Kompetensi (Keahlian & Kemahiran)',
    ];

    public const PROFICIENCY_OPTIONS = ['Pemula', 'Menengah', 'Mahir', 'Ahli'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'period' => ['nullable', 'string', Rule::in(array_keys(self::PERIOD_OPTIONS))],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'category_type' => ['nullable', 'string', Rule::in(array_keys(self::CATEGORY_TYPE_OPTIONS))],
            'province' => ['nullable', 'string', 'max:100'],
            'degree' => ['nullable', 'string', 'max:100'],
            'skill' => ['nullable', 'string', 'max:100'],
            'proficiency' => ['nullable', 'string', Rule::in(self::PROFICIENCY_OPTIONS)],
            'nik_status' => ['nullable', 'string', Rule::in(['verified', 'unverified'])],
        ];
    }

    public function messages(): array
    {
        return [
            'period.in' => 'Pilihan periode tidak valid.',
            'start_date.date_format' => 'Tanggal mulai harus menggunakan format YYYY-MM-DD.',
            'end_date.date_format' => 'Tanggal akhir harus menggunakan format YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
            'category_type.in' => 'Pilihan kategori statistik tidak valid.',
            'proficiency.in' => 'Tingkat kemahiran tidak valid.',
            'nik_status.in' => 'Filter status NIK tidak valid.',
        ];
    }
}
