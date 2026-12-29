<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Validation\JobPostingValidation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * yang dikerjakan:
 * - PBI 2.2.1: Membuat dan Mengajukan Lowongan Kerja (create, store)
 * - PBI 2.2.2: Mengelola dan Memantau Status Lowongan Kerja (index)
 * - PBI 2.2.3: Mengubah dan Menutup Lowongan Kerja (edit, update, toggleStatus)
 */
class CompanyJobController extends Controller
{

    //Pilihan standar bidang/kategori pekerjaan untuk form lowongan.
    public const CATEGORIES = [
        'Teknologi Informasi' => 'Teknologi Informasi & Telekomunikasi',
        'Keuangan & Perbankan' => 'Keuangan & Perbankan',
        'Manufaktur & Pabrik' => 'Manufaktur & Produksi',
        'Logistik & Transportasi' => 'Logistik, Gudang & Transportasi',
        'Kesehatan & Farmasi' => 'Kesehatan & Farmasi',
        'Pendidikan & Pelatihan' => 'Pendidikan & Pelatihan',
        'Konstruksi & Properti' => 'Konstruksi & Properti',
        'Pelayanan & Ritel' => 'Pelayanan, Perhotelan & Ritel',
        'Pertanian & Perkebunan' => 'Pertanian & Kehutanan',
        'Lainnya' => 'Bidang Lainnya',
    ];

    
    //Pilihan standar tipe pekerjaan.
    public const JOB_TYPES = [
        'Penuh Waktu' => 'Penuh Waktu (Full-time)',
        'Paruh Waktu' => 'Paruh Waktu (Part-time)',
    ];

    //Pilihan standar syarat pendidikan minimum pelamar.
    public const EDUCATIONS = [
        'SMA/SMK' => 'SMA / SMK Sederajat',
        'D3' => 'Diploma III (D3)',
        'D4/S1' => 'Diploma IV / Sarjana (S1)',
        'S2' => 'Magister (S2)',
        'Semua Jenjang' => 'Semua Jenjang Pendidikan',
    ];

    //ini fungsi untuk Memastikan pengguna yang mengakses controller ini memiliki peran perusahaan.
    protected function ensureCompanyUser(Request $request): void
    {
        if ($request->user()->role !== 'perusahaan') {
            abort(403, 'Akses terbatas hanya untuk akun perusahaan.');
        }
    }

    
    //Mengambil profil perusahaan milik akun yang sedang login (atau membuat default jika belum ada).
    protected function getCompanyProfile(Request $request): CompanyProfile
    {
        $user = $request->user();

        return $user->companyProfile()->firstOrCreate(  //ini berhubungan dengan fitur abyan di company profile 
            ['user_id' => $user->id],
            [
                'company_name' => $user->name,
                'verification_status' => 'pending',
                'verification_notes' => 'Menunggu verifikasi administratif oleh Kemnaker.',
            ]
        );
    }

    
     //Memvalidasi input form lowongan kerja menggunakan aturan terpusat JobPostingValidation.
    protected function validateJobRequest(Request $request): array
    {
        return $request->validate(JobPostingValidation::rules(), JobPostingValidation::messages());
    }
    
     //PBI 2.2.2 — Menampilkan daftar lowongan kerja perusahaan beserta ringkasan dan filter status.
    public function index(Request $request): View
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $statusFilter = $request->query('status');//url

        $query = JobPosting::withCount('applications') // mengitung jumlah pelamar untuk setiap lowongan nanti di pake di abyan
            ->where('company_profile_id', $profile->id);

        if ($statusFilter && in_array($statusFilter, ['draft', 'pending_approval', 'published', 'rejected', 'closed'], true)) { // untuk memastikan status filter valid
            $query->where('status', $statusFilter);
        }

        $jobs = $query->latest()->orderByDesc('id')->paginate(10)->withQueryString();

        // ini untuk Ringkasan jumlah lowongan per status untuk kartu pemantauan perusahaan
        $summary = [
            'total' => JobPosting::where('company_profile_id', $profile->id)->count(),
            'draft' => JobPosting::where('company_profile_id', $profile->id)->where('status', 'draft')->count(),
            'pending_approval' => JobPosting::where('company_profile_id', $profile->id)->where('status', 'pending_approval')->count(),
            'published' => JobPosting::where('company_profile_id', $profile->id)->where('status', 'published')->count(),
            'rejected' => JobPosting::where('company_profile_id', $profile->id)->where('status', 'rejected')->count(),
            'closed' => JobPosting::where('company_profile_id', $profile->id)->where('status', 'closed')->count(),
        ];

