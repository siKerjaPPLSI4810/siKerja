<?php

namespace App\Http\Requests\Government;

use App\Services\SalaryComplianceAccessPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ListSalaryComplianceMonitoringRequest extends FormRequest
{
    private array $grant;

    public function authorize(SalaryComplianceAccessPolicy $policy): bool
    {
        abort_unless(config('salary_compliance_monitoring.enabled') === true, 503);

        $grant = $policy->grant($this->user());
        $companies = $grant['company_ids'] ?? null;
        if (! is_array($companies) || ! array_is_list($companies) || $companies === []
            || array_filter($companies, static fn ($id) => ! is_int($id) || $id < 1) !== []) {
            return false;
        }

        abort_unless(in_array($grant['wage_type'] ?? null, ['UMP', 'UMK'], true)
            && ($grant['report_currency'] ?? null) === 'IDR', 503);

        $this->grant = $grant;

        return true;
    }

    public function grant(): array
    {
        return $this->grant;
    }

    public function validationData(): array
    {
        $input = $this->query();
        $search = $input['q'] ?? null;
        if (is_string($search)) {
            $input['q'] = trim($search) === '' ? null : trim($search);
        }

        return $input;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:255'],
            'period_month' => ['sometimes', 'required', 'integer', 'between:1,12'],
            'period_year' => ['sometimes', 'required', 'integer', 'between:2020,2035'],
            'page' => ['sometimes', 'required', 'integer', 'between:1,100000'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,50'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (array_diff_key($this->query(), $this->rules()) !== []) {
                $validator->errors()->add('filters', 'Terdapat parameter yang tidak didukung.');
            }
        }];
    }
}
