<?php

namespace Database\Seeders;

use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder data contoh akun perusahaan dan lowongan kerja 
 * Menyediakan akun perusahaan terverifikasi serta 4 contoh lowongan dengan status berbeda
 * (published, pending_approval, rejected, dan draft) 
 */
class CompanyJobSprint1Seeder extends Seeder
{
    /**
     * Menjalankan pengisian data contoh perusahaan dan lowongan kerja.
     */
    public function run(): void
    {
        // 1. Akun user HR perusahaan untuk login portal perusahaan (/perusahaan/masuk)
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

        // 2. Profil perusahaan dengan status legalitas terverifikasi Kemnaker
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
                'verification_notes' => 'Pemeriksaan berhasil: Identitas dan NPWP perusahaan valid serta terverifikasi.',
            ]
        );

        // 3. Contoh lowongan kerja per status (hanya dibuat jika perusahaan belum memiliki lowongan)
        if ($company->jobPostings()->count() === 0) {
            // Contoh lowongan aktif yang sudah disetujui Kemnaker (published)
            JobPosting::create([
                'company_profile_id' => $company->id,
                'title' => 'Senior Fullstack Web Developer',
                'category' => 'Teknologi Informasi',
                'job_type' => 'Penuh Waktu',
                'location' => 'Jakarta Selatan',
                'education_requirement' => 'D4/S1',
                'description' => 'Merancang arsitektur, mengembangkan fitur end-to-end, serta memelihara performa dan skalabilitas aplikasi web perusahaan.',
                'requirements' => 'Minimal 3 tahun pengalaman PHP Laravel, mahir perancangan basis data MySQL, REST API, dan terbiasa menggunakan Git.',
                'quota' => 2,
                'salary_around' => 12500000,
                'status' => 'published',
                'deadline' => now()->addDays(20)->format('Y-m-d'),
            ]);

            // Contoh lowongan yang sedang menunggu verifikasi Kemnaker (pending_approval)
            JobPosting::create([
                'company_profile_id' => $company->id,
                'title' => 'Backend Security Engineer',
                'category' => 'Teknologi Informasi',
                'job_type' => 'Penuh Waktu',
                'location' => 'Jakarta Selatan',
                'education_requirement' => 'D4/S1',
                'description' => 'Melakukan audit keamanan aplikasi secara berkala, mengamankan transmisi data, serta menangani mitigasi celah kerentanan sistem.',
                'requirements' => 'Pengalaman minimal 2 tahun di bidang keamanan aplikasi web, memahami OWASP Top 10, enkripsi data, dan manajemen autentikasi.',
                'quota' => 1,
                'salary_around' => 14000000,
                'status' => 'pending_approval',
                'deadline' => now()->addDays(30)->format('Y-m-d'),
            ]);

            // Contoh lowongan yang ditolak Kemnaker beserta alasan penolakannya (rejected)
            JobPosting::create([
                'company_profile_id' => $company->id,
                'title' => 'Staf Administrasi Gudang',
                'category' => 'Logistik & Transportasi',
                'job_type' => 'Penuh Waktu',
                'location' => 'Jakarta Selatan',
                'education_requirement' => 'SMA/SMK',
                'description' => 'Mencatat arus keluar masuk barang gudang, menyusun laporan stok harian, serta memastikan kesesuaian dokumen pengiriman logistik.',
                'requirements' => 'Teliti, jujur, disiplin, memahami dasar administrasi inventaris, dan terampil mengoperasikan Microsoft Excel atau spreadsheet.',
                'quota' => 2,
                'salary_around' => 3500000,
                'status' => 'rejected',
                'rejection_reason' => 'Estimasi gaji di bawah standar Upah Minimum Provinsi DKI Jakarta. Harap sesuaikan gaji.',
                'deadline' => now()->addDays(14)->format('Y-m-d'),
            ]);

            // Contoh lowongan yang masih disimpan sebagai draf (draft)
            JobPosting::create([
                'company_profile_id' => $company->id,
                'title' => 'UI UX Designer Intern',
                'category' => 'Teknologi Informasi',
                'job_type' => 'Paruh Waktu',
                'location' => 'Kota Bandung',
                'education_requirement' => 'D3',
                'description' => 'Membantu tim produk merancang wireframe, prototipe antarmuka pengguna, serta pengujian kegunaan untuk layanan ketenagakerjaan digital.',
                'requirements' => 'Mahasiswa aktif atau lulusan baru D3/S1, menguasai dasar Figma, memahami prinsip desain responsif, dan mampu bekerja dalam tim.',
                'quota' => 1,
                'salary_around' => 4500000,
                'status' => 'draft',
                'deadline' => now()->addDays(15)->format('Y-m-d'),
            ]);
        }
    }
}