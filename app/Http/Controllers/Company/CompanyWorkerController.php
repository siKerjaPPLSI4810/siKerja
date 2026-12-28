<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobApplication;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CONTROLLER: CompanyWorkerController (Feature 2.4 - PBI 2.4.1)
 * PBI Rifqi
 * Fungsinya untuk mencatat data pekerja resmi dari kandidat hasil seleksi Abyan (PBI 2.3.3).
 */
class CompanyWorkerController extends Controller
{
    // Memastikan pengguna yang mengakses controller ini memiliki peran perusahaan.
    protected function ensureCompanyUser(Request $request): void
    {
        if ($request->user()->role !== 'perusahaan') {
            abort(403, 'Akses terbatas hanya untuk akun perusahaan.');
        }
    }

    // Mendapatkan profil perusahaan milik pengguna yang sedang login, atau membuat profil baru jika belum ada.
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
     * PBI 2.4.1 — Menampilkan halaman utama daftar pekerja resmi perusahaan,
     * kandidat diterima dari Abyan yang belum dicatat, serta ringkasan jumlah pekerja per status.
     */
    public function index(Request $request): View
    {
        // Validasi role perusahaan dan ambil profil perusahaan yang sedang login.
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        // Cek apakah ada filter status di URL (?status=aktif/cuti/selesai/phk) yang valid.
        $rawStatus = $request->query('status');
        $statusFilter = is_string($rawStatus) && array_key_exists($rawStatus, HiredWorker::STATUS_LABELS)
            ? $rawStatus
            : null;

        // Ambil kandidat berstatus 'diterima' (PBI 2.3.3 Abyan) yang belum dicatat sebagai pekerja.
        $pendingAcceptedApplications = $this->getPendingAcceptedApplications($profile);

        // Kirim semua data ke halaman tampilan company.workers.index.
        return view('company.workers.index', [
            'user' => $request->user(),
            'profile' => $profile,
            'pendingAcceptedApplications' => $pendingAcceptedApplications,
            'workers' => $this->getPaginatedWorkers($profile, $statusFilter),
            'summary' => $this->getWorkerSummary($profile, $pendingAcceptedApplications->count()),
            'statusFilter' => $statusFilter,
            'statusLabels' => HiredWorker::STATUS_LABELS,
        ]);
    }

    /**
     * Sub-task 2.4.1.3 & 2.4.1.5:
     * Menyimpan data pekerja resmi baru dari kandidat diterima (job_application_id).
     * Posisi diambil otomatis dari judul lowongan, status awal otomatis 'aktif', dan kontrak wajib diunggah.
     */
    public function store(Request $request): RedirectResponse
    {
        // Validasi role perusahaan dan ambil profil perusahaan yang sedang login.
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        // Validasi input form (kandidat, gaji disepakati, tanggal mulai, dan file kontrak).
        $validated = $this->validateWorkerPayload($request);

        // Ambil data lamaran dan pastikan memang milik lowongan perusahaan ini.
        $application = $this->findCompanyApplication((int) $validated['job_application_id'], $profile);

        // Pastikan kandidat berstatus 'diterima' dan belum pernah dicatat sebelumnya (cegah data ganda).
        if ($error = $this->validateApplicationEligibility($application)) {
            return back()->withInput()->with('error', $error);
        }

        // Simpan berkas kontrak kerja ke storage privat (disk local) agar tidak bisa diakses publik langsung.
        $validated['contract_file'] = $request->file('contract_file')->store('worker_contracts', 'local');

        // Simpan record pekerja resmi baru ke tabel hired_workers.
        $hiredWorker = $this->createHiredWorker($profile, $application, $validated);
        $workerName = $application->jobseeker->user?->name ?? 'Pekerja';

        return redirect()
            ->route('company.workers.index')
            ->with('status', "Data pekerja resmi untuk {$workerName} ({$hiredWorker->position}) berhasil dicatat.");
    }

