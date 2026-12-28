<?php

namespace App\Http\Requests\Government;

use App\Models\WorkerComplaint;
use App\Services\WorkerComplaintAccessPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ListWorkerComplaintRequest extends FormRequest
{
    protected const CAPABILITY = 'read_list';

    private array $grant;

    public function authorize(WorkerComplaintAccessPolicy $policy): bool
    {
        $this->grant = $policy->authorize($this->user(), static::CAPABILITY);

        return true;
    }

    public function grant(): array
    {
        return $this->grant;
    }

    public function validationData(): array
    {
        $input = $this->query();
        if (is_string($input['q'] ?? null)) {
            $input['q'] = trim($input['q']);
        }

        return $input;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'required', 'string', Rule::in(WorkerComplaint::STATUSES)],
            'complaint_type' => ['sometimes', 'required', 'string', Rule::in(WorkerComplaint::COMPLAINT_TYPES)],
            'page' => $this->pageRules(10000),
            'per_page' => $this->pageRules(50),
        ];
    }

    protected function pageRules(int $maximum): array
    {
        return ['sometimes', 'required', static function (string $attribute, mixed $value, \Closure $fail) use ($maximum): void {
            if (! is_string($value) || ! preg_match('/\A[0-9]+\z/', $value)
                || (int) $value < 1 || (int) $value > $maximum) {
                $fail('Parameter tidak valid.');
            }
        }];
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
