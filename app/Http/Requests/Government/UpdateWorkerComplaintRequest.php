<?php

namespace App\Http\Requests\Government;

use App\Models\WorkerComplaint;
use App\Models\WorkerComplaintHistory;
use App\Services\WorkerComplaintAccessPolicy;
use App\Services\WorkerComplaintHandlingService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateWorkerComplaintRequest extends FormRequest
{
    private array $grant;

    private int $complaintId;

    public function authorize(WorkerComplaintAccessPolicy $policy): bool
    {
        $this->grant = $policy->authorize($this->user(), 'read_detail');
        $this->complaintId = ShowWorkerComplaintRequest::parseComplaintId($this->route('complaint'));
        $capability = WorkerComplaintHandlingService::capability($this->validationData()['action'] ?? null);

        return $capability === null || in_array($capability, $this->grant['capabilities'], true);
    }

    public function grant(): array
    {
        return $this->grant;
    }

    public function complaintId(): int
    {
        return $this->complaintId;
    }

    public function validationData(): array
    {
        $input = $this->api() ? $this->json()->all() : $this->request->all();
        if (is_string($input['handling_note'] ?? null)) {
            $input['handling_note'] = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $input['handling_note']);
        }

        return $input;
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in([WorkerComplaintHistory::ACTION_STATUS_CHANGED, WorkerComplaintHistory::ACTION_NOTE_ADDED])],
            'expected_version' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                $valid = $this->api() ? is_int($value)
                    : is_string($value) && preg_match('/\A[1-9][0-9]{0,9}\z/', $value);
                if (! $valid || (int) $value < 1 || (int) $value > WorkerComplaintHandlingService::MAX_VERSION) {
                    $fail('Versi pengaduan tidak valid.');
                }
            }],
            'new_status' => ['required_if:action,status_changed', 'string', Rule::in(WorkerComplaint::STATUSES)],
            'handling_note' => ['required', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $input = $this->validationData();
            $allowed = $this->api() ? $this->rules() : $this->rules() + ['_token' => [], '_method' => []];
            if (array_diff_key($input, $allowed) !== [] || $this->query() !== [] || ($this->api() && ! $this->isJson())) {
                $validator->errors()->add('request', 'Permintaan mengandung parameter yang tidak didukung.');
            }
            if (($input['action'] ?? null) === WorkerComplaintHistory::ACTION_NOTE_ADDED && array_key_exists('new_status', $input)) {
                $validator->errors()->add('new_status', 'Status baru tidak berlaku untuk penambahan catatan.');
            }
        }];
    }

    private function api(): bool
    {
        return $this->routeIs('government.worker-complaints.api.update');
    }
}
