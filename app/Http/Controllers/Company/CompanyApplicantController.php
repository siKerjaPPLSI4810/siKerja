<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\PsychologicalTestAttempt;
use App\Services\CvPdfGenerator;
use App\Services\PsychologicalTestConfigurableScoring;
use App\Services\PsychologicalTestPracticeScoring;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyApplicantController extends Controller
{
    /**
     * Memastikan hanya akun dengan role perusahaan yang dapat mengakses fitur seleksi pelamar.
     */
    protected function ensureCompanyUser(Request $request): void
    {
        if ($request->user()->role !== 'perusahaan') {
            abort(403, 'Akses terbatas hanya untuk akun perusahaan.');
        }
    }

    protected function getCompanyProfile(Request $request): CompanyProfile
    {
        $user = $request->user();

        return $user->companyProfile()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'company_name' => $user->name,
                'verification_status' => 'pending',
                'verification_notes' => 'Menunggu verifikasi administratif oleh Kemnaker.',
            ]
        );
    }

    /**
     * Mengambil lowongan dan memastikan lowongan dimiliki oleh perusahaan yang sedang login (PBI 2.3.1).
     */
    protected function findOwnedJob(CompanyProfile $profile, int $jobId): JobPosting
    {
        $job = JobPosting::query()->findOrFail($jobId);

        if ((int) $job->company_profile_id !== (int) $profile->id) {
            abort(403, 'Akses ditolak. Perusahaan hanya dapat melihat pelamar pada lowongannya sendiri.');
        }

        return $job;
    }

    /**
     * Mengambil lamaran dan memastikan lowongannya dimiliki oleh perusahaan yang sedang login (PBI 2.3.1 - 2.3.3).
     */
    protected function findOwnedApplication(CompanyProfile $profile, int $applicationId): JobApplication
    {
        $application = JobApplication::query()
            ->with('jobPosting')
            ->findOrFail($applicationId);

        if ((int) $application->jobPosting->company_profile_id !== (int) $profile->id) {
            abort(403, 'Akses ditolak. Perusahaan hanya dapat mengakses pelamar pada lowongannya sendiri.');
        }

        return $application;
    }

    /**
     * Menghitung ringkasan jumlah pelamar per status seleksi.
     *
     * @return array<string, int>
     */
    protected function buildStatusSummary(Builder $baseQuery): array
    {
        $counts = (clone $baseQuery)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $summary = ['total' => 0];
        foreach (array_keys(JobApplication::STATUS_LABELS) as $status) {
            $count = (int) ($counts[$status] ?? 0);
            $summary[$status] = $count;
            $summary['total'] += $count;
        }

        return $summary;
    }

    /**
     * Menerapkan filter pencarian nama/email pelamar.
     */
    protected function applySearchFilter(Builder $query, ?string $search): void
    {
        $keyword = trim((string) $search);
        if ($keyword === '') {
            return;
        }

        $query->whereHas('jobseeker.user', function (Builder $userQuery) use ($keyword): void {
            $userQuery->where('name', 'like', "%{$keyword}%")
                ->orWhere('email', 'like', "%{$keyword}%");
        });
    }

    /**
     * PBI 2.3.1 - Daftar seluruh pelamar pada lowongan milik perusahaan.
     */
    public function index(Request $request): View
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $statusFilter = $request->query('status');
        $jobFilter = $request->query('job_id');
        $search = $request->query('q');

        $companyJobs = JobPosting::query()
            ->where('company_profile_id', $profile->id)
            ->withCount('applications')
            ->latest()
            ->orderByDesc('id')
            ->get();

        $baseQuery = JobApplication::query()->forCompany($profile);

        $selectedJobId = null;
        if (is_numeric($jobFilter)) {
            $candidateJobId = (int) $jobFilter;
            if ($companyJobs->contains('id', $candidateJobId)) {
                $selectedJobId = $candidateJobId;
                $baseQuery->where('job_posting_id', $selectedJobId);
            } else {
                $baseQuery->whereRaw('1 = 0');
            }
        }

        $summary = $this->buildStatusSummary($baseQuery);

        $query = (clone $baseQuery)
            ->with([
                'jobPosting',
                'jobseeker.user',
                'jobseeker.educations',
                'jobseeker.skills',
            ]);

        if (is_string($statusFilter) && array_key_exists($statusFilter, JobApplication::STATUS_LABELS)) {
            $query->where('status', $statusFilter);
        } else {
            $statusFilter = null;
        }

        $this->applySearchFilter($query, is_string($search) ? $search : null);

        $applications = $query
            ->orderByDesc('applied_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('company.applicants.index', [
            'user' => $request->user(),
            'profile' => $profile,
            'companyJobs' => $companyJobs,
            'applications' => $applications,
            'summary' => $summary,
            'statusFilter' => $statusFilter,
            'selectedJobId' => $selectedJobId,
            'search' => is_string($search) ? $search : '',
            'statusLabels' => JobApplication::STATUS_LABELS,
        ]);
    }

    /**
     * PBI 2.3.1 - Daftar pelamar per lowongan milik perusahaan.
     */
    public function byJob(Request $request, int $job): View
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);
        $jobPosting = $this->findOwnedJob($profile, $job);

        $statusFilter = $request->query('status');
        $search = $request->query('q');

        $baseQuery = JobApplication::query()->where('job_posting_id', $jobPosting->id);
        $summary = $this->buildStatusSummary($baseQuery);

        $query = (clone $baseQuery)
            ->with([
                'jobPosting',
                'jobseeker.user',
                'jobseeker.educations',
                'jobseeker.skills',
            ]);

        if (is_string($statusFilter) && array_key_exists($statusFilter, JobApplication::STATUS_LABELS)) {
            $query->where('status', $statusFilter);
        } else {
            $statusFilter = null;
        }

        $this->applySearchFilter($query, is_string($search) ? $search : null);

        $applications = $query
            ->orderByDesc('applied_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('company.applicants.job', [
            'user' => $request->user(),
            'profile' => $profile,
            'job' => $jobPosting,
            'applications' => $applications,
            'summary' => $summary,
            'statusFilter' => $statusFilter,
            'search' => is_string($search) ? $search : '',
            'statusLabels' => JobApplication::STATUS_LABELS,
        ]);
    }

    /**
     * PBI 2.3.1, 2.3.2 & 2.3.3 - Detail profil, CV pelamar, pembaruan status seleksi, & penetapan penerimaan/gaji.
     */
    public function show(Request $request, int $application): View
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);
        $jobApplication = $this->findOwnedApplication($profile, $application);

        $jobApplication->load([
            'jobPosting',
            'jobseeker.user',
            'jobseeker.educations',
            'jobseeker.experiences',
            'jobseeker.skills',
            'jobseeker.awards',
        ]);

        $jobseeker = $jobApplication->jobseeker;
        $completeness = $jobseeker->calculateCompleteness();

        $latestPsychSubmission = null;
        if (Schema::hasColumn('psychological_test_attempts', 'submitted_at')
            && Schema::hasColumn('psychological_test_attempts', 'scoring_version')
            && Schema::hasColumn('psychological_test_results', 'psychological_test_attempt_id')
            && Schema::hasColumn('psychological_test_results', 'scoring_version')) {
            $supportedVersions = [
                PsychologicalTestPracticeScoring::VERSION,
                PsychologicalTestConfigurableScoring::VERSION,
            ];
            $resultColumns = ['psychological_test_attempt_id', 'psychological_test_id', 'total_score', 'category_scores', 'completed_at', 'scoring_version', 'passed_standard', 'assessment_summary'];
            if (Schema::hasColumn('psychological_test_results', 'scoring_snapshot')) {
                $resultColumns[] = 'scoring_snapshot';
            }
            $latestPsychSubmission = PsychologicalTestAttempt::whereBelongsTo($jobseeker)
                ->whereNotNull('submitted_at')
                ->whereIn('scoring_version', $supportedVersions)
                ->with([
                    'result' => fn (HasOne $result) => $result
                        ->where('jobseeker_profile_id', $jobseeker->id)
                        ->whereIn('scoring_version', $supportedVersions)
                        ->select($resultColumns),
                ])
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->first(['id', 'psychological_test_id', 'test_title', 'submitted_at', 'scoring_version']);
        }

        $selectionOptions = [];
        foreach (JobApplication::SELECTION_STATUSES as $statusKey) {
            $selectionOptions[$statusKey] = JobApplication::STATUS_LABELS[$statusKey];
        }

        return view('company.applicants.show', [
            'user' => $request->user(),
            'profile' => $profile,
            'application' => $jobApplication,
            'job' => $jobApplication->jobPosting,
            'jobseeker' => $jobseeker,
            'applicantUser' => $jobseeker->user,
            'completeness' => $completeness,
            'selectionOptions' => $selectionOptions,
            'latestPsychSubmission' => $latestPsychSubmission,
        ]);
    }

    /**
     * PBI 2.3.1 - Mengunduh CV pelamar dalam format PDF.
     */
    public function downloadCv(Request $request, int $application, CvPdfGenerator $pdfGenerator): Response|StreamedResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);
        $jobApplication = $this->findOwnedApplication($profile, $application);

        $jobApplication->load([
            'jobseeker.user',
            'jobseeker.educations',
            'jobseeker.experiences',
            'jobseeker.skills',
            'jobseeker.awards',
        ]);

        $jobseeker = $jobApplication->jobseeker;
        $slugName = Str::slug($jobseeker->user?->name ?? 'pelamar');
        $filename = "CV_{$slugName}_{$jobApplication->id}.pdf";

        if ($jobApplication->resume_snapshot_path && Storage::disk('local')->exists($jobApplication->resume_snapshot_path)) {
            return Storage::disk('local')->download($jobApplication->resume_snapshot_path, $filename, [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ]);
        }

        $pdfContent = $pdfGenerator->generate($jobseeker);

        return response($pdfContent, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * PBI 2.3.2 - Menyeleksi pelamar dan memperbarui status lamaran sesuai tahapan seleksi.
     */
    public function updateStatus(Request $request, int $application): RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);
        $jobApplication = $this->findOwnedApplication($profile, $application);
        $jobApplication->load('jobseeker.user');

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(JobApplication::SELECTION_STATUSES)],
        ], [
            'status.required' => 'Status seleksi wajib dipilih.',
            'status.in' => 'Tahapan status seleksi tidak valid. Untuk menetapkan kandidat diterima beserta penawaran gaji, gunakan formulir Penetapan Penerimaan.',
        ]);

        $jobApplication->update([
            'status' => $validated['status'],
        ]);

        $applicantName = $jobApplication->jobseeker->user?->name ?? 'Pelamar';

        return redirect()
            ->route('company.applicants.show', $jobApplication->id)
            ->with('status', "Status lamaran {$applicantName} berhasil diperbarui menjadi {$jobApplication->status_label}.");
    }

    /**
     * PBI 2.3.3 - Menetapkan kandidat diterima beserta penawaran gaji.
     */
    public function accept(Request $request, int $application): RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);
        $jobApplication = $this->findOwnedApplication($profile, $application);
        $jobApplication->load('jobseeker.user');

        $validated = $request->validate([
            'offered_salary' => ['required', 'numeric', 'min:1', 'max:999999999999.99'],
        ], [
            'offered_salary.required' => 'Nominal penawaran gaji wajib diisi.',
            'offered_salary.numeric' => 'Nominal penawaran gaji harus berupa angka yang valid.',
            'offered_salary.min' => 'Nominal penawaran gaji harus lebih dari Rp 0.',
            'offered_salary.max' => 'Nominal penawaran gaji melebihi batas maksimum yang diperbolehkan.',
        ]);

        $jobApplication->update([
            'status' => JobApplication::STATUS_DITERIMA,
            'offered_salary' => $validated['offered_salary'],
        ]);

        $applicantName = $jobApplication->jobseeker->user?->name ?? 'Pelamar';
        $formattedSalary = 'Rp '.number_format((float) $jobApplication->offered_salary, 0, ',', '.');

        return redirect()
            ->route('company.applicants.show', $jobApplication->id)
            ->with('status', "Kandidat {$applicantName} resmi ditetapkan Diterima dengan penawaran gaji {$formattedSalary}.");
    }
}
