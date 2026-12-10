<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CONTROLLER: CompanyWorkerController( Feature 2.4 - PBI 2.4.1)
 * PBI Rifqi
 * fungsi nya untuk Mencatat Data Pekerja yang Diterima dari kandidat hasil seleksi Abyan (PBI 2.3.3).
 */
class CompanyWorkerController extends Controller
{
    //ini fungsi untuk Memastikan pengguna yang mengakses controller ini memiliki peran perusahaan.
    protected function ensureCompanyUser(Request $request): void
    {
        if ($request->user()->role !== 'perusahaan') {
            abort(403, 'Akses terbatas hanya untuk akun perusahaan.');
        }
    }
    
    //ini fungsi untuk Mendapatkan profil perusahaan milik pengguna yang sedang login, atau membuat profil baru jika belum ada.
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
     * PBI 2.4.1 — Memperbarui status ketenagakerjaan pekerja (aktif, cuti, selesai, atau phk)
     * khusus untuk pekerja milik perusahaan yang sedang login.
     */
    public function index(Request $request): View
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $statusFilter = $request->query('status');

        // Ambil kandidat berstatus 'diterima' (PBI 2.3.3 Abyan) milik perusahaan ini yang BELUM dicatat ke hired_workers
        $pendingAcceptedApplications = JobApplication::query()
            ->forCompany($profile)
            ->where('status', JobApplication::STATUS_DITERIMA)
            ->whereDoesntHave('hiredWorker')
            ->with(['jobPosting', 'jobseeker.user'])
            ->latest('updated_at')
            ->get();

        // Ambil daftar pekerja resmi yang sudah dicatat oleh perusahaan ini
        $workersQuery = HiredWorker::query()
            ->where('company_profile_id', $profile->id)
            ->with(['jobseeker.user', 'application.jobPosting'])
            ->withCount('salaryReports');

        if (is_string($statusFilter) && array_key_exists($statusFilter, HiredWorker::STATUS_LABELS)) {
            $workersQuery->where('employment_status', $statusFilter);
        } else {
            $statusFilter = null;
        }

        $workers = $workersQuery
            ->latest('start_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        // Ringkasan jumlah pekerja per status
        $summary = [
            'total' => HiredWorker::where('company_profile_id', $profile->id)->count(),
            'pending_record' => $pendingAcceptedApplications->count(),
            'aktif' => HiredWorker::where('company_profile_id', $profile->id)->where('employment_status', HiredWorker::STATUS_AKTIF)->count(),
            'cuti' => HiredWorker::where('company_profile_id', $profile->id)->where('employment_status', HiredWorker::STATUS_CUTI)->count(),
            'selesai' => HiredWorker::where('company_profile_id', $profile->id)->where('employment_status', HiredWorker::STATUS_SELESAI)->count(),
            'phk' => HiredWorker::where('company_profile_id', $profile->id)->where('employment_status', HiredWorker::STATUS_PHK)->count(),
        ];

        return view('company.workers.index', [
            'user' => $request->user(),
            'profile' => $profile,
            'pendingAcceptedApplications' => $pendingAcceptedApplications,
            'workers' => $workers,
            'summary' => $summary,
            'statusFilter' => $statusFilter,
            'statusLabels' => HiredWorker::STATUS_LABELS,
        ]);
    }

    /**
     * Sub-task 2.4.1.3 & 2.4.1.5:
     * Menyimpan data pekerja resmi dari kandidat diterima (job_application_id).
     * Posisi dan gaji yang disepakati otomatis divalidasi agar konsisten dengan hasil penerimaan (PBI 2.3.3).
     */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $validated = $request->validate([
            'job_application_id' => ['required', 'integer', 'exists:job_applications,id'],
            'position' => ['required', 'string', 'min:3', 'max:255'],
            'agreed_salary' => ['required', 'numeric', 'min:1000000', 'max:999999999999.99'],
            'start_date' => ['required', 'date'],
            'employment_status' => ['required', 'string', Rule::in(array_keys(HiredWorker::STATUS_LABELS))],
            'contract_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'job_application_id.required' => 'Silakan pilih kandidat diterima yang akan dicatat sebagai pekerja.',
            'job_application_id.exists' => 'Data lamaran kandidat tidak ditemukan.',
            'position.required' => 'Posisi pekerjaan wajib diisi.',
            'position.min' => 'Posisi pekerjaan minimal 3 karakter.',
            'position.max' => 'Posisi pekerjaan maksimal 255 karakter.',
            'agreed_salary.required' => 'Gaji yang disepakati wajib diisi.',
            'agreed_salary.numeric' => 'Gaji yang disepakati harus berupa angka yang valid.',
            'agreed_salary.min' => 'Gaji yang disepakati minimal Rp 1.000.000.',
            'agreed_salary.max' => 'Nominal gaji yang disepakati melebihi batas maksimum yang diizinkan.',
            'start_date.required' => 'Tanggal mulai bekerja wajib diisi.',
            'start_date.date' => 'Format tanggal mulai bekerja tidak valid.',
            'employment_status.required' => 'Status kerja wajib dipilih.',
            'employment_status.in' => 'Status kerja tidak valid.',
            'contract_file.mimes' => 'Berkas kontrak kerja hanya boleh berformat PDF, JPG, JPEG, atau PNG.',
            'contract_file.max' => 'Ukuran berkas kontrak maksimal 5MB.',
        ]);

