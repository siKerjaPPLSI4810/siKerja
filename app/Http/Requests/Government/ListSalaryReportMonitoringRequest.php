<?php

namespace App\Http\Requests\Government;

use App\Services\SalaryReportPopulationPolicy;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;

class ListSalaryReportMonitoringRequest extends FormRequest
{
    private ?SalaryReportPopulationPolicy $populationPolicy = null;

    public function populationPolicy(): SalaryReportPopulationPolicy
    {
        return $this->populationPolicy ??= new SalaryReportPopulationPolicy;
    }

    public function authorize(): bool
    {
        return $this->user()?->can('access-government') ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['q', 'report_status', 'population_scope'] as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $trimmed = trim($value);
                $this->merge([$field => $trimmed === '' ? null : $trimmed]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:255'],
            'period_month' => ['nullable', 'integer', 'between:1,12'],
            'period_year' => ['nullable', 'integer', 'between:2020,2035'],
            'population_scope' => ['nullable', 'string', Rule::in([SalaryReportPopulationPolicy::EXISTING, SalaryReportPopulationPolicy::SNAPSHOT])],
            'report_status' => ['nullable', 'string', Rule::in(array_keys(SalaryReportPopulationPolicy::STATUS_LABELS))],
            'page' => ['sometimes', 'required', 'integer', 'between:1,100000'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,50'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $policy = $this->populationPolicy();
            $errors = $validator->errors();
            $snapshot = $this->input('population_scope') === SalaryReportPopulationPolicy::SNAPSHOT;
            if ($snapshot) {
                if (! $policy->snapshotEnabled) {
                    $errors->add('population_scope', 'Snapshot record kerja aktif belum diaktifkan.');
                } elseif (! $errors->hasAny(['period_month', 'period_year'])) {
                    if (! $this->filled('period_month') || ! $this->filled('period_year')) {
                        $errors->add('population_scope', 'Pilih bulan dan tahun untuk menggunakan snapshot.');
                    } elseif (! $policy->supportsSnapshot((int) $this->input('period_month'), (int) $this->input('period_year'))) {
                        $errors->add('population_scope', 'Snapshot hanya tersedia untuk periode berjalan menurut Asia/Jakarta.');
                    }
                }
            } elseif (! $errors->has('report_status')) {
                $message = match ($this->input('report_status')) {
                    'not_recorded' => 'Status laporan belum tercatat belum dapat dinilai karena populasi wajib lapor belum tersedia.',
                    'unavailable' => 'Filter status tidak tersedia belum didukung pada cakupan laporan aktual.',
                    'all' => 'Semua status hanya tersedia pada cakupan snapshot.',
                    default => null,
                };
                if ($message !== null) {
                    $errors->add('report_status', $message);
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'period_month.between' => 'Bulan laporan harus antara 1 dan 12.',
            'period_year.between' => 'Tahun laporan harus antara 2020 dan 2035.',
            'report_status.in' => 'Status laporan tidak valid.',
            'population_scope.in' => 'Cakupan monitoring tidak valid.',
        ];
    }

    public function filters(): array
    {
        $input = $this->validated();

        return [
            'q' => $input['q'] ?? null,
            'period_month' => isset($input['period_month']) ? (int) $input['period_month'] : null,
            'period_year' => isset($input['period_year']) ? (int) $input['period_year'] : null,
            'report_status' => $input['report_status'] ?? 'recorded',
        ] + (isset($input['population_scope']) ? ['population_scope' => $input['population_scope']] : []);
    }

    protected function failedValidation(Validator $validator): void
    {
        if (! $this->routeIs('government.salary-report-monitoring.index') || $this->expectsJson()) {
            parent::failedValidation($validator);
        }

        $messages = $validator->errors();
        $search = $this->input('q');
        $filters = ['q' => is_string($search) ? mb_substr($search, 0, 255) : null];

        foreach (['period_month', 'period_year'] as $field) {
            $value = $this->input($field);
            $filters[$field] = $value === null || $messages->has($field) ? null : (int) $value;
        }
        foreach (['population_scope', 'report_status'] as $field) {
            if (is_string($this->input($field))) {
                $filters[$field] = $this->input($field);
            }
        }

        throw new HttpResponseException(response()->view('government.salary-report-monitoring.index', [
            'groups' => null,
            'filters' => $filters,
            'dataState' => 'invalid_filters',
            'policy' => $this->populationPolicy(),
            'errors' => (new ViewErrorBag)->put('default', $messages),
        ], 422)->header('Cache-Control', 'no-store, private'));
    }
}
