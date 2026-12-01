<?php

namespace App\Http\Requests\Government;

use Illuminate\Foundation\Http\FormRequest;

class SavePsychologicalQuestionRequest extends FormRequest
{
    public const DEFAULT_CATEGORIES = [
        'Karakteristik Umum',
        'Situasi Kerja',
        'Pemecahan Masalah',
        'Kerja Sama Tim',
        'Integritas & Etika',
        'Ketahanan & Adaptasi',
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $signedInt = ['required', 'regex:/^[+-]?[0-9]+$/', 'integer', 'min:-2147483648', 'max:2147483647'];

        return [
            'question_text' => ['required', 'string', 'max:5000', 'regex:/\S/'],
            'category' => ['required', 'string', 'max:50', 'regex:/\S/'],
            'question_order' => $signedInt,
            'option_a' => ['required', 'string', 'max:255', 'regex:/\S/'],
            'option_b' => ['required', 'string', 'max:255', 'regex:/\S/'],
            'option_c' => ['required', 'string', 'max:255', 'regex:/\S/'],
            'option_d' => ['required', 'string', 'max:255', 'regex:/\S/'],
            'score_a' => $signedInt,
            'score_b' => $signedInt,
            'score_c' => $signedInt,
            'score_d' => $signedInt,
        ];
    }

    public function messages(): array
    {
        return [
            'question_text.required' => 'Teks soal wajib diisi.',
            'question_text.regex' => 'Teks soal tidak boleh kosong.',
            'category.required' => 'Kategori penilaian wajib diisi.',
            'category.max' => 'Kategori penilaian maksimal 50 karakter.',
            'category.regex' => 'Kategori penilaian tidak boleh kosong.',
            'question_order.required' => 'Urutan soal wajib diisi.',
            'question_order.regex' => 'Urutan soal harus berupa bilangan bulat.',
            'option_a.required' => 'Teks pilihan A wajib diisi.',
            'option_b.required' => 'Teks pilihan B wajib diisi.',
            'option_c.required' => 'Teks pilihan C wajib diisi.',
            'option_d.required' => 'Teks pilihan D wajib diisi.',
            'option_a.max' => 'Pilihan A maksimal 255 karakter.',
            'option_b.max' => 'Pilihan B maksimal 255 karakter.',
            'option_c.max' => 'Pilihan C maksimal 255 karakter.',
            'option_d.max' => 'Pilihan D maksimal 255 karakter.',
            'score_a.required' => 'Bobot skor A wajib diisi.',
            'score_b.required' => 'Bobot skor B wajib diisi.',
            'score_c.required' => 'Bobot skor C wajib diisi.',
            'score_d.required' => 'Bobot skor D wajib diisi.',
            'score_a.regex' => 'Bobot skor A harus berupa bilangan bulat (tanpa desimal).',
            'score_b.regex' => 'Bobot skor B harus berupa bilangan bulat (tanpa desimal).',
            'score_c.regex' => 'Bobot skor C harus berupa bilangan bulat (tanpa desimal).',
            'score_d.regex' => 'Bobot skor D harus berupa bilangan bulat (tanpa desimal).',
        ];
    }
}
