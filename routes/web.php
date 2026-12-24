<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Company\CompanyApplicantController;
use App\Http\Controllers\Company\CompanyAuthController;
use App\Http\Controllers\Company\CompanyJobController;
use App\Http\Controllers\Company\CompanyProfileController;
use App\Http\Controllers\Company\CompanySalaryReportController;
use App\Http\Controllers\Company\CompanyWorkerController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\JobApplicationStatusController;
use App\Http\Controllers\Jobseeker\JobseekerAuthController;
use App\Http\Controllers\Jobseeker\JobseekerCvController;
use App\Http\Controllers\Jobseeker\JobseekerProfileController;
use App\Http\Controllers\Jobseeker\PsychologicalTestAttemptController;
use App\Http\Controllers\Jobseeker\PsychologicalTestController;
use App\Http\Controllers\Jobseeker\PsychologicalTestResultController;
use App\Http\Controllers\PublicController;
use App\Services\NikVerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::prefix('pemerintah/status-verifikasi-perusahaan')->name('government.company-verification-statuses.')
    ->middleware(['auth', 'can:access-government'])->group(function () {
        $controller = \App\Http\Controllers\Government\CompanyVerificationMonitoringController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/{companyProfile}', [$controller, 'show'])->whereNumber('companyProfile')->name('show');
    });

Route::prefix('pemerintah/api/status-verifikasi-perusahaan')->name('government.company-verification-statuses.api.')
    ->middleware(['auth', 'can:access-government'])->group(function () {
        $controller = \App\Http\Controllers\Government\CompanyVerificationMonitoringDataController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/{companyProfile}/riwayat', [$controller, 'history'])->whereNumber('companyProfile')->name('history');
        Route::get('/{companyProfile}', [$controller, 'show'])->whereNumber('companyProfile')->name('show');
        Route::patch('/{companyProfile}', [$controller, 'update'])->whereNumber('companyProfile')->name('update');
    });

Route::prefix('pemerintah/api/pemeriksaan-lowongan')->name('government.job-inspections.api.')
    ->middleware(['auth', 'can:access-government'])->group(function () {
        $controller = \App\Http\Controllers\Government\JobInspectionDataController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/{jobPosting}', [$controller, 'show'])->whereNumber('jobPosting')->name('show');
        Route::post('/{jobPosting}/keputusan', [$controller, 'store'])->whereNumber('jobPosting')->name('decisions.store');
    });

