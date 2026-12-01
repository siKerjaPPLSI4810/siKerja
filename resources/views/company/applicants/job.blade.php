{{-- Feature 2.3 - PBI 2.3.1 (Daftar Pelamar Per Lowongan) --}}
@extends('company.layouts.app')

@section('title', 'Daftar Pelamar - '.$job->title.' - SIkERJA')

@section('content')
<!-- Header Informasi Lowongan -->
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-2">
            <div>
                <div class="text-muted small mb-1">Daftar Pelamar Lowongan</div>
                <h4 class="mb-1">{{ $job->title }}</h4>
                <div class="text-muted small">
                    {{ $job->category }} | {{ $job->location }} | {{ $job->job_type }} | Min. {{ $job->education_requirement }}
                </div>
                <div class="mt-2 d-flex flex-wrap gap-2 small">
                    <span class="badge bg-light text-success border">
                        Estimasi Gaji: Rp {{ number_format((float) $job->salary_around, 0, ',', '.') }}
                    </span>
                    <span class="badge bg-light text-dark border">
                        Diterima: {{ $summary['diterima'] }} / Kuota {{ $job->quota }} orang
                    </span>
                    @if ($job->deadline)
                        <span class="badge bg-light text-dark border">
                            Tenggat: {{ $job->deadline->format('d/m/Y') }}
                        </span>
                    @endif
                </div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('company.jobs.index') }}" class="btn btn-outline-secondary btn-sm">
                    Kembali ke Kelola Lowongan
                </a>
                <a href="{{ route('company.applicants.index') }}" class="btn btn-outline-primary btn-sm">
                    Semua Pelamar
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Ringkasan Status Pelamar Lowongan Ini -->
@php
    $summaryCards = [
        ['key' => null, 'label' => 'Semua', 'count' => $summary['total'], 'color' => 'text-dark'],
        ['key' => 'terkirim', 'label' => 'Terkirim', 'count' => $summary['terkirim'], 'color' => 'text-secondary'],
        ['key' => 'review', 'label' => 'Peninjauan', 'count' => $summary['review'], 'color' => 'text-info'],
        ['key' => 'wawancara', 'label' => 'Wawancara', 'count' => $summary['wawancara'], 'color' => 'text-warning'],
        ['key' => 'offering', 'label' => 'Penawaran', 'count' => $summary['offering'], 'color' => 'text-primary'],
        ['key' => 'diterima', 'label' => 'Diterima', 'count' => $summary['diterima'], 'color' => 'text-success'],
        ['key' => 'ditolak', 'label' => 'Ditolak', 'count' => $summary['ditolak'], 'color' => 'text-danger'],
    ];
@endphp
<div class="row g-2 mb-4">
    @foreach ($summaryCards as $card)
        @php
            $params = array_filter([
                'status' => $card['key'],
                'q' => $search !== '' ? $search : null,
            ], fn ($v) => $v !== null);
            $isActive = $statusFilter === $card['key'];
        @endphp
        <div class="col-6 col-md-3 col-lg">
            <a href="{{ route('company.jobs.applicants.index', array_merge(['job' => $job->id], $params)) }}" class="text-decoration-none">
                <div class="card h-100 {{ $isActive ? 'border-primary' : '' }}">
                    <div class="card-body py-2 px-3">
                        <div class="text-muted small text-truncate">{{ $card['label'] }}</div>
                        <div class="fs-5 fw-bold {{ $card['color'] }}">{{ $card['count'] }}</div>
                    </div>
                </div>
            </a>
        </div>
    @endforeach
</div>

