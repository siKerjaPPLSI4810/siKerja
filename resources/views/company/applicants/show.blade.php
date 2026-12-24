{{-- Feature 2.3 - PBI 2.3.1 (Profil & CV Pelamar), PBI 2.3.2 (Seleksi & Status Lamaran), PBI 2.3.3 (Penerimaan & Penawaran Gaji) --}}
@extends('company.layouts.app')

@section('title', 'Detail Pelamar & CV - '.($applicantUser?->name ?? 'Pelamar').' - SIkERJA')

@section('content')
<!-- Ringkasan Pelamar -->
<div class="card mb-4 no-print">
    <div class="card-body">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div>
                <h4 class="mb-1">{{ $applicantUser?->name ?? 'Pelamar' }}</h4>
                <div class="text-muted small">
                    Melamar posisi: <strong>{{ $job->title }}</strong>
                    | {{ $applicantUser?->email ?? '-' }}
                    @if ($applicantUser?->phone) | {{ $applicantUser->phone }} @endif
                    @if ($application->applied_at) | Melamar pada {{ $application->applied_at->format('d/m/Y H:i') }} @endif
                </div>
                <div class="mt-2 d-flex flex-wrap gap-2 align-items-center">
                    <span class="badge {{ $application->status_badge_class }}">
                        Status: {{ $application->status_label }}
                    </span>
                    @if ($application->offered_salary !== null)
                        <span class="badge bg-success-subtle text-success border border-success">
                            Penawaran Gaji: Rp {{ number_format((float) $application->offered_salary, 0, ',', '.') }}
                        </span>
                    @endif
                </div>
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('company.jobs.applicants.index', $job->id) }}" class="btn btn-outline-secondary btn-sm">
                    Kembali ke Daftar Pelamar
                </a>
                <button type="button" onclick="window.print()" class="btn btn-outline-primary btn-sm">
                    Cetak CV
                </button>
                <a href="{{ route('company.applicants.cv.download', $application->id) }}" class="btn btn-primary btn-sm">
                    Unduh CV (PDF)
                </a>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Kolom Kiri: Seleksi Status (PBI 2.3.2) & Penerimaan + Penawaran Gaji (PBI 2.3.3) -->
    <div class="col-lg-5 no-print">
        <!-- PBI 2.3.2: Seleksi Pelamar dan Perbarui Status Lamaran -->
        <div class="card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">Tahapan Seleksi & Status Lamaran</h6>
                <span class="badge {{ $application->status_badge_class }}">
                    {{ $application->status_label }}
                </span>
            </div>
            <div class="card-body">
                <div class="alert {{ $application->status_alert_class }} py-2 small mb-3">
                    <strong>Status Saat Ini: {{ $application->status_label }}</strong><br>
                    Setiap pembaruan status seleksi akan langsung tercatat dan terlihat pada halaman <strong>Riwayat Lamaran</strong> pelamar.
                </div>

                @php
                    $stageOrder = [
                        'terkirim' => '1. Terkirim',
                        'review' => '2. Dalam Peninjauan',
                        'wawancara' => '3. Wawancara',
                        'offering' => '4. Penawaran',
                        'diterima' => '5. Diterima',
                    ];
                    $stageKeys = array_keys($stageOrder);
                    $currentIndex = array_search($application->status, $stageKeys, true);
                @endphp

                <div class="mb-3">
                    <div class="fw-semibold small mb-2">Progres Tahapan Seleksi</div>
                    <div class="list-group list-group-flush border rounded small">
                        @foreach ($stageOrder as $stageKey => $stageLabel)
                            @php
                                $stepIndex = array_search($stageKey, $stageKeys, true);
                                $isCurrent = $application->status === $stageKey;
                                $isPassed = $currentIndex !== false && $stepIndex < $currentIndex;
                            @endphp
                            <div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <span class="{{ $isCurrent ? 'fw-bold text-primary' : '' }}">{{ $stageLabel }}</span>
                                @if ($isCurrent)
                                    <span class="badge {{ $application->status_badge_class }}">Aktif</span>
                                @elseif ($isPassed)
                                    <span class="badge bg-success">Selesai</span>
                                @else
                                    <span class="badge bg-light text-muted border">Belum</span>
                                @endif
                            </div>
                        @endforeach
                        @if ($application->status === 'ditolak')
                            <div class="list-group-item d-flex justify-content-between align-items-center py-2 bg-danger-subtle">
                                <span class="fw-bold text-danger">Hasil Akhir: Ditolak</span>
                                <span class="badge bg-danger">Ditolak</span>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="border rounded p-3 bg-light">
                    <div class="fw-semibold small mb-2">Perbarui Status Seleksi</div>
                    <form action="{{ route('company.applicants.status.update', $application->id) }}" method="POST">
                        @csrf
                        @method('PATCH')

                        <div class="mb-2">
                            <label for="status" class="form-label small mb-1">Pilih Tahapan Seleksi</label>
                            <select id="status" name="status" class="form-select form-select-sm @error('status') is-invalid @enderror" required>
                                @if ($application->status === 'diterima' && ! old('status'))
                                    <option value="" disabled selected>-- Saat ini: Diterima (pilih untuk mengubah) --</option>
                                @endif
                                @foreach ($selectionOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(old('status', $application->status) === $value)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            @error('status')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text small">
                                Untuk menetapkan kandidat sebagai <strong>Diterima</strong> beserta penawaran gaji, gunakan formulir Penetapan Penerimaan di bawah.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm w-100">
                            Simpan Perubahan Status
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- PBI 2.3.3: Menetapkan Penerimaan dan Penawaran Gaji -->
        <div class="card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">Penetapan Penerimaan & Penawaran Gaji</h6>
                @if ($application->status === 'diterima')
                    <span class="badge bg-success">Sudah Diterima</span>
                @else
                    <span class="badge bg-light text-dark border">Keputusan Akhir</span>
                @endif
            </div>
            <div class="card-body">
                @if ($application->status === 'diterima')
                    <div class="alert alert-success py-2 small mb-3">
                        <strong>Kandidat Diterima</strong><br>
                        Keputusan penerimaan telah ditetapkan dengan penawaran gaji sebesar
                        <strong>Rp {{ number_format((float) $application->offered_salary, 0, ',', '.') }}</strong>.
                    </div>
                @endif

                <table class="table table-bordered table-sm small mb-3">
                    <tbody>
                        <tr>
                            <th class="bg-light" style="width: 48%;">Estimasi Gaji Lowongan</th>
                            <td>
                                @if ($job->salary_around)
                                    Rp {{ number_format((float) $job->salary_around, 0, ',', '.') }}
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th class="bg-light">Ekspektasi Gaji Pelamar</th>
                            <td>
                                @if ($jobseeker->expected_salary)
                                    Rp {{ number_format((float) $jobseeker->expected_salary, 0, ',', '.') }}
                                @else
                                    <span class="text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th class="bg-light">Penawaran Gaji Tersimpan</th>
                            <td class="fw-semibold text-success">
                                @if ($application->offered_salary !== null)
                                    Rp {{ number_format((float) $application->offered_salary, 0, ',', '.') }}
                                @else
                                    <span class="text-muted fw-normal">Belum ditetapkan</span>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                </table>

                <form action="{{ route('company.applicants.accept', $application->id) }}" method="POST">
                    @csrf
                    @method('PATCH')

                    @php
                        $defaultSalary = old(
                            'offered_salary',
                            $application->offered_salary !== null
                                ? (int) $application->offered_salary
                                : ($job->salary_around ? (int) $job->salary_around : '')
                        );
                    @endphp

                    <div class="mb-3">
                        <label for="offered_salary" class="form-label small fw-semibold mb-1">
                            Nominal Penawaran Gaji Bulanan (Rp) <span class="text-danger">*</span>
                        </label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">Rp</span>
                            <input type="number"
                                id="offered_salary"
                                name="offered_salary"
                                min="1"
                                step="1"
                                value="{{ $defaultSalary }}"
                                class="form-control @error('offered_salary') is-invalid @enderror"
                                placeholder="Contoh: 8500000"
                                required>
                            @error('offered_salary')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div id="offered_salary_preview" class="form-text small">
                            @if (is_numeric($defaultSalary) && (float) $defaultSalary > 0)
                                Terbaca: <strong>Rp {{ number_format((float) $defaultSalary, 0, ',', '.') }}</strong>
                            @else
                                Masukkan angka nominal gaji bulanan dalam Rupiah.
                            @endif
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success btn-sm w-100">
                        {{ $application->status === 'diterima' ? 'Perbarui Nominal Penawaran Gaji' : 'Tetapkan Diterima & Simpan Penawaran Gaji' }}
                    </button>
                </form>
            </div>
        </div>

        <!-- Informasi Lamaran -->
        <div class="card mb-4">
            <div class="card-header bg-white">
                <h6 class="mb-0">Informasi Lamaran</h6>
            </div>
            <div class="card-body">
                <table class="table table-bordered table-sm small mb-0">
                    <tbody>
                        <tr>
                            <th class="bg-light" style="width: 40%;">Posisi Dilamar</th>
                            <td>{{ $job->title }}</td>
                        </tr>
                        <tr>
                            <th class="bg-light">Kategori</th>
                            <td>{{ $job->category }}</td>
                        </tr>
                        <tr>
                            <th class="bg-light">Lokasi & Tipe</th>
                            <td>{{ $job->location }} ({{ $job->job_type }})</td>
                        </tr>
                        <tr>
                            <th class="bg-light">Tanggal Melamar</th>
                            <td>{{ $application->applied_at ? $application->applied_at->format('d/m/Y H:i') : '-' }}</td>
                        </tr>
                        <tr>
                            <th class="bg-light">Catatan Pelamar</th>
                            <td>{{ $application->applicant_notes ?: '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Ringkasan Hasil Tes Psikologi Pelamar (Integrasi PBI 1.3.1 & 1.3.2) -->
        <div class="card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">Hasil Tes Psikologi Pelamar</h6>
                @if (($latestPsychSubmission ?? null) !== null && $latestPsychSubmission->result !== null && $latestPsychSubmission->result->psychological_test_id === $latestPsychSubmission->psychological_test_id)
                    @php
                        $applicantScaleMax = $latestPsychSubmission->result->scoring_snapshot['scale_max'] ?? 100;
                    @endphp
                    <span class="badge bg-primary">Skor: {{ $latestPsychSubmission->result->total_score }} / {{ $applicantScaleMax }}</span>
                @else
                    <span class="badge bg-light text-muted border">Belum Ada</span>
                @endif
            </div>
            <div class="card-body">
                @if (($latestPsychSubmission ?? null) !== null && $latestPsychSubmission->result !== null && $latestPsychSubmission->result->psychological_test_id === $latestPsychSubmission->psychological_test_id)
                    @php
                        $applicantScaleMax = $latestPsychSubmission->result->scoring_snapshot['scale_max'] ?? 100;
                        $isApplicantCustomRule = $latestPsychSubmission->result->scoring_version === \App\Services\PsychologicalTestConfigurableScoring::VERSION;
                    @endphp
                    <div class="small mb-2">
                        <div class="fw-semibold">{{ $latestPsychSubmission->test_title }}</div>
                        <div class="text-muted">
                            Dikumpulkan pada {{ $latestPsychSubmission->submitted_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                            &middot; Kebijakan: {{ \App\Services\PsychologicalTestPolicyService::policyLabel($latestPsychSubmission->relationLoaded('test') ? $latestPsychSubmission->test?->recognized_score_policy : null) }}
                        </div>
                        @if ($latestPsychSubmission->result->passed_standard === true)
                            <div class="fw-semibold text-success mt-1">Status: Memenuhi Standar</div>
                        @elseif ($latestPsychSubmission->result->passed_standard === false)
                            <div class="fw-semibold text-warning mt-1">Status: Belum Memenuhi Standar</div>
                        @endif
                    </div>
                    @if (is_array($latestPsychSubmission->result->category_scores) && count($latestPsychSubmission->result->category_scores) > 0)
                        <table class="table table-bordered table-sm small mb-2">
                            <thead class="table-light">
                                <tr>
                                    <th>Kategori</th>
                                    <th class="text-end" style="width: 30%;">Skor</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($latestPsychSubmission->result->category_scores as $category => $score)
                                    <tr>
                                        <td>{{ $category }}</td>
                                        <td class="text-end fw-semibold">{{ $score }} / {{ $applicantScaleMax }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    <div class="text-muted" style="font-size: 0.78rem;">
                        {{ $isApplicantCustomRule ? ($latestPsychSubmission->result->assessment_summary ?? 'Penilaian berdasarkan aturan konfigurasi admin pemerintah.') : 'Skor latihan internal siKERJA (skala 1–100); bukan asesmen psikologi resmi pemerintah.' }}
                    </div>
                @else
                    <p class="text-muted small mb-0">
                        Pelamar belum memiliki hasil tes psikologi yang dinilai.
                    </p>
                @endif
            </div>
        </div>
    </div>

    <!-- Kolom Kanan: Profil & CV Pelamar (PBI 2.3.1) -->
    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header bg-white d-flex justify-content-between align-items-center no-print">
                <h6 class="mb-0">Profil & Curriculum Vitae (CV) Pelamar</h6>
                <span class="badge bg-light text-dark border">Kelengkapan Profil: {{ $completeness['percentage'] }}%</span>
            </div>
            <div class="card-body p-4">
                <!-- Header Data Diri -->
                <div class="border-bottom pb-3 mb-3">
                    <h4 class="mb-1">{{ $applicantUser?->name ?? 'Pelamar' }}</h4>
                    <div class="small text-muted mb-1">
                        Email: {{ $applicantUser?->email ?? '-' }}
                        @if ($applicantUser?->phone) | Telepon: {{ $applicantUser->phone }} @endif
                        @if ($jobseeker->city || $jobseeker->province)
                            | Domisili: {{ trim(($jobseeker->city ?? '').', '.($jobseeker->province ?? ''), ', ') }}
                        @endif
                    </div>
                    <div class="small">
                        <strong>NIK:</strong> {{ $jobseeker->nik ?: '-' }}
                        ({{ $jobseeker->nik_verified ? 'Terverifikasi' : 'Belum Terverifikasi' }})
                        @if ($jobseeker->gender) | <strong>Jenis Kelamin:</strong> {{ $jobseeker->gender }} @endif
                        @if ($jobseeker->birth_date) | <strong>Tanggal Lahir:</strong> {{ $jobseeker->birth_date->format('d M Y') }} @endif
                        @if ($jobseeker->expected_salary)
                            | <strong>Ekspektasi Gaji:</strong> Rp {{ number_format((float) $jobseeker->expected_salary, 0, ',', '.') }}
                        @endif
                    </div>
                    @if ($jobseeker->address)
                        <div class="small mt-1"><strong>Alamat:</strong> {{ $jobseeker->address }}</div>
                    @endif
                </div>

                <!-- Ringkasan Profil -->
                <div class="mb-4">
                    <h6 class="fw-bold text-uppercase border-bottom pb-1">Ringkasan Profil</h6>
                    @if ($jobseeker->bio)
                        <p class="mb-0 small">{{ $jobseeker->bio }}</p>
                    @else
                        <p class="text-muted small mb-0">Belum ada ringkasan profil.</p>
                    @endif
                </div>

                <!-- Riwayat Pendidikan -->
                <div class="mb-4">
                    <h6 class="fw-bold text-uppercase border-bottom pb-1">Riwayat Pendidikan</h6>
                    @forelse ($jobseeker->educations as $edu)
                        <div class="d-flex justify-content-between small mb-2">
                            <div>
                                <div class="fw-bold">{{ $edu->institution_name }}</div>
                                <div>{{ $edu->degree }} - {{ $edu->major }}</div>
                            </div>
                            <div class="text-muted text-nowrap ms-2">{{ $edu->start_year }} - {{ $edu->end_year ?: 'Sekarang' }}</div>
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Belum ada data pendidikan.</p>
                    @endforelse
                </div>

                <!-- Pengalaman Kerja -->
                <div class="mb-4">
                    <h6 class="fw-bold text-uppercase border-bottom pb-1">Pengalaman Kerja</h6>
                    @forelse ($jobseeker->experiences as $exp)
                        <div class="small mb-3">
                            <div class="d-flex justify-content-between">
                                <div class="fw-bold">{{ $exp->position }} - {{ $exp->company_name }}</div>
                                <div class="text-muted text-nowrap ms-2">
                                    {{ $exp->start_date?->format('M Y') }} - {{ $exp->is_current ? 'Sekarang' : ($exp->end_date?->format('M Y') ?? '-') }}
                                </div>
                            </div>
                            @if ($exp->description)
                                <div class="mt-1">{{ $exp->description }}</div>
                            @endif
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Belum ada data pengalaman kerja.</p>
                    @endforelse
                </div>

                <!-- Kompetensi & Keahlian -->
                <div class="mb-4">
                    <h6 class="fw-bold text-uppercase border-bottom pb-1">Kompetensi dan Keahlian</h6>
                    @if ($jobseeker->skills->isNotEmpty())
                        <ul class="mb-0 small">
                            @foreach ($jobseeker->skills as $skill)
                                <li>{{ $skill->skill_name }} ({{ $skill->proficiency_level }})</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-muted small mb-0">Belum ada data kompetensi.</p>
                    @endif
                </div>

                <!-- Penghargaan & Sertifikasi -->
                <div>
                    <h6 class="fw-bold text-uppercase border-bottom pb-1">Penghargaan dan Sertifikasi</h6>
                    @forelse ($jobseeker->awards as $award)
                        <div class="small mb-2">
                            <div class="d-flex justify-content-between">
                                <div class="fw-bold">{{ $award->title }} - {{ $award->issuer }}</div>
                                <div class="text-muted text-nowrap ms-2">{{ $award->year }}</div>
                            </div>
                            @if ($award->description)
                                <div>{{ $award->description }}</div>
                            @endif
                        </div>
                    @empty
                        <p class="text-muted small mb-0">Belum ada data penghargaan.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const salaryInput = document.getElementById('offered_salary');
        const preview = document.getElementById('offered_salary_preview');

        if (salaryInput && preview) {
            const updatePreview = function () {
                const value = Number(salaryInput.value);
                if (value > 0 && Number.isFinite(value)) {
                    preview.innerHTML = 'Terbaca: <strong>Rp ' + Math.round(value).toLocaleString('id-ID') + '</strong>';
                } else {
                    preview.textContent = 'Masukkan angka nominal gaji bulanan dalam Rupiah.';
                }
            };

            salaryInput.addEventListener('input', updatePreview);
        }
    });
</script>
@endpush