Route::prefix('pemerintah')->name('government.')
    ->middleware(['auth', 'can:access-government'])->group(function () {
        Route::post('/api/monitoring-lowongan/{jobPosting}/penandaan', [\App\Http\Controllers\Government\JobMonitoringFlagController::class, 'store'])
            ->whereNumber('jobPosting')->name('job-monitoring.api.flags.store');
        Route::delete('/api/monitoring-lowongan/{jobPosting}/penandaan', [\App\Http\Controllers\Government\JobMonitoringFlagController::class, 'destroy'])
            ->whereNumber('jobPosting')->name('job-monitoring.api.flags.destroy');
        Route::get('/monitoring-lowongan', [\App\Http\Controllers\Government\JobMonitoringController::class, 'index'])
            ->name('job-monitoring.index');
        Route::get('/monitoring-laporan-gaji', [\App\Http\Controllers\Government\SalaryReportMonitoringController::class, 'index'])
            ->name('salary-report-monitoring.index');
        Route::get('/monitoring-kesesuaian-gaji', [\App\Http\Controllers\Government\SalaryComplianceMonitoringController::class, 'index'])
            ->name('salary-compliance-monitoring.index');
        Route::get('/pengaduan-pekerja', [\App\Http\Controllers\Government\WorkerComplaintMonitoringController::class, 'index'])
            ->name('worker-complaints.index');
        Route::get('/pengaduan-pekerja/{complaint}', [\App\Http\Controllers\Government\WorkerComplaintMonitoringController::class, 'show'])
            ->name('worker-complaints.show');
        Route::get('/pengaduan-pekerja/{complaint}/bukti', [\App\Http\Controllers\Government\WorkerComplaintEvidenceController::class, 'download'])
            ->name('worker-complaints.evidence.download');
        Route::patch('/pengaduan-pekerja/{complaint}/penanganan', [\App\Http\Controllers\Government\WorkerComplaintMonitoringController::class, 'update'])
            ->name('worker-complaints.update');
        Route::get('/api/pengaduan-pekerja', [\App\Http\Controllers\Government\WorkerComplaintMonitoringDataController::class, 'index'])
            ->name('worker-complaints.api.index');
        Route::get('/api/pengaduan-pekerja/{complaint}', [\App\Http\Controllers\Government\WorkerComplaintMonitoringDataController::class, 'show'])
            ->name('worker-complaints.api.show');
        Route::patch('/api/pengaduan-pekerja/{complaint}/penanganan', [\App\Http\Controllers\Government\WorkerComplaintMonitoringDataController::class, 'update'])
            ->name('worker-complaints.api.update');
        Route::get('/api/monitoring-kesesuaian-gaji', [\App\Http\Controllers\Government\SalaryComplianceMonitoringDataController::class, 'index'])
            ->name('salary-compliance-monitoring.api.index');
        Route::get('/api/monitoring-laporan-gaji', [\App\Http\Controllers\Government\SalaryReportMonitoringDataController::class, 'index'])
            ->name('salary-report-monitoring.api.index');
        Route::get('/monitoring-lowongan/{jobPosting}', [\App\Http\Controllers\Government\JobMonitoringController::class, 'show'])
            ->whereNumber('jobPosting')->name('job-monitoring.show');
        Route::get('/api/monitoring-lowongan', [\App\Http\Controllers\Government\JobMonitoringDataController::class, 'index'])
            ->name('job-monitoring.api.index');
        Route::get('/pemeriksaan-lowongan', [\App\Http\Controllers\Government\JobInspectionController::class, 'index'])
            ->name('job-inspections.index');
        Route::get('/pemeriksaan-lowongan/{jobPosting}', [\App\Http\Controllers\Government\JobInspectionController::class, 'show'])
            ->whereNumber('jobPosting')->name('job-inspections.show');

        Route::prefix('pemeriksaan-perusahaan')->name('company-inspections.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Government\CompanyInspectionController::class, 'index'])->name('index');
            Route::get('/{companyProfile}/dokumen', [\App\Http\Controllers\Government\CompanyInspectionController::class, 'document'])
                ->whereNumber('companyProfile')->name('document');
            Route::get('/{companyProfile}', [\App\Http\Controllers\Government\CompanyInspectionController::class, 'show'])
                ->whereNumber('companyProfile')->name('show');
        });

        // Epic 3 - Feature 3.3: Pemetaan Tenaga Kerja (PBI 3.3.1, 3.3.2, 3.3.3 - Bagaskoro Novian Widayanto)
        Route::get('/statistik-pencari-kerja', [\App\Http\Controllers\Government\WorkforceStatisticsController::class, 'index'])
            ->name('workforce-statistics.index');

        Route::get('/pencocokan-tenaga-kerja', [\App\Http\Controllers\Government\WorkforceMatchingController::class, 'index'])
            ->name('workforce-matching.index');
            
        // Epic 3 - Feature 3.5: Pelaporan dan Evaluasi (PBI 3.5.1 - Amirza Hasya Rahimi)
        Route::get('/dashboard-pengawasan', [\App\Http\Controllers\Government\SupervisionDashboardController::class, 'index'])
            ->name('supervision-dashboard.index');
        Route::get('/api/dashboard-pengawasan', [\App\Http\Controllers\Government\SupervisionDashboardDataController::class, 'index'])
            ->name('supervision-dashboard.api.index');
            
        // Epic 3 - Feature 3.5: Pelaporan dan Evaluasi (PBI 3.5.2 - Amirza Hasya Rahimi)
        Route::get('/laporan-kepatuhan', [\App\Http\Controllers\Government\ComplianceReportController::class, 'index'])
            ->name('compliance-report.index');
        Route::get('/api/laporan-kepatuhan', [\App\Http\Controllers\Government\ComplianceReportDataController::class, 'index'])
            ->name('compliance-report.api.index');
        Route::get('/laporan-kepatuhan/ekspor', \App\Http\Controllers\Government\ComplianceReportExportController::class)
            ->name('compliance-report.export');

        Route::prefix('tes-psikologi')->name('psychological-tests.')->group(function () {
            $psychController = \App\Http\Controllers\Government\PsychologicalTestManagementController::class;
            Route::get('/', [$psychController, 'index'])->name('index');
            Route::get('/tambah', [$psychController, 'create'])->name('create');
            Route::post('/', [$psychController, 'store'])->name('store');
            Route::get('/{psychologicalTest}', [$psychController, 'show'])
                ->whereNumber('psychologicalTest')->name('show');
            Route::get('/{psychologicalTest}/edit', [$psychController, 'edit'])
                ->whereNumber('psychologicalTest')->name('edit');
            Route::put('/{psychologicalTest}', [$psychController, 'update'])
                ->whereNumber('psychologicalTest')->name('update');
            Route::patch('/{psychologicalTest}/aturan-penilaian', [$psychController, 'updateScoringRule'])
                ->whereNumber('psychologicalTest')->name('scoring.update');
            Route::patch('/{psychologicalTest}/status', [$psychController, 'toggleActive'])
                ->whereNumber('psychologicalTest')->name('toggle-active');
            Route::patch('/{psychologicalTest}/jadikan-utama', [$psychController, 'setPrimary'])
                ->whereNumber('psychologicalTest')->name('set-primary');
            Route::delete('/{psychologicalTest}', [$psychController, 'destroy'])
                ->whereNumber('psychologicalTest')->name('destroy');

            Route::post('/{psychologicalTest}/soal', [$psychController, 'storeQuestion'])
                ->whereNumber('psychologicalTest')->name('questions.store');
            Route::get('/{psychologicalTest}/soal/{question}/edit', [$psychController, 'editQuestion'])
                ->whereNumber(['psychologicalTest', 'question'])->name('questions.edit');
            Route::put('/{psychologicalTest}/soal/{question}', [$psychController, 'updateQuestion'])
                ->whereNumber(['psychologicalTest', 'question'])->name('questions.update');
            Route::delete('/{psychologicalTest}/soal/{question}', [$psychController, 'destroyQuestion'])
                ->whereNumber(['psychologicalTest', 'question'])->name('questions.destroy');
        });
    });