        // Pastikan lamaran milik perusahaan ini & memang berstatus 'diterima' 
        $application = JobApplication::query()
            ->with(['jobPosting', 'jobseeker.user'])
            ->findOrFail($validated['job_application_id']);

        if ((int) $application->jobPosting->company_profile_id !== (int) $profile->id) {
            abort(403, 'Akses ditolak. Lamaran ini bukan milik lowongan perusahaan Anda.');
        }

        if ($application->status !== JobApplication::STATUS_DITERIMA) {
            return back()
                ->withInput()
                ->with('error', 'Hanya kandidat yang sudah berstatus Diterima yang dapat dicatat sebagai pekerja.');
        }

        // Cegah pencatatan ganda untuk lamaran yang sama
        if (HiredWorker::where('job_application_id', $application->id)->exists()) {
            return back()
                ->with('error', 'Kandidat dari lamaran ini sudah tercatat pada daftar pekerja perusahaan.');
        }

        // Simpan file kontrak kerja ke storage privat (local) jika diunggah
        $contractPath = null;
        if ($request->hasFile('contract_file')) {
            $contractPath = $request->file('contract_file')->store('worker_contracts', 'local');
        }

        HiredWorker::create([
            'company_profile_id' => $profile->id,
            'jobseeker_profile_id' => $application->jobseeker_profile_id,
            'job_application_id' => $application->id,
            'position' => $validated['position'],
            'agreed_salary' => $validated['agreed_salary'],
            'start_date' => $validated['start_date'],
            'employment_status' => $validated['employment_status'],
            'contract_file' => $contractPath,
        ]);

        $workerName = $application->jobseeker->user?->name ?? 'Pekerja';

        return redirect()
            ->route('company.workers.index')
            ->with('status', "Data pekerja resmi untuk {$workerName} ({$validated['position']}) berhasil dicatat.");
    }

    /**
     * Memperbarui status kerja pekerja (aktif, cuti, selesai, phk).
     */
    public function updateStatus(Request $request, int $worker): RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $hiredWorker = HiredWorker::query()
            ->with('jobseeker.user')
            ->where('company_profile_id', $profile->id)
            ->findOrFail($worker);

        $validated = $request->validate([
            'employment_status' => ['required', 'string', Rule::in(array_keys(HiredWorker::STATUS_LABELS))],
        ], [
            'employment_status.required' => 'Status kerja wajib dipilih.',
            'employment_status.in' => 'Status kerja tidak valid.',
        ]);

        $hiredWorker->update([
            'employment_status' => $validated['employment_status'],
        ]);

        $workerName = $hiredWorker->jobseeker->user?->name ?? 'Pekerja';

        return redirect()
            ->route('company.workers.index')
            ->with('status', "Status kerja {$workerName} berhasil diperbarui menjadi {$hiredWorker->status_label}.");
    }

    /**
     * PBI 2.4.1 — Mengunduh berkas kontrak kerja dari storage privat (disk local)
     * dengan verifikasi kepemilikan perusahaan.
     */
    public function downloadContract(Request $request, int $worker): StreamedResponse|RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $hiredWorker = HiredWorker::query()
            ->with('jobseeker.user')
            ->where('company_profile_id', $profile->id)
            ->findOrFail($worker);

        if (! $hiredWorker->contract_file || ! Storage::disk('local')->exists($hiredWorker->contract_file)) {
            return back()->with('error', 'Berkas kontrak kerja belum diunggah atau tidak ditemukan.');
        }

        $ext = pathinfo($hiredWorker->contract_file, PATHINFO_EXTENSION) ?: 'pdf';
        $filename = 'Kontrak_'.Str::slug($hiredWorker->jobseeker->user?->name ?? 'pekerja').'.'.$ext;

        return Storage::disk('local')->download($hiredWorker->contract_file, $filename);
    }
}
