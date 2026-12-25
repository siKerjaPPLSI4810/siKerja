@extends('government.layouts.app')

@section('title', 'Laporan dan Evaluasi Kepatuhan Perusahaan - SIkERJA')

@section('content')
    {{-- PBI 3.5.2 - Laporan dan Evaluasi Kepatuhan Perusahaan --}}
    {{-- Sub-task 3.5.2.1: kerangka tampilan. Data, evaluasi, filter, dan ekspor diisi pada sub-task 3.5.2.2-3.5.2.5. --}}

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
        <div>
            <h1 class="h3 mb-1">Laporan dan Evaluasi Kepatuhan Perusahaan</h1>
            <p class="text-muted mb-0">Ringkasan data lowongan, laporan gaji, dan pengaduan per perusahaan untuk menentukan perusahaan yang perlu ditinjau.</p>
        </div>
            <a href="{{ route('government.compliance-report.export', request()->only(['month', 'year', 'province', 'result'])) }}" class="btn btn-outline-primary">Ekspor CSV</a>
    </div>

        {{-- Filter (sub-task 3.5.2.5) --}}
    @php
        $isCurrentPeriod = $period['month'] === now()->month && $period['year'] === now()->year;
        $hasActiveFilter = ! $isCurrentPeriod || filled($filters['province']) || filled($filters['result']);
    @endphp
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('government.compliance-report.index') }}" class="row g-3 align-items-end" aria-label="Filter laporan kepatuhan">
                <div class="col-md-2">
                    <label for="filter-month" class="form-label">Bulan</label>
                    <select id="filter-month" name="month" class="form-select @error('month') is-invalid @enderror">
                        @foreach ($monthOptions as $value => $label)
                            <option value="{{ $value }}" @selected($period['month'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('month')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-2">
                    <label for="filter-year" class="form-label">Tahun</label>
                    <select id="filter-year" name="year" class="form-select @error('year') is-invalid @enderror">
                        @foreach ($yearOptions as $year)
                            <option value="{{ $year }}" @selected($period['year'] === $year)>{{ $year }}</option>
                        @endforeach
                    </select>
                    @error('year')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-3">
                    <label for="filter-province" class="form-label">Provinsi</label>
                    <select id="filter-province" name="province" class="form-select @error('province') is-invalid @enderror">
                        <option value="">Semua provinsi</option>
                        @foreach ($provinceOptions as $province)
                            <option value="{{ $province }}" @selected($filters['province'] === $province)>{{ $province }}</option>
                        @endforeach
                    </select>
                    @error('province')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-3">
                    <label for="filter-evaluation" class="form-label">Hasil evaluasi</label>
                    <select id="filter-evaluation" name="result" class="form-select @error('result') is-invalid @enderror">
                        <option value="">Semua hasil</option>
                        @foreach ($resultOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['result'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('result')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Terapkan</button>
                    @if ($hasActiveFilter)
                        <a href="{{ route('government.compliance-report.index') }}" class="btn btn-outline-secondary">Reset</a>
                    @endif
                </div>
            </form>
            <p class="text-muted small mb-0 mt-3">
                Filter hasil evaluasi hanya menyaring tabel. Kartu ringkasan tetap menghitung semua hasil pada periode dan provinsi yang dipilih.
            </p>
        </div>
    </div>

        {{-- Ringkasan evaluasi (sub-task 3.5.2.4) --}}
    @php
        $summaryCards = [
            ['key' => 'total', 'label' => 'Perusahaan dievaluasi', 'color' => 'var(--sk-ink)'],
            ['key' => 'no_findings', 'label' => 'Tanpa temuan', 'color' => 'var(--sk-success)'],
            ['key' => 'needs_review', 'label' => 'Perlu ditinjau', 'color' => 'var(--sk-warning)'],
            ['key' => 'priority_review', 'label' => 'Prioritas tinjauan', 'color' => 'var(--sk-danger)'],
        ];
    @endphp
    <p class="text-muted mb-2">Periode laporan: <strong class="text-body">{{ $period['label'] }}</strong></p>
    <div class="row g-3 mb-4">
        @foreach ($summaryCards as $card)
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100" data-summary="{{ $card['key'] }}">
                    <div class="card-body">
                        <p class="text-muted small mb-1">{{ $card['label'] }}</p>
                        <p class="h3 mb-0" style="color: {{ $card['color'] }}" data-summary-value>{{ number_format($summary[$card['key']], 0, ',', '.') }}</p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

        {{-- Tabel laporan per perusahaan (sub-task 3.5.2.4) --}}
    @php
        $verificationLabels = ['verified' => 'Terverifikasi', 'pending' => 'Menunggu', 'rejected' => 'Ditolak'];
        $resultBadges = ['no_findings' => 'bg-success', 'needs_review' => 'bg-warning text-dark', 'priority_review' => 'bg-danger'];
        $findingLabels = collect($rules['findings'])->pluck('label', 'key');
    @endphp
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">Laporan per perusahaan</div>
        <p class="small text-muted px-3 pt-2 mb-0 d-md-none">Geser tabel ke samping untuk melihat semua kolom.</p>
        <div class="table-responsive" role="region" aria-label="Tabel laporan per perusahaan" tabindex="0">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Perusahaan</th>
                        <th scope="col">Verifikasi</th>
                        <th scope="col" class="text-end">Lowongan aktif</th>
                        <th scope="col" class="text-end">Laporan gaji</th>
                        <th scope="col" class="text-end">Konfirmasi tidak sesuai</th>
                        <th scope="col" class="text-end">Pengaduan belum selesai</th>
                        <th scope="col">Hasil evaluasi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($companies as $company)
                        <tr data-company="{{ $company['company_id'] }}">
                            <th scope="row" class="fw-normal">
                                <div class="fw-semibold">{{ $company['company_name'] }}</div>
                                <div class="text-muted small">{{ $company['province'] ?: 'Provinsi tidak diketahui' }}</div>
                            </th>
                            <td>{{ $verificationLabels[$company['verification_status']] ?? 'Tidak diketahui' }}</td>
                            <td class="text-end">
                                {{ number_format($company['active_jobs'], 0, ',', '.') }}
                                @if ($company['rejected_jobs'] > 0)
                                    <div class="text-muted small">{{ $company['rejected_jobs'] }} ditolak</div>
                                @endif
                            </td>
                            <td class="text-end">
                                {{ $company['active_workers'] - $company['unreported_workers'] }}/{{ $company['active_workers'] }} pekerja
                                <div class="text-muted small">{{ $company['salary_reports'] }} laporan</div>
                            </td>
                            <td class="text-end">{{ number_format($company['disputed_reports'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($company['open_complaints'], 0, ',', '.') }}</td>
                            <td>
                                <span class="badge {{ $resultBadges[$company['evaluation']['result']] }}" data-evaluation-result="{{ $company['evaluation']['result'] }}">
                                    {{ $company['evaluation']['result_label'] }}
                                </span>
                                @if ($company['evaluation']['findings'] !== [])
                                    <ul class="small text-muted mb-0 mt-1 ps-3">
                                        @foreach ($company['evaluation']['findings'] as $finding)
                                            <li>{{ $findingLabels[$finding] ?? $finding }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">Tidak ada perusahaan yang sesuai dengan filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

        {{-- Keterangan aturan evaluasi (sub-task 3.5.2.2); aturan berasal dari ComplianceEvaluationService --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Cara membaca hasil evaluasi</div>
        <div class="card-body small">
            <p class="text-muted mb-2">Setiap perusahaan dievaluasi per bulan dan tahun. Satu temuan dihitung untuk setiap kondisi berikut:</p>
            <ol class="mb-3">
                @foreach ($rules['findings'] as $finding)
                    <li><strong>{{ $finding['label'] }}</strong>: {{ $finding['rule'] }}</li>
                @endforeach
            </ol>
            <p class="text-muted mb-2">Hasil evaluasi ditentukan dari jumlah temuan:</p>
            <ul class="list-unstyled mb-3">
                @foreach ($rules['results'] as $result)
                    <li class="mb-1">
                        <span class="badge {{ $resultBadges[$result['key']] }}">{{ $result['label'] }}</span>
                        {{ $result['rule'] }}
                    </li>
                @endforeach
            </ul>
            <p class="text-muted mb-0">
                Hasil evaluasi adalah penanda untuk ditinjau, bukan vonis pelanggaran.
                Data lowongan ditampilkan sebagai informasi dan tidak dihitung sebagai temuan.
            </p>
        </div>
    </div>
@endsection