Route::post('/pemerintah/pemeriksaan-perusahaan/{companyProfile}/hasil', [\App\Http\Controllers\Government\CompanyInspectionController::class, 'store'])
    ->whereNumber('companyProfile')->middleware(['auth', 'can:access-government'])
    ->name('government.company-inspections.store');

Route::prefix('pemerintah/api/pemeriksaan-perusahaan')
    ->name('government.company-inspections.api.')
    ->middleware(['auth', 'can:access-government'])
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Government\CompanyInspectionDataController::class, 'index'])->name('index');
        Route::get('/{companyProfile}', [\App\Http\Controllers\Government\CompanyInspectionDataController::class, 'show'])
            ->whereNumber('companyProfile')->name('show');
    });

Route::get('/', function (Request $request, NikVerificationService $nikService) {
    if (Auth::check()) {
        if (Auth::user()->role === 'pemerintah' && Auth::user()->is_active) {
            return redirect()->route('government.workforce-statistics.index');
        }

        if (Auth::user()->role === 'perusahaan') {
            return redirect()->route('company.profile.index');
        }

        return redirect()->route('jobseeker.profile.index');
    }

    return app(JobseekerAuthController::class)->showRegister($request, $nikService);
})->name('home');

Route::get('/lowongan', [PublicController::class, 'jobs'])->name('jobs.index');
Route::get('/lowongan/{id}', [PublicController::class, 'jobDetail'])->whereNumber('id')->name('jobs.show');

// Autentikasi tunggal SIkERJA (Pencari Kerja, Perusahaan, dan Admin Pemerintah)
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
    Route::get('/register', [JobseekerAuthController::class, 'showRegister'])->name('register');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// Epic 1 - Feature 1.1 & 1.2