        // ini digunakan untuk mengirim data ke tampilan view index.blade.php di folder resources/views/company/jobs
        return view('company.jobs.index', [ 
            'user' => $request->user(),
            'profile' => $profile,
            'jobs' => $jobs,
            'summary' => $summary,
            'statusFilter' => $statusFilter,
        ]);
    }

    
    // PBI 2.2.1 — Menampilkan halaman formulir pembuatan lowongan kerja baru.

    public function create(Request $request): View
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request); // cek role

        return view('company.jobs.create', [
            'user' => $request->user(),
            'profile' => $profile,
            'categories' => self::CATEGORIES,
            'jobTypes' => self::JOB_TYPES,
            'educations' => self::EDUCATIONS,
        ]);
    }

    
     //PBI 2.2.1 — Menyimpan lowongan kerja baru sebagai draf atau mengajukannya ke Pengawas Kemnaker.
    
    public function store(Request $request): RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $validated = $this->validateJobRequest($request); // untuk memastikan data sesuai jobpostingvalidation

        // Jika user menekan tombol "Simpan Draf", status awal menjadi 'draft'; selain itu 'pending_approval' 
        // dan juga ini masuk ke hasya untuk meninjau ulang lowongan sebelum dipublikasikan
        $status = $request->boolean('is_draft') ? 'draft' : 'pending_approval';

        JobPosting::create([ // membuat data lowongan baru di database
            'company_profile_id' => $profile->id,
            'title' => $validated['title'],
            'category' => $validated['category'],
            'job_type' => $validated['job_type'],
            'location' => $validated['location'],
            'education_requirement' => $validated['education_requirement'],
            'description' => $validated['description'],
            'requirements' => $validated['requirements'],
            'quota' => $validated['quota'],
            'salary_around' => $validated['salary_around'],
            'deadline' => $validated['deadline'],
            'status' => $status,
        ]);

        $message = $status === 'pending_approval'
            ? 'Lowongan kerja berhasil diajukan ke Pengawas Kemnaker untuk verifikasi kelayakan sebelum dipublikasikan.'
            : 'Draf lowongan kerja berhasil disimpan.';

        return redirect()  
            ->route('company.jobs.index')
            ->with('status', $message);
    }

    
     //PBI 2.2.3 — Menampilkan halaman formulir ubah informasi lowongan kerja.
    public function edit(Request $request, int $id): View
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $job = JobPosting::where('company_profile_id', $profile->id)->findOrFail($id);

        // menampilkan halaman edit
        return view('company.jobs.edit', [ 
            'user' => $request->user(),
            'profile' => $profile,
            'job' => $job,
            'categories' => self::CATEGORIES,
            'jobTypes' => self::JOB_TYPES,
            'educations' => self::EDUCATIONS,
        ]);
    }

    
    // PBI 2.2.3 — Memperbarui data lowongan dan mengajukan ulang ke Kemnaker bila sudah tayang/resubmit.

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $job = JobPosting::where('company_profile_id', $profile->id)->findOrFail($id);

        $validated = $this->validateJobRequest($request);
        unset($validated['is_draft']);

        //  jadi lowongan yang sudah dipublikasikan atau diajukan ulang wajib ditinjau kembali oleh Kemnaker dan masuk ke menunggu peninjauan (hasya)
        if ($job->status === 'published' || $request->boolean('resubmit')) {
            $validated['status'] = 'pending_approval';
            $validated['approved_by'] = null;
            $validated['rejection_reason'] = null;
            $msg = 'Informasi lowongan berhasil diperbarui dan diajukan ulang ke Pengawas Kemnaker untuk peninjauan.';
        } else {
            $msg = 'Informasi lowongan kerja berhasil diperbarui.'; 
        }

        $job->update($validated);

        return redirect()
            ->route('company.jobs.index')
            ->with('status', $msg);
    }

    
     //PBI 2.2.3 — Menutup lowongan aktif (published) atau mengajukan kembali untuk peninjauan.

    public function toggleStatus(Request $request, int $id): RedirectResponse
    {
        $this->ensureCompanyUser($request);
        $profile = $this->getCompanyProfile($request);

        $job = JobPosting::where('company_profile_id', $profile->id)->findOrFail($id);

        // Jika lowongan aktif, ubah status menjadi 'closed'; jika selain itu tombol nya jadi ajukan ke pemerintah
        if ($job->status === 'published') { // ini juga digunakan untuk fitur jadzlan karna yang tampil di halaman perusahaan hanya lowongan yang aktif (published) saja
            $job->update(['status' => 'closed']);
            $msg = 'Lowongan resmi ditutup dan tidak lagi menerima lamaran baru.';
        } else {
            $job->update([
                'status' => 'pending_approval',
                'approved_by' => null,
                'rejection_reason' => null,
            ]);
            $msg = 'Lowongan berhasil diajukan untuk peninjauan Pengawas Kemnaker.';
        }

        return redirect()
            ->route('company.jobs.index')
            ->with('status', $msg);
    }
}