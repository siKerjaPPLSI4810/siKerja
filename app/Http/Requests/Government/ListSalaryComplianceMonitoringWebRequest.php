<?php

namespace App\Http\Requests\Government;

use App\Services\SalaryComplianceAccessPolicy;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\ViewErrorBag;

class ListSalaryComplianceMonitoringWebRequest extends ListSalaryComplianceMonitoringRequest
{
    public function authorize(SalaryComplianceAccessPolicy $policy): bool
    {
        if (config('salary_compliance_monitoring.enabled') !== true) {
            throw new HttpResponseException(response()->view('government.salary-compliance-monitoring.index', [
                'dataState' => 'disabled',
            ])->header('Cache-Control', 'private, no-store'));
        }

        return parent::authorize($policy);
    }

    public function validationData(): array
    {
        $input = parent::validationData();

        // The GET form submits an empty value for its "all periods" options.
        foreach (['period_month', 'period_year'] as $field) {
            if (($input[$field] ?? null) === null || $input[$field] === '') {
                unset($input[$field]);
            }
        }

        return $input;
    }

    protected function failedValidation(Validator $validator): never
    {
        $messages = $validator->errors();
        $filters = [];
        foreach (array_intersect_key($this->validationData(), $this->rules()) as $field => $value) {
            if (! $messages->has($field) && is_scalar($value)
                && ($field !== 'q' || strpbrk($value, '<>') === false)) {
                $filters[$field] = $value;
            }
        }

        throw new HttpResponseException(response()->view('government.salary-compliance-monitoring.index', [
            'dataState' => 'invalid',
            'filters' => $filters,
            'errors' => (new ViewErrorBag)->put('default', $messages),
        ], 422)->header('Cache-Control', 'private, no-store'));
    }
}
