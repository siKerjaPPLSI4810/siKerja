<?php

namespace App\Services;

use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Models\User;
use App\Validation\JobInspectionDecisionValidation;
use App\Validation\JobPostingValidation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class JobInspectionDecisionService
{
    public function record(string $identifier, User $reviewer, array $input): JobPosting
    {
        Gate::forUser($reviewer)->authorize('access-government');
        $input = JobInspectionDecisionValidation::normalize($input);
        $data = Validator::make($input, JobInspectionDecisionValidation::rules($input))->validate();

        return DB::transaction(function () use ($identifier, $reviewer, $data): JobPosting {
            // Re-read under lock: a later decision must not overwrite the first final result.
            $job = JobPosting::query()->lockForUpdate()->findOrFail($identifier);
            if ($job->status !== 'pending_approval') {
                throw new ConflictHttpException('Status pengajuan sudah berubah. Muat ulang sebelum memeriksa kembali.');
            }

            $job->update($data['action'] === 'approve'
                ? $this->approvalChanges($job, $reviewer)
                : $this->rejectionChanges($data['rejection_reason']));

            return $job;
        }, 3);
    }

    // Lowongan hanya boleh disetujui jika perusahaan terverifikasi dan isinya masih memenuhi aturan.
    private function approvalChanges(JobPosting $job, User $reviewer): array
    {
        $company = CompanyProfile::query()->lockForUpdate()->find($job->company_profile_id);
        if ($company?->verification_status !== 'verified') {
            throw ValidationException::withMessages(['company' => 'Perusahaan harus terverifikasi sebelum lowongan disetujui.']);
        }

        $rules = JobPostingValidation::rules();
        unset($rules['is_draft']);
        // Yang divalidasi adalah data tersimpan, bukan kiriman dari browser.
        Validator::make($job->getAttributes(), $rules, JobPostingValidation::messages())->validate();

        return ['status' => 'published', 'approved_by' => $reviewer->id, 'rejection_reason' => null];
    }

    // Tolak dan Minta Perbaikan memakai status yang sama; alasannya dibaca perusahaan.
    private function rejectionChanges(string $reason): array
    {
        return ['status' => 'rejected', 'approved_by' => null, 'rejection_reason' => $reason];
    }
}