<!-- Filter Status & Pencarian -->
<div class="card mb-4">
    <div class="card-body py-3">
        <form action="{{ route('company.jobs.applicants.index', $job->id) }}" method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="status" class="form-label small mb-1">Status Seleksi</label>
                <select id="status" name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    @foreach ($statusLabels as $key => $label)
                        <option value="{{ $key }}" @selected($statusFilter === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-5">
                <label for="q" class="form-label small mb-1">Cari Nama / Email Pelamar</label>
                <input type="text"
                    id="q"
                    name="q"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Ketik nama atau alamat email pelamar...">
            </div>
            <div class="col-md-3 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                <a href="{{ route('company.jobs.applicants.index', $job->id) }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Pelamar Per Lowongan -->
<div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h6 class="mb-0">Daftar Pelamar - {{ $job->title }}</h6>
        <span class="badge bg-light text-dark border">Menampilkan {{ $applications->total() }} Pelamar</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Pelamar</th>
                        <th>Ringkasan Kualifikasi</th>
                        <th>Tanggal Melamar</th>
                        <th>Ekspektasi & Penawaran Gaji</th>
                        <th>Status Seleksi</th>
                        <th class="text-end" style="min-width: 195px;">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($applications as $application)
                        @php
                            $applicant = $application->jobseeker;
                            $applicantUser = $applicant?->user;
                            $latestEducation = $applicant?->educations?->first();
                        @endphp
                        <tr>
                            <td>
                                <div class="fw-bold text-dark">
                                    {{ $applicantUser?->name ?? 'Pelamar' }}
                                    @if ($applicant?->nik_verified)
                                        <span class="badge bg-success ms-1">NIK Terverifikasi</span>
                                    @endif
                                </div>
                                <div class="text-muted">
                                    {{ $applicantUser?->email ?? '-' }}
                                    @if ($applicantUser?->phone)
                                        | {{ $applicantUser->phone }}
                                    @endif
                                </div>
                                @if ($applicant?->city || $applicant?->province)
                                    <div class="text-muted">
                                        {{ trim(($applicant->city ?? '').', '.($applicant->province ?? ''), ', ') }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if ($latestEducation)
                                    <div class="fw-semibold">{{ $latestEducation->degree }} - {{ $latestEducation->major }}</div>
                                    <div class="text-muted">{{ $latestEducation->institution_name }}</div>
                                @else
                                    <div class="text-muted fst-italic">Pendidikan belum dilengkapi</div>
                                @endif
                                @if ($applicant && $applicant->skills->isNotEmpty())
                                    <div class="mt-1">
                                        @foreach ($applicant->skills->take(3) as $skill)
                                            <span class="badge bg-light text-dark border fw-normal">{{ $skill->skill_name }}</span>
                                        @endforeach
                                        @if ($applicant->skills->count() > 3)
                                            <span class="text-muted">+{{ $applicant->skills->count() - 3 }} lainnya</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <div>{{ $application->applied_at ? $application->applied_at->format('d/m/Y H:i') : '-' }}</div>
                                @if ($application->applicant_notes)
                                    <div class="text-muted text-truncate" style="max-width: 180px;" title="{{ $application->applicant_notes }}">
                                        {{ $application->applicant_notes }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="text-muted">
                                    Ekspektasi:
                                    @if ($applicant?->expected_salary)
                                        <strong>Rp {{ number_format((float) $applicant->expected_salary, 0, ',', '.') }}</strong>
                                    @else
                                        -
                                    @endif
                                </div>
                                @if ($application->offered_salary !== null)
                                    <div class="fw-semibold text-success mt-1">
                                        Penawaran: Rp {{ number_format((float) $application->offered_salary, 0, ',', '.') }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $application->status_badge_class }}">
                                    {{ $application->status_label }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-flex justify-content-end gap-1 flex-wrap">
                                    <a href="{{ route('company.applicants.show', $application->id) }}" class="btn btn-sm btn-primary">
                                        Profil, CV & Seleksi
                                    </a>
                                    <a href="{{ route('company.applicants.cv.download', $application->id) }}" class="btn btn-sm btn-outline-secondary">
                                        Unduh CV
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                Belum ada pelamar pada lowongan ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @if ($applications->hasPages())
        <div class="card-footer bg-white d-flex justify-content-center">
            {{ $applications->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection
