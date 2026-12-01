{{-- Feature 2.3 - PBI 2.3.1 (Daftar Seluruh Pelamar Perusahaan) --}}
@extends('company.layouts.app')

@section('title', 'Pengelolaan Pelamar & Seleksi - SIkERJA')

@section('content')
<!-- Header Pengelolaan Pelamar -->
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div>
                <h4 class="mb-1">Pengelolaan Pelamar & Seleksi</h4>
                <div class="text-muted small">
                    Perusahaan: <strong>{{ $profile->company_name }}</strong> | Tinjau profil dan CV pelamar, perbarui status tahapan seleksi, serta tetapkan penerimaan dan penawaran gaji.
                </div>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('company.jobs.index') }}" class="btn btn-outline-primary btn-sm">
                    Kelola Lowongan
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Ringkasan Status Pelamar -->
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
                'job_id' => $selectedJobId,
                'status' => $card['key'],
                'q' => $search !== '' ? $search : null,
            ], fn ($v) => $v !== null);
            $isActive = $statusFilter === $card['key'];
        @endphp
        <div class="col-6 col-md-3 col-lg">
            <a href="{{ route('company.applicants.index', $params) }}" class="text-decoration-none">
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

<!-- Filter Lowongan, Status & Pencarian -->
<div class="card mb-4">
    <div class="card-body py-3">
        <form action="{{ route('company.applicants.index') }}" method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="job_id" class="form-label small mb-1">Lowongan Kerja</label>
                <select id="job_id" name="job_id" class="form-select form-select-sm">
                    <option value="">Semua Lowongan Perusahaan</option>
                    @foreach ($companyJobs as $companyJob)
                        <option value="{{ $companyJob->id }}" @selected($selectedJobId === $companyJob->id)>
                            {{ $companyJob->title }} ({{ $companyJob->applications_count }} pelamar)
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label small mb-1">Status Seleksi</label>
                <select id="status" name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    @foreach ($statusLabels as $key => $label)
                        <option value="{{ $key }}" @selected($statusFilter === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="q" class="form-label small mb-1">Cari Pelamar</label>
                <input type="text"
                    id="q"
                    name="q"
                    value="{{ $search }}"
                    class="form-control form-control-sm"
                    placeholder="Nama atau email pelamar...">
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                <a href="{{ route('company.applicants.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Tabel Daftar Pelamar -->
<div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h6 class="mb-0">Daftar Pelamar Masuk</h6>
        <span class="badge bg-light text-dark border">Menampilkan {{ $applications->total() }} Pelamar</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Pelamar</th>
                        <th>Lowongan Dilamar</th>
                        <th>Tanggal Melamar</th>
                        <th>Ekspektasi & Penawaran Gaji</th>
                        <th>Status Seleksi</th>
                        <th class="text-end" style="min-width: 190px;">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($applications as $application)
                        @php
                            $applicant = $application->jobseeker;
                            $applicantUser = $applicant?->user;
                            $jobPosting = $application->jobPosting;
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
                                        Domisili: {{ trim(($applicant->city ?? '').', '.($applicant->province ?? ''), ', ') }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <a href="{{ route('company.jobs.applicants.index', $jobPosting->id) }}" class="fw-semibold text-decoration-none">
                                    {{ $jobPosting->title }}
                                </a>
                                <div class="text-muted">{{ $jobPosting->location }} | {{ $jobPosting->job_type }}</div>
                            </td>
                            <td class="text-nowrap">
                                {{ $application->applied_at ? $application->applied_at->format('d/m/Y H:i') : '-' }}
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
                                        Profil & Seleksi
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
                                Belum ada pelamar yang sesuai dengan kriteria pencarian saat ini.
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
