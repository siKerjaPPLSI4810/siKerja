<?php

namespace Database\Seeders;

use App\Models\CompanyProfile;
use App\Models\JobPosting;
use App\Models\JobseekerProfile;
use App\Models\PsychologicalTest;
use App\Models\User;
use App\Services\PsychologicalTestPracticeScoring;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class GovernmentWorkforceMappingSeeder extends Seeder
{
    /**
     * Seed data uji untuk Epic 3 - Feature 3.3 Pemetaan Tenaga Kerja (PBI 3.3.1, 3.3.2, 3.3.3).
     */
    public function run(): void
    {
        // 1. Akun Admin Pemerintah (Kemnaker)
        $admin = User::updateOrCreate(
            ['email' => 'admin.kemnaker@sikerja.id'],
            [
                'name' => 'Admin Pemetaan Kemnaker',
                'phone' => '0215255733',
                'password' => Hash::make('password123'),
                'role' => 'pemerintah',
                'is_active' => true,
            ]
        );

        // 2. Data Uji Pencari Kerja Beragam Lokasi, Pendidikan, Kompetensi, dan Periode Pendaftaran
        $jobseekers = [
            [
                'email' => 'bagaskoro@sikerja.id',
                'name' => 'Bagaskoro Novian Widayanto',
                'phone' => '081234567890',
                'nik' => '3273011505020001',
                'nik_verified' => true,
                'birth_date' => '2002-05-15',
                'gender' => 'Laki-laki',
                'province' => 'Jawa Barat',
                'city' => 'Kota Bandung',
                'address' => 'Jl. Telekomunikasi No. 1, Terusan Buahbatu, Bandung',
                'bio' => 'Lulusan S1 Sistem Informasi dengan keahlian pengembangan web PHP Laravel, analisis sistem, dan basis data MySQL.',
                'expected_salary' => 8500000,
                'days_ago' => 2,
                'educations' => [
                    ['institution_name' => 'Telkom University', 'degree' => 'D4/S1', 'major' => 'Sistem Informasi', 'start_year' => 2022, 'end_year' => 2026],
                ],
                'skills' => [
                    ['skill_name' => 'Laravel & PHP', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'MySQL & Database Design', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'System Analysis & Design', 'proficiency_level' => 'Menengah'],
                ],
                'experiences' => [
                    ['company_name' => 'PT Digital Ketenagakerjaan Nusantara', 'position' => 'Fullstack Web Developer Intern', 'start_date' => '2025-07-01', 'end_date' => '2025-12-31', 'is_current' => false, 'description' => 'Membangun aplikasi web Laravel dan manajemen basis data relasional MySQL.'],
                ],
            ],
            [
                'email' => 'nadia.putri@sikerja.id',
                'name' => 'Nadia Putri Rahmawati',
                'phone' => '081345678901',
                'nik' => '3174014408000002',
                'nik_verified' => true,
                'birth_date' => '2000-08-04',
                'gender' => 'Perempuan',
                'province' => 'DKI Jakarta',
                'city' => 'Jakarta Selatan',
                'address' => 'Jl. Kemang Raya No. 22, Jakarta Selatan',
                'bio' => 'Software Engineer berpengalaman PHP Laravel, MySQL, API REST, dan keamanan aplikasi web.',
                'expected_salary' => 11500000,
                'days_ago' => 5,
                'educations' => [
                    ['institution_name' => 'Universitas Indonesia', 'degree' => 'D4/S1', 'major' => 'Teknik Informatika', 'start_year' => 2018, 'end_year' => 2022],
                ],
                'skills' => [
                    ['skill_name' => 'Laravel & PHP', 'proficiency_level' => 'Ahli'],
                    ['skill_name' => 'MySQL & Database Design', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'Keamanan Aplikasi Web', 'proficiency_level' => 'Menengah'],
                ],
                'experiences' => [
                    ['company_name' => 'PT Awan Digital Indonesia', 'position' => 'Backend Web Developer', 'start_date' => '2022-09-01', 'end_date' => null, 'is_current' => true, 'description' => 'Pengembangan backend PHP Laravel, optimasi MySQL, dan layanan skala nasional.'],
                ],
            ],
            [
                'email' => 'dimas.pratama@sikerja.id',
                'name' => 'Dimas Pratama Saputra',
                'phone' => '081567890123',
                'nik' => '3374021203990003',
                'nik_verified' => true,
                'birth_date' => '1999-03-12',
                'gender' => 'Laki-laki',
                'province' => 'Jawa Tengah',
                'city' => 'Kota Semarang',
                'address' => 'Jl. Pandanaran No. 45, Semarang',
                'bio' => 'Staf akuntansi dan pajak berpengalaman dalam penyusunan laporan keuangan, rekonsiliasi bank, dan Microsoft Excel lanjutan.',
                'expected_salary' => 6500000,
                'days_ago' => 18,
                'educations' => [
                    ['institution_name' => 'Universitas Diponegoro', 'degree' => 'D4/S1', 'major' => 'Akuntansi', 'start_year' => 2017, 'end_year' => 2021],
                ],
                'skills' => [
                    ['skill_name' => 'Akuntansi & Laporan Keuangan', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'Microsoft Excel', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'Perpajakan Brevet A/B', 'proficiency_level' => 'Menengah'],
                ],
                'experiences' => [
                    ['company_name' => 'CV Mitra Niaga Sentosa', 'position' => 'Staf Akuntansi & Keuangan', 'start_date' => '2021-10-01', 'end_date' => null, 'is_current' => true, 'description' => 'Menyusun laporan keuangan bulanan, audit internal, dan pelaporan pajak.'],
                ],
            ],
            [
                'email' => 'rizky.hidayat@sikerja.id',
                'name' => 'Rizky Hidayat',
                'phone' => '082112233445',
                'nik' => '3175032107010004',
                'nik_verified' => true,
                'birth_date' => '2001-07-21',
                'gender' => 'Laki-laki',
                'province' => 'DKI Jakarta',
                'city' => 'Jakarta Timur',
                'address' => 'Jl. Raya Bekasi KM 18, Jakarta Timur',
                'bio' => 'Berpengalaman mengelola pencatatan stok gudang, administrasi logistik, dan pengolahan data spreadsheet.',
                'expected_salary' => 5200000,
                'days_ago' => 24,
                'educations' => [
                    ['institution_name' => 'SMK Negeri 26 Jakarta', 'degree' => 'SMA/SMK', 'major' => 'Manajemen Logistik', 'start_year' => 2016, 'end_year' => 2019],
                ],
                'skills' => [
                    ['skill_name' => 'Administrasi Gudang & Inventaris', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'Microsoft Excel', 'proficiency_level' => 'Menengah'],
                    ['skill_name' => 'Pengolahan Data Spreadsheet', 'proficiency_level' => 'Menengah'],
                ],
                'experiences' => [
                    ['company_name' => 'PT Ekspedisi Nusantara Jaya', 'position' => 'Admin Gudang & Logistik', 'start_date' => '2020-02-01', 'end_date' => '2025-11-01', 'is_current' => false, 'description' => 'Pencatatan keluar masuk barang gudang, stock opname, dan pelaporan logistik harian.'],
                ],
            ],
            [
                'email' => 'clara.wijaya@sikerja.id',
                'name' => 'Clara Wijaya Kusuma',
                'phone' => '085233445566',
                'nik' => '3578045511010005',
                'nik_verified' => true,
                'birth_date' => '2001-11-15',
                'gender' => 'Perempuan',
                'province' => 'Jawa Timur',
                'city' => 'Kota Surabaya',
                'address' => 'Jl. Darmo Permai No. 12, Surabaya',
                'bio' => 'Desainer UI/UX dengan pengalaman merancang prototipe Figma dan antarmuka responsif web/mobile.',
                'expected_salary' => 7000000,
                'days_ago' => 45,
                'educations' => [
                    ['institution_name' => 'Politeknik Elektronika Negeri Surabaya', 'degree' => 'D3', 'major' => 'Teknik Multimedia', 'start_year' => 2019, 'end_year' => 2022],
                ],
                'skills' => [
                    ['skill_name' => 'Figma & Prototyping', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'Desain UI/UX Responsif', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'HTML & Bootstrap', 'proficiency_level' => 'Menengah'],
                ],
                'experiences' => [
                    ['company_name' => 'Studio Kreatif Timur', 'position' => 'UI/UX Designer', 'start_date' => '2023-01-01', 'end_date' => null, 'is_current' => true, 'description' => 'Merancang wireframe, design system, dan prototipe Figma untuk aplikasi layanan publik.'],
                ],
            ],
            [
                'email' => 'hendri.kurniawan@sikerja.id',
                'name' => 'Hendri Kurniawan',
                'phone' => '085677889900',
                'nik' => '3275050809980006',
                'nik_verified' => false,
                'birth_date' => '1998-09-08',
                'gender' => 'Laki-laki',
                'province' => 'Jawa Barat',
                'city' => 'Kota Bekasi',
                'address' => 'Jl. Ahmad Yani No. 88, Bekasi',
                'bio' => 'Teknisi manufaktur dan pengawas mutu produksi (Quality Control) bersertifikasi K3 industri.',
                'expected_salary' => 6800000,
                'days_ago' => 75,
                'educations' => [
                    ['institution_name' => 'Politeknik Manufaktur Bandung', 'degree' => 'D3', 'major' => 'Teknik Mesin Industri', 'start_year' => 2016, 'end_year' => 2019],
                ],
                'skills' => [
                    ['skill_name' => 'Quality Control & K3', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'Perawatan Mesin Produksi', 'proficiency_level' => 'Menengah'],
                    ['skill_name' => 'AutoCAD', 'proficiency_level' => 'Pemula'],
                ],
                'experiences' => [
                    ['company_name' => 'PT Baja Presisi Cikarang', 'position' => 'Staff Quality Control Produksi', 'start_date' => '2019-11-01', 'end_date' => '2025-08-01', 'is_current' => false, 'description' => 'Inspeksi kualitas produk manufaktur dan penerapan standar K3 pabrik.'],
                ],
            ],
            [
                'email' => 'farah.nabila@sikerja.id',
                'name' => 'Farah Nabila, M.Kom',
                'phone' => '081900112233',
                'nik' => '3404064902970007',
                'nik_verified' => true,
                'birth_date' => '1997-02-09',
                'gender' => 'Perempuan',
                'province' => 'DI Yogyakarta',
                'city' => 'Kabupaten Sleman',
                'address' => 'Jl. Kaliurang KM 7, Sleman',
                'bio' => 'Magister Ilmu Komputer dengan spesialisasi analitik data, Python, SQL, dan visualisasi statistik.',
                'expected_salary' => 13000000,
                'days_ago' => 130,
                'educations' => [
                    ['institution_name' => 'Universitas Gadjah Mada', 'degree' => 'S2', 'major' => 'Ilmu Komputer', 'start_year' => 2020, 'end_year' => 2022],
                ],
                'skills' => [
                    ['skill_name' => 'Python & Analisis Data', 'proficiency_level' => 'Ahli'],
                    ['skill_name' => 'MySQL & Database Design', 'proficiency_level' => 'Mahir'],
                    ['skill_name' => 'Microsoft Excel', 'proficiency_level' => 'Mahir'],
                ],
                'experiences' => [
                    ['company_name' => 'PT Analitika Nasional', 'position' => 'Senior Data Analyst', 'start_date' => '2022-08-01', 'end_date' => null, 'is_current' => true, 'description' => 'Analisis statistik tenaga kerja, dashboard KPI, dan pengolahan data Python SQL.'],
                ],
            ],
        ];

        foreach ($jobseekers as $item) {
            $user = User::updateOrCreate(
                ['email' => $item['email']],
                [
                    'name' => $item['name'],
                    'phone' => $item['phone'],
                    'password' => Hash::make('password123'),
                    'role' => 'pencari_kerja',
                    'is_active' => true,
                ]
            );

            $profile = JobseekerProfile::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'nik' => $item['nik'],
                    'nik_verified' => $item['nik_verified'],
                    'birth_date' => $item['birth_date'],
                    'gender' => $item['gender'],
                    'province' => $item['province'],
                    'city' => $item['city'],
                    'address' => $item['address'],
                    'bio' => $item['bio'],
                    'expected_salary' => $item['expected_salary'],
                ]
            );

            $createdAt = now()->subDays($item['days_ago']);
            $profile->timestamps = false;
            $profile->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
            $profile->timestamps = true;

            if ($profile->educations()->count() === 0) {
                $profile->educations()->createMany($item['educations']);
            }
            if ($profile->skills()->count() === 0) {
                $profile->skills()->createMany($item['skills']);
            }
            if ($profile->experiences()->count() === 0) {
                $profile->experiences()->createMany($item['experiences']);
            }
        }

        // 3. Perusahaan & Lowongan Industri Tayang untuk Pencocokan PBI 3.3.2
        $companyUser = User::updateOrCreate(
            ['email' => 'hr@solusitekno.co.id'],
            [
                'name' => 'HR PT Solusi Teknologi Nusantara',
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
                'verification_notes' => 'Perusahaan terverifikasi oleh Kemnaker.',
            ]
        );

        $jobs = [
            [
                'title' => 'Senior Fullstack Web Developer',
                'category' => 'Teknologi Informasi',
                'job_type' => 'Penuh Waktu',
                'location' => 'Jakarta Selatan',
                'education_requirement' => 'D4/S1',
                'description' => 'Merancang, membangun, dan memelihara aplikasi web layanan ketenagakerjaan skala nasional.',
                'requirements' => 'Menguasai PHP Laravel, basis data MySQL, analisis sistem, dan pengalaman pengembangan aplikasi web.',
                'quota' => 3,
                'salary_around' => 12000000,
                'status' => 'published',
                'deadline' => now()->addDays(25)->format('Y-m-d'),
            ],
            [
                'title' => 'Staf Akuntansi dan Pajak',
                'category' => 'Keuangan & Perbankan',
                'job_type' => 'Penuh Waktu',
                'location' => 'Kota Semarang',
                'education_requirement' => 'D4/S1',
                'description' => 'Bertanggung jawab menyusun laporan keuangan bulanan, rekonsiliasi, dan pelaporan pajak perusahaan.',
                'requirements' => 'Lulusan Akuntansi, mahir Microsoft Excel, memahami laporan keuangan dan perpajakan Brevet.',
                'quota' => 2,
                'salary_around' => 7500000,
                'status' => 'published',
                'deadline' => now()->addDays(30)->format('Y-m-d'),
            ],
            [
                'title' => 'Koordinator Administrasi Gudang',
                'category' => 'Logistik & Transportasi',
                'job_type' => 'Penuh Waktu',
                'location' => 'Jakarta Timur',
                'education_requirement' => 'SMA/SMK',
                'description' => 'Mengelola pencatatan inventaris, arus keluar masuk barang gudang, dan laporan distribusi harian.',
                'requirements' => 'Menguasai administrasi gudang, inventaris, Microsoft Excel, dan pengolahan data spreadsheet.',
                'quota' => 4,
                'salary_around' => 5800000,
                'status' => 'published',
                'deadline' => now()->addDays(20)->format('Y-m-d'),
            ],
            [
                'title' => 'UI UX Product Designer',
                'category' => 'Teknologi Informasi',
                'job_type' => 'Penuh Waktu',
                'location' => 'Kota Surabaya',
                'education_requirement' => 'D3',
                'description' => 'Merancang antarmuka responsif dan prototipe interaktif untuk aplikasi layanan digital.',
                'requirements' => 'Mahir Figma, prototyping, desain UI UX responsif, serta memahami HTML dan Bootstrap.',
                'quota' => 2,
                'salary_around' => 8000000,
                'status' => 'published',
                'deadline' => now()->addDays(28)->format('Y-m-d'),
            ],
            [
                'title' => 'Inspektur Quality Control Produksi',
                'category' => 'Manufaktur & Pabrik',
                'job_type' => 'Penuh Waktu',
                'location' => 'Kota Bekasi',
                'education_requirement' => 'D3',
                'description' => 'Melakukan pengawasan mutu lini produksi pabrik dan kepatuhan prosedur keselamatan kerja.',
                'requirements' => 'Lulusan Teknik Mesin atau Industri, menguasai Quality Control, K3, dan perawatan mesin produksi.',
                'quota' => 2,
                'salary_around' => 7200000,
                'status' => 'published',
                'deadline' => now()->addDays(21)->format('Y-m-d'),
            ],
        ];

        foreach ($jobs as $jobData) {
            JobPosting::updateOrCreate(
                [
                    'company_profile_id' => $company->id,
                    'title' => $jobData['title'],
                ],
                $jobData + ['approved_by' => $admin->id]
            );
        }

        // 4. Paket Tes Psikologi Standar Pemerintah (PBI 3.3.3 -> tersambung ke PBI 1.3.1)
        $psychTest = PsychologicalTest::updateOrCreate(
            ['title' => 'Tes Psikologi Standar Pemerintah - Paket A'],
            [
                'description' => 'Paket tes psikologi kerja standar Kemnaker untuk memetakan sikap kerja, pemecahan masalah, dan integritas pencari kerja.',
                'duration_minutes' => 30,
                'is_active' => true,
                'scoring_version' => PsychologicalTestPracticeScoring::VERSION,
                'created_by' => $admin->id,
            ]
        );

        if ($psychTest->questions()->count() === 0) {
            $psychTest->questions()->createMany([
                [
                    'question_text' => 'Ketika menghadapi tenggat waktu pekerjaan yang sangat ketat sementara ada rekan tim yang kesulitan, langkah apa yang paling Anda utamakan?',
                    'category' => 'Situasi Kerja',
                    'question_order' => 1,
                    'option_a' => 'Menyelesaikan tugas sendiri terlebih dahulu tanpa berkoordinasi dengan tim.',
                    'option_b' => 'Menunggu arahan atasan sebelum mengambil tindakan apa pun.',
                    'option_c' => 'Mengatur prioritas tugas bersama tim dan membantu rekan setelah tugas kritis aman.',
                    'option_d' => 'Menunda tenggat waktu agar beban kerja terasa lebih ringan.',
                    'score_a' => 2,
                    'score_b' => 2,
                    'score_c' => 4,
                    'score_d' => 1,
                ],
                [
                    'question_text' => 'Anda diminta beradaptasi dengan prosedur kerja digital baru yang belum pernah Anda gunakan sebelumnya. Bagaimana respons Anda?',
                    'category' => 'Situasi Kerja',
                    'question_order' => 2,
                    'option_a' => 'Menolak perubahan karena cara lama sudah terasa nyaman.',
                    'option_b' => 'Mempelajari panduan secara mandiri dan meminta pelatihan singkat bila diperlukan.',
                    'option_c' => 'Menggunakannya hanya ketika diawasi oleh pimpinan.',
                    'option_d' => 'Meminta rekan lain mengerjakan bagian yang memakai sistem baru.',
                    'score_a' => 1,
                    'score_b' => 4,
                    'score_c' => 2,
                    'score_d' => 1,
                ],
                [
                    'question_text' => 'Jika terjadi kesalahan data pada laporan yang akan segera dikirim ke mitra industri, tindakan apa yang paling tepat?',
                    'category' => 'Pemecahan Masalah',
                    'question_order' => 3,
                    'option_a' => 'Tetap mengirim laporan agar tidak terlambat dan memperbaikinya nanti jika ditanya.',
                    'option_b' => 'Menelusuri akar kesalahan, memperbaiki data, dan segera mengomunikasikan pembaruan ke pihak terkait.',
                    'option_c' => 'Menghapus bagian data yang bermasalah tanpa catatan.',
                    'option_d' => 'Menyalahkan bagian penginput data sebelumnya.',
                    'score_a' => 1,
                    'score_b' => 4,
                    'score_c' => 1,
                    'score_d' => 1,
                ],
                [
                    'question_text' => 'Dalam rapat pemecahan masalah proyek, muncul dua usulan teknis yang berbeda. Apa pendekatan yang paling konstruktif?',
                    'category' => 'Pemecahan Masalah',
                    'question_order' => 4,
                    'option_a' => 'Membandingkan kedua opsi secara objektif berdasarkan data, risiko, dan dampak terhadap target.',
                    'option_b' => 'Memilih usulan dari anggota tim yang paling dekat dengan Anda.',
                    'option_c' => 'Menghindari diskusi dan menyerahkan keputusan secara acak.',
                    'option_d' => 'Mempertahankan pendapat sendiri meski data menunjukkan sebaliknya.',
                    'score_a' => 4,
                    'score_b' => 2,
                    'score_c' => 1,
                    'score_d' => 1,
                ],
                [
                    'question_text' => 'Anda mengetahui adanya prosedur keselamatan atau kepatuhan kerja yang sering dilewati demi mempercepat target. Apa sikap Anda?',
                    'category' => 'Integritas & Etika',
                    'question_order' => 5,
                    'option_a' => 'Ikut melewati prosedur agar dianggap cepat bekerja.',
                    'option_b' => 'Mengingatkan secara sopan dan melaporkan evaluasi prosedur kepada penanggung jawab.',
                    'option_c' => 'Mendiamkannya selama tidak berdampak pada pekerjaan pribadi Anda.',
                    'option_d' => 'Membicarakannya di luar forum resmi tanpa solusi.',
                    'score_a' => 1,
                    'score_b' => 4,
                    'score_c' => 2,
                    'score_d' => 1,
                ],
                [
                    'question_text' => 'Seorang kenalan meminta Anda membagikan data pribadi pelamar kerja di luar ketentuan resmi. Bagaimana keputusan Anda?',
                    'category' => 'Integritas & Etika',
                    'question_order' => 6,
                    'option_a' => 'Memberikannya sebagian asal tidak diketahui pimpinan.',
                    'option_b' => 'Menolak secara tegas dan menjelaskan bahwa kerahasiaan data dilindungi aturan.',
                    'option_c' => 'Mengirimkannya melalui pesan pribadi agar tidak tercatat sistem.',
                    'option_d' => 'Menunda jawaban tanpa memberikan kejelasan aturan.',
                    'score_a' => 1,
                    'score_b' => 4,
                    'score_c' => 1,
                    'score_d' => 2,
                ],
            ]);
        }
    }
}