    /**
     * Memperbarui status ketenagakerjaan pekerja (aktif, cuti, selesai, atau phk)
     * khusus untuk pekerja milik perusahaan yang sedang login.
     */
    public function updateStatus(Request $request, int $worker): RedirectResponse
    {
        // Validasi role, ambil profil perusahaan, dan pastikan pekerja memang milik perusahaan ini.
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);
        $hiredWorker = $this->findCompanyWorker($profile, $worker);

        // Validasi status baru agar hanya menerima nilai yang terdaftar di HiredWorker::STATUS_LABELS.
        $validated = $request->validate([
            'employment_status' => ['required', 'string', Rule::in(array_keys(HiredWorker::STATUS_LABELS))],
        ], [
            'employment_status.required' => 'Status kerja wajib dipilih.',
            'employment_status.in' => 'Status kerja tidak valid.',
        ]);

        // Simpan perubahan status ketenagakerjaan ke database.
        $hiredWorker->update(['employment_status' => $validated['employment_status']]);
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
        // Validasi role, ambil profil perusahaan, dan pastikan pekerja milik perusahaan ini.
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);
        $hiredWorker = $this->findCompanyWorker($profile, $worker);

        // Cek apakah file kontrak tersedia di storage privat (disk local).
        if (! $hiredWorker->contract_file || ! Storage::disk('local')->exists($hiredWorker->contract_file)) {
            return back()->with('error', 'Berkas kontrak kerja belum diunggah atau tidak ditemukan.');
        }

        // Susun nama file unduhan yang rapi berdasarkan nama pekerja.
        $ext = pathinfo($hiredWorker->contract_file, PATHINFO_EXTENSION) ?: 'pdf';
        $filename = 'Kontrak_'.Str::slug($hiredWorker->jobseeker->user?->name ?? 'pekerja').'.'.$ext;

        return Storage::disk('local')->download($hiredWorker->contract_file, $filename);
    }

    // Helper: mengambil daftar kandidat berstatus 'diterima' (PBI 2.3.3 Abyan) yang belum dicatat ke tabel hired_workers.
    protected function getPendingAcceptedApplications(CompanyProfile $profile): Collection
    {
        return JobApplication::query()
            ->forCompany($profile)
            ->where('status', JobApplication::STATUS_DITERIMA)
            ->whereDoesntHave('hiredWorker')
            ->with(['jobPosting', 'jobseeker.user'])
            ->latest('updated_at')
            ->get();
    }

    // Helper: mengambil daftar pekerja resmi perusahaan (dengan filter status opsional dan jumlah laporan gaji PBI 2.4.2).
    protected function getPaginatedWorkers(CompanyProfile $profile, ?string $statusFilter): LengthAwarePaginator
    {
        $workersQuery = HiredWorker::query()
            ->where('company_profile_id', $profile->id)
            ->with(['jobseeker.user', 'application.jobPosting'])
            ->withCount('salaryReports');

        if ($statusFilter !== null) {
            $workersQuery->where('employment_status', $statusFilter);
        }

        return $workersQuery
            ->latest('start_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();
    }

    // Helper: menghitung ringkasan jumlah pekerja per status dalam 1 query GROUP BY untuk kartu statistik di halaman index.
    protected function getWorkerSummary(CompanyProfile $profile, int $pendingCount): array
    {
        $counts = HiredWorker::query()
            ->where('company_profile_id', $profile->id)
            ->selectRaw('employment_status, COUNT(*) as total')
            ->groupBy('employment_status')
            ->pluck('total', 'employment_status');

        return [
            'total' => (int) $counts->sum(),
            'pending_record' => $pendingCount,
            'aktif' => (int) ($counts[HiredWorker::STATUS_AKTIF] ?? 0),
            'cuti' => (int) ($counts[HiredWorker::STATUS_CUTI] ?? 0),
            'selesai' => (int) ($counts[HiredWorker::STATUS_SELESAI] ?? 0),
            'phk' => (int) ($counts[HiredWorker::STATUS_PHK] ?? 0),
        ];
    }

    // Helper: memvalidasi seluruh input form pencatatan pekerja baru beserta pesan error bahasa Indonesia.
    protected function validateWorkerPayload(Request $request): array
    {
        return $request->validate([
            'job_application_id' => ['required', 'integer', 'exists:job_applications,id'],
            'agreed_salary' => ['required', 'numeric', 'min:1000000', 'max:999999999999.99'],
            'start_date' => ['required', 'date'],
            'contract_file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'job_application_id.required' => 'Silakan pilih kandidat diterima yang akan dicatat sebagai pekerja.',
            'job_application_id.exists' => 'Data lamaran kandidat tidak ditemukan.',
            'agreed_salary.required' => 'Gaji yang disepakati wajib diisi.',
            'agreed_salary.numeric' => 'Gaji yang disepakati harus berupa angka yang valid.',
            'agreed_salary.min' => 'Gaji yang disepakati minimal Rp 1.000.000.',
            'agreed_salary.max' => 'Nominal gaji yang disepakati melebihi batas maksimum yang diizinkan.',
            'start_date.required' => 'Tanggal mulai bekerja wajib diisi.',
            'start_date.date' => 'Format tanggal mulai bekerja tidak valid.',
            'contract_file.required' => 'Berkas perjanjian atau kontrak kerja wajib diunggah.',
            'contract_file.mimes' => 'Berkas kontrak kerja hanya boleh berformat PDF, JPG, JPEG, atau PNG.',
            'contract_file.max' => 'Ukuran berkas kontrak maksimal 5MB.',
        ]);
    }

    // Helper: mengambil data lamaran dan memverifikasi bahwa lowongan asalnya benar milik perusahaan yang sedang login.
    protected function findCompanyApplication(int $applicationId, CompanyProfile $profile): JobApplication
    {
        $application = JobApplication::query()
            ->with(['jobPosting', 'jobseeker.user'])
            ->findOrFail($applicationId);

        if ((int) $application->jobPosting->company_profile_id !== (int) $profile->id) {
            abort(403, 'Akses ditolak. Lamaran ini bukan milik lowongan perusahaan Anda.');
        }

        return $application;
    }

    // Helper: mengecek kelayakan lamaran (harus berstatus 'diterima' dan belum pernah dicatat di tabel hired_workers).
    protected function validateApplicationEligibility(JobApplication $application): ?string
    {
        if ($application->status !== JobApplication::STATUS_DITERIMA) {
            return 'Hanya kandidat yang sudah berstatus Diterima yang dapat dicatat sebagai pekerja.';
        }

        if (HiredWorker::where('job_application_id', $application->id)->exists()) {
            return 'Kandidat dari lamaran ini sudah tercatat pada daftar pekerja perusahaan.';
        }

        return null;
    }

    // Helper: membuat record pekerja resmi baru di tabel hired_workers dengan posisi dari judul lowongan dan status awal 'aktif'.
    protected function createHiredWorker(CompanyProfile $profile, JobApplication $application, array $validated): HiredWorker
    {
        return HiredWorker::create([
            'company_profile_id' => $profile->id,
            'jobseeker_profile_id' => $application->jobseeker_profile_id,
            'job_application_id' => $application->id,
            'position' => $application->jobPosting->title,
            'agreed_salary' => $validated['agreed_salary'],
            'start_date' => $validated['start_date'],
            'employment_status' => HiredWorker::STATUS_AKTIF,
            'contract_file' => $validated['contract_file'],
        ]);
    }

    // Helper: mencari data pekerja resmi milik perusahaan yang sedang login (dipakai bersama oleh updateStatus dan downloadContract).
    protected function findCompanyWorker(CompanyProfile $profile, int $workerId): HiredWorker
    {
        return HiredWorker::query()
            ->with('jobseeker.user')
            ->where('company_profile_id', $profile->id)
            ->findOrFail($workerId);
    }
}