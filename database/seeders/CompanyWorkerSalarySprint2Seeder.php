<?php

namespace Database\Seeders;

use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\SalaryReport;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

// seeder ini untuk menambahkan data demo pekerja diterima dan laporan pembayaran gaji (Feature 2.4 - PBI 2.4.1 & 2.4.2)

class CompanyWorkerSalarySprint2Seeder extends Seeder
{
    /**
     * Menjalankan pengisian data demo pekerja diterima dan laporan pembayaran gaji.
     */
    public function run(): void
    {
        $companyUser = User::updateOrCreate(
            ['email' => 'hr@solusitekno.co.id'],
            [
                'name' => 'Rifqi Ahmad Fauzy (HR Perusahaan)',
                'phone' => '081234567891',
                'password' => Hash::make('password123'),
                'role' => 'perusahaan',
                'is_active' => true,
            ]
        );

        $company = CompanyProfile::updateOrCreate(
            ['user_id' => $companyUser->id],
            [
                'company_name' => 'PT Solusi Teknologi Nusantara',
                'npwp' => '01.234.567.8-012.000',
                'province' => 'DKI Jakarta',
                'city' => 'Jakarta Selatan',
                'address' => 'Gedung Cyber 2 Lt. 15, Jl. H.R. Rasuna Said',
                'website' => 'https://solusitekno.co.id',
                'verification_status' => 'verified',
                'verification_notes' => 'Terverifikasi.',
            ]
        );

        $job = JobPosting::firstOrCreate(
            [
                'company_profile_id' => $company->id,
                'title' => 'Senior Fullstack Web Developer',
            ],
            [
                'category' => 'Teknologi Informasi',
                'job_type' => 'Penuh Waktu',
                'location' => 'Jakarta Selatan',
                'education_requirement' => 'D4/S1',
                'description' => 'Merancang dan membangun aplikasi web skala nasional berkinerja tinggi.',
                'requirements' => 'Minimal pengalaman 3 tahun menggunakan PHP Laravel dan basis data MySQL.',
                'quota' => 2,
                'salary_around' => 12500000,
                'status' => 'published',
                'deadline' => now()->addDays(20)->format('Y-m-d'),
            ]
        );

        // Kandidat 1: Sudah diterima & sudah dicatat sebagai pekerja aktif (untuk demo PBI 2.4.2)
        $user1 = User::updateOrCreate(
            ['email' => 'budi.santoso@sikerja.id'],
            [
                'name' => 'Budi Santoso, S.Kom',
                'phone' => '081234567890',
                'password' => Hash::make('password123'),
                'role' => 'pencari_kerja',
                'is_active' => true,
            ]
        );

        $profile1 = JobseekerProfile::updateOrCreate(
            ['user_id' => $user1->id],
            [
                'nik' => '3201123456780001',
                'nik_verified' => true,
                'province' => 'DKI Jakarta',
                'city' => 'Jakarta Selatan',
            ]
        );

        $app1 = JobApplication::updateOrCreate(
            [
                'job_posting_id' => $job->id,
                'jobseeker_profile_id' => $profile1->id,
            ],
            [
                'status' => JobApplication::STATUS_DITERIMA,
                'offered_salary' => 12500000,
                'applicant_notes' => 'Siap bergabung dengan tim pengembang dan memulai pekerjaan sesuai jadwal perusahaan.',
                'applied_at' => now()->subDays(14),
            ]
        );

        $worker1 = HiredWorker::firstOrCreate(
            ['job_application_id' => $app1->id],
            [
                'company_profile_id' => $company->id,
                'jobseeker_profile_id' => $profile1->id,
                'position' => $job->title,
                'agreed_salary' => 12500000,
                'start_date' => now()->subDays(30)->format('Y-m-d'),
                'employment_status' => HiredWorker::STATUS_AKTIF,
            ]
        );

        SalaryReport::firstOrCreate(
            [
                'hired_worker_id' => $worker1->id,
                'period_month' => (int) now()->subMonth()->format('n'),
                'period_year' => (int) now()->subMonth()->format('Y'),
            ],
            [
                'company_profile_id' => $company->id,
                'reported_amount' => 12500000,
                'payment_date' => now()->subDays(5)->format('Y-m-d'),
                'worker_confirmation_status' => SalaryReport::CONFIRM_SESUAI,
                'worker_confirmation_notes' => 'Pembayaran gaji bulan lalu telah diterima penuh sesuai kesepakatan kontrak kerja.',
                'minimum_wage_snapshot' => 5067381,
            ]
        );

        // Kandidat 2: Sudah ditetapkan 'diterima' di PBI 2.3.3 tapi BELUM dicatat (siap uji form PBI 2.4.1!)
        $user2 = User::updateOrCreate(
            ['email' => 'siti.aminah@sikerja.id'],
            [
                'name' => 'Siti Aminah, S.Tr.T',
                'phone' => '082198765432',
                'password' => Hash::make('password123'),
                'role' => 'pencari_kerja',
                'is_active' => true,
            ]
        );

        $profile2 = JobseekerProfile::updateOrCreate(
            ['user_id' => $user2->id],
            [
                'nik' => '3171098765430002',
                'nik_verified' => true,
                'province' => 'DKI Jakarta',
                'city' => 'Jakarta Selatan',
            ]
        );

        JobApplication::updateOrCreate(
            [
                'job_posting_id' => $job->id,
                'jobseeker_profile_id' => $profile2->id,
            ],
            [
                'status' => JobApplication::STATUS_DITERIMA,
                'offered_salary' => 9500000,
                'applicant_notes' => 'Terima kasih atas penawaran kerja yang diberikan, saya bersedia menerima dan siap bergabung.',
                'applied_at' => now()->subDays(7),
            ]
        );
    }
}