Route::prefix('pencari-kerja')->name('jobseeker.')->group(function () {
    Route::middleware('guest')->group(function () {
        // PBI 1.1.1 - Mendaftar dan Memverifikasi Identitas Pencari Kerja (KF-01)
        Route::get('/daftar', [JobseekerAuthController::class, 'showRegister'])->name('register');
        Route::post('/daftar', [JobseekerAuthController::class, 'register'])->name('register.submit');
        Route::post('/cek-nik', [JobseekerAuthController::class, 'checkNik'])->name('nik.check');

        Route::get('/masuk', fn () => redirect()->route('login'))->name('login');
        Route::post('/masuk', [AuthController::class, 'login'])->name('login.submit');
    });

    Route::middleware(['auth', 'can:access-job-applications'])->group(function () {
        Route::post('/lowongan/{id}/lamar', [JobApplicationController::class, 'applyJob'])->whereNumber('id')->name('apply');
        Route::get('/lamaran', [JobApplicationStatusController::class, 'myApplications'])->name('applications');
    });

    Route::middleware(['auth', 'can:access-psychological-test'])
        ->prefix('tes-psikologi')->name('psychological.')->group(function () {
            Route::get('/', [PsychologicalTestController::class, 'show'])->name('test');
            Route::get('/hasil', [PsychologicalTestResultController::class, 'show'])->name('result');
            Route::post('/sesi', [PsychologicalTestAttemptController::class, 'store'])->name('attempts.store');
            Route::get('/sesi/{attempt}/soal', [PsychologicalTestAttemptController::class, 'questions'])
                ->whereNumber('attempt')->name('attempts.questions');
            Route::post('/sesi/{attempt}/selesaikan', [PsychologicalTestAttemptController::class, 'submit'])
                ->whereNumber('attempt')->name('attempts.submit');
            Route::put('/sesi/{attempt}/soal/{question}/jawaban', [PsychologicalTestAttemptController::class, 'saveAnswer'])
                ->whereNumber(['attempt', 'question'])->name('attempts.answers.update');
        });

    Route::middleware('auth')->group(function () {
        Route::post('/keluar', [JobseekerAuthController::class, 'logout'])->name('logout');

        // PBI 1.1.1 & PBI 1.1.2 - Mengelola Profil Pencari Kerja (KF-02)
        Route::get('/profil', [JobseekerProfileController::class, 'index'])->name('profile.index');
        Route::post('/profil/verifikasi-nik', [JobseekerProfileController::class, 'verifyNik'])->name('profile.nik.verify');
        Route::put('/profil/data-diri', [JobseekerProfileController::class, 'updatePersonal'])->name('profile.personal.update');

        // Pendidikan
        Route::post('/profil/pendidikan', [JobseekerProfileController::class, 'storeEducation'])->name('profile.education.store');
        Route::put('/profil/pendidikan/{education}', [JobseekerProfileController::class, 'updateEducation'])->name('profile.education.update');
        Route::delete('/profil/pendidikan/{education}', [JobseekerProfileController::class, 'destroyEducation'])->name('profile.education.destroy');

        // Kompetensi / Keahlian
        Route::post('/profil/kompetensi', [JobseekerProfileController::class, 'storeSkill'])->name('profile.skill.store');
        Route::put('/profil/kompetensi/{skill}', [JobseekerProfileController::class, 'updateSkill'])->name('profile.skill.update');
        Route::delete('/profil/kompetensi/{skill}', [JobseekerProfileController::class, 'destroySkill'])->name('profile.skill.destroy');

        // Pengalaman Kerja
        Route::post('/profil/pengalaman', [JobseekerProfileController::class, 'storeExperience'])->name('profile.experience.store');
        Route::put('/profil/pengalaman/{experience}', [JobseekerProfileController::class, 'updateExperience'])->name('profile.experience.update');
        Route::delete('/profil/pengalaman/{experience}', [JobseekerProfileController::class, 'destroyExperience'])->name('profile.experience.destroy');

        // Penghargaan
        Route::post('/profil/penghargaan', [JobseekerProfileController::class, 'storeAward'])->name('profile.award.store');
        Route::put('/profil/penghargaan/{award}', [JobseekerProfileController::class, 'updateAward'])->name('profile.award.update');
        Route::delete('/profil/penghargaan/{award}', [JobseekerProfileController::class, 'destroyAward'])->name('profile.award.destroy');

        // PBI 1.1.3 - Membuat CV Otomatis dari Profil Pencari Kerja (KF-02)
        Route::get('/cv', [JobseekerCvController::class, 'show'])->name('cv.show');
        Route::get('/cv/cetak', [JobseekerCvController::class, 'print'])->name('cv.print');
        Route::get('/cv/unduh', [JobseekerCvController::class, 'download'])->name('cv.download');
    });
});

