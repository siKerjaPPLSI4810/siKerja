<?php

namespace Database\Seeders;

use App\Models\CompanyProfile;
use App\Models\HiredWorker;
use App\Models\JobseekerProfile;
use App\Models\SalaryReport;
use App\Models\User;
use App\Models\WorkerComplaint;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

/**
 * PBI 3.5.2 - Data contoh Laporan Kepatuhan Perusahaan.
 *
 * Membuat lima perusahaan fiktif dengan kondisi berbeda agar semua hasil evaluasi
 * (tanpa temuan, perlu ditinjau, prioritas tinjauan) terlihat pada bulan berjalan
 * dan bulan sebelumnya. Data yang sudah ada tidak ditimpa saat dijalankan ulang.
 */
class ComplianceDemoSeeder extends Seeder
{
    private const TIMEZONE = 'Asia/Jakarta';

    private const MONTHLY_SALARY = 6000000;

    /**
     * confirmation null berarti gaji pekerja sengaja tidak dilaporkan.
     * worker null berarti perusahaan belum memiliki pekerja.
     */
    private const COMPANIES = [
        [
            'slug' => 'patuh',
            'name' => 'PT Patuh Sejahtera (Demo)',
            'province' => 'Jawa Barat',
            'city' => 'Bandung',
            'verification' => 'verified',
            'worker' => ['name' => 'Andi Demo', 'nik' => '3273010101900101'],
            'confirmation' => SalaryReport::CONFIRM_SESUAI,
            'complaint_status' => null,
        ],
        [
            'slug' => 'telat-lapor',
            'name' => 'CV Telat Lapor (Demo)',
            'province' => 'Jawa Tengah',
            'city' => 'Semarang',
            'verification' => 'verified',
            'worker' => ['name' => 'Bella Demo', 'nik' => '3374010202910102'],
            'confirmation' => null,
            'complaint_status' => null,
        ],
        [
            'slug' => 'baru-daftar',
            'name' => 'PT Baru Daftar (Demo)',
            'province' => 'DI Yogyakarta',
            'city' => 'Sleman',
            'verification' => 'pending',
            'worker' => null,
            'confirmation' => null,
            'complaint_status' => null,
        ],
        [
            'slug' => 'gaji-dibantah',
            'name' => 'PT Gaji Dibantah (Demo)',
            'province' => 'Jawa Timur',
            'city' => 'Surabaya',
            'verification' => 'verified',
            'worker' => ['name' => 'Citra Demo', 'nik' => '3578010303920103'],
            'confirmation' => SalaryReport::CONFIRM_TIDAK_SESUAI,
            'complaint_status' => 'masuk',
        ],
        [
            'slug' => 'banyak-temuan',
            'name' => 'PT Banyak Temuan (Demo)',
            'province' => 'Banten',
            'city' => 'Tangerang',
            'verification' => 'rejected',
            'worker' => ['name' => 'Doni Demo', 'nik' => '3671010404930104'],
            'confirmation' => null,
            'complaint_status' => 'mediasi',
        ],
    ];

    public function run(): void
    {
        $now = Carbon::now(self::TIMEZONE);

        foreach (self::COMPANIES as $data) {
            $company = $this->createCompany($data);

            if ($data['worker'] === null) {
                continue;
            }

            $worker = $this->createWorker($company, $data, $now);

            if ($data['confirmation'] !== null) {
                $this->createSalaryReports($worker, $data['confirmation'], $now);
            }

            if ($data['complaint_status'] !== null) {
                $this->createComplaint($worker, $data, $now);
            }
        }
    }

    private function createCompany(array $data): CompanyProfile
    {
        $user = $this->createUser("hr.{$data['slug']}@demo.sikerja.id", "HR {$data['name']}", 'perusahaan');

        return CompanyProfile::firstOrCreate(
            ['user_id' => $user->id],
            [
                'company_name' => $data['name'],
                'province' => $data['province'],
                'city' => $data['city'],
                'address' => "Alamat contoh, {$data['city']}",
                'verification_status' => $data['verification'],
            ]
        );
    }

    private function createWorker(CompanyProfile $company, array $data, Carbon $now): HiredWorker
    {
        $user = $this->createUser("pekerja.{$data['slug']}@demo.sikerja.id", $data['worker']['name'], 'pencari_kerja');

        $jobseeker = JobseekerProfile::firstOrCreate(
            ['user_id' => $user->id],
            [
                'nik' => $data['worker']['nik'],
                'nik_verified' => true,
                'province' => $data['province'],
                'city' => $data['city'],
            ]
        );

        return HiredWorker::firstOrCreate(
            ['company_profile_id' => $company->id, 'jobseeker_profile_id' => $jobseeker->id],
            [
                'position' => 'Staf Operasional',
                'agreed_salary' => self::MONTHLY_SALARY,
                'start_date' => $now->copy()->startOfMonth()->subMonths(3)->toDateString(),
                'employment_status' => HiredWorker::STATUS_AKTIF,
            ]
        );
    }

    /** Laporan gaji untuk bulan berjalan dan bulan sebelumnya. */
    private function createSalaryReports(HiredWorker $worker, string $confirmation, Carbon $now): void
    {
        foreach ([0, 1] as $monthsAgo) {
            $period = $now->copy()->startOfMonth()->subMonths($monthsAgo);

            SalaryReport::firstOrCreate(
                [
                    'hired_worker_id' => $worker->id,
                    'period_month' => $period->month,
                    'period_year' => $period->year,
                ],
                [
                    'company_profile_id' => $worker->company_profile_id,
                    'reported_amount' => self::MONTHLY_SALARY,
                    'payment_date' => $period->toDateString(),
                    'worker_confirmation_status' => $confirmation,
                ]
            );
        }
    }

    private function createComplaint(HiredWorker $worker, array $data, Carbon $now): void
    {
        $ticketNumber = 'DEMO-'.strtoupper($data['slug']);

        if (WorkerComplaint::query()->where('ticket_number', $ticketNumber)->exists()) {
            return;
        }

        $createdAt = $now->copy()->startOfMonth()->subMonths(2)->utc();

        (new WorkerComplaint)->forceFill([
            'ticket_number' => $ticketNumber,
            'jobseeker_profile_id' => $worker->jobseeker_profile_id,
            'company_profile_id' => $worker->company_profile_id,
            'complaint_type' => 'keterlambatan_gaji',
            'status' => $data['complaint_status'],
            'title' => 'Pembayaran gaji tidak sesuai jadwal',
            'description' => 'Data contoh: gaji diterima terlambat dari tanggal yang disepakati.',
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->save();
    }

    private function createUser(string $email, string $name, string $role): User
    {
        return User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make('password123'),
                'role' => $role,
                'is_active' => true,
            ]
        );
    }
}