// Epic 2 - Feature 2.1 & Feature 2.2 
Route::prefix('perusahaan')->name('company.')->group(function () {
    Route::middleware('guest')->group(function () {
        // PBI 2.1.1 - Mendaftar dan Memvalidasi Identitas Perusahaan (Abyan)
        Route::get('/daftar', [CompanyAuthController::class, 'showRegister'])->name('register');
        Route::post('/daftar', [CompanyAuthController::class, 'register'])->name('register.submit');
        Route::post('/cek-identitas', [CompanyAuthController::class, 'checkIdentity'])->name('identity.check');

        Route::get('/masuk', fn () => redirect()->route('login'))->name('login');
        Route::post('/masuk', [AuthController::class, 'login'])->name('login.submit');
    });

    Route::middleware('auth')->group(function () {
        Route::post('/keluar', [CompanyAuthController::class, 'logout'])->name('logout');

        // PBI 2.1.2 - Mengelola Profil Perusahaan & PBI 2.1.1 Hasil Pemeriksaan 
        Route::get('/profil', [CompanyProfileController::class, 'index'])->name('profile.index');
        Route::get('/profil/edit', [CompanyProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profil', [CompanyProfileController::class, 'update'])->name('profile.update');
        Route::post('/profil/verifikasi-identitas', [CompanyProfileController::class, 'verifyIdentity'])->name('profile.identity.verify');
        Route::get('/profil/dokumen', [CompanyProfileController::class, 'downloadDocument'])->name('profile.document.download');

        // PBI 2.2.2 - Mengelola dan Memantau Status Lowongan Kerja
        Route::get('/lowongan', [CompanyJobController::class, 'index'])->name('jobs.index');

        // PBI 2.2.1 - Membuat dan Mengajukan Lowongan Kerja
        Route::get('/lowongan/tambah', [CompanyJobController::class, 'create'])->name('jobs.create');
        Route::post('/lowongan', [CompanyJobController::class, 'store'])->name('jobs.store');

        // PBI 2.2.3 - Mengubah dan Menutup Lowongan Kerja
        Route::get('/lowongan/{id}/edit', [CompanyJobController::class, 'edit'])->whereNumber('id')->name('jobs.edit');
        Route::put('/lowongan/{id}', [CompanyJobController::class, 'update'])->whereNumber('id')->name('jobs.update');
        Route::post('/lowongan/{id}/toggle-status', [CompanyJobController::class, 'toggleStatus'])->whereNumber('id')->name('jobs.toggle');

        // Epic 2 - Feature 2.3: Pengelolaan Pelamar dan Seleksi (PBI 2.3.1, 2.3.2, 2.3.3 - Abyan Sapta Ramadhan)
        Route::middleware('can:access-company')->group(function () {
            // PBI 2.3.1 - Melihat Data dan CV Pelamar
            Route::get('/pelamar', [CompanyApplicantController::class, 'index'])->name('applicants.index');
            Route::get('/lowongan/{job}/pelamar', [CompanyApplicantController::class, 'byJob'])->whereNumber('job')->name('jobs.applicants.index');
            Route::get('/pelamar/{application}', [CompanyApplicantController::class, 'show'])->whereNumber('application')->name('applicants.show');
            Route::get('/pelamar/{application}/cv/unduh', [CompanyApplicantController::class, 'downloadCv'])->whereNumber('application')->name('applicants.cv.download');

            // PBI 2.3.2 - Menyeleksi Pelamar dan Memperbarui Status Lamaran
            Route::patch('/pelamar/{application}/status', [CompanyApplicantController::class, 'updateStatus'])->whereNumber('application')->name('applicants.status.update');

            // PBI 2.3.3 - Menetapkan Penerimaan dan Penawaran Gaji
            Route::patch('/pelamar/{application}/terima', [CompanyApplicantController::class, 'accept'])->whereNumber('application')->name('applicants.accept');

        // Epic 2 - Feature 2.4: Data Pekerja dan Pembayaran Gaji (PBI 2.4.1 & 2.4.2 - Rifqi Ahmad Fauzy)
            // PBI 2.4.1 - Mencatat Data Pekerja yang Diterima
            Route::get('/pekerja', [CompanyWorkerController::class, 'index'])->name('workers.index');
            Route::post('/pekerja', [CompanyWorkerController::class, 'store'])->name('workers.store');
            Route::patch('/pekerja/{worker}/status', [CompanyWorkerController::class, 'updateStatus'])->whereNumber('worker')->name('workers.status.update');
            Route::get('/pekerja/{worker}/kontrak', [CompanyWorkerController::class, 'downloadContract'])->whereNumber('worker')->name('workers.contract.download');

            // PBI 2.4.2 - Melaporkan Pembayaran Gaji Pekerja
            Route::get('/lapor-gaji', [CompanySalaryReportController::class, 'index'])->name('salaries.index');
            Route::post('/lapor-gaji', [CompanySalaryReportController::class, 'store'])->name('salaries.store');
            Route::get('/lapor-gaji/{report}/bukti', [CompanySalaryReportController::class, 'downloadProof'])->whereNumber('report')->name('salaries.proof.download');

        });
    });
});
