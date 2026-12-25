@extends('government.layouts.app')

@section('title', 'Dashboard Pengawasan Ketenagakerjaan - SIkERJA')

@section('content')
    {{-- PBI 3.5.1 - Dashboard Pengawasan Ketenagakerjaan --}}
    {{-- Sub-task 3.5.1.1: kerangka tampilan. Angka, grafik, dan filter diisi pada sub-task 3.5.1.2-3.5.1.5. --}}

    <div class="mb-4">
        <h1 class="h3 mb-1">Dashboard Pengawasan Ketenagakerjaan</h1>
        <p class="text-muted mb-0">Ringkasan data pencari kerja, lowongan, perusahaan, dan pengaduan untuk mendukung pengambilan keputusan.</p>
    </div>

    {{-- Filter (sub-task 3.5.1.5) --}}
    @php
        $hasActiveFilter = $filters['period'] !== 'all' || filled($filters['province']) || filled($filters['category']);
    @endphp
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('government.supervision-dashboard.index') }}" class="row g-3 align-items-end" aria-label="Filter dashboard">
                <div class="col-md-3">
                    <label for="filter-period" class="form-label">Periode</label>
                    <select id="filter-period" name="period" class="form-select @error('period') is-invalid @enderror">
                        @foreach ($periodOptions as $value => $label)
                            <option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('period')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-3">
                    <label for="filter-province" class="form-label">Provinsi</label>
                    <select id="filter-province" name="province" class="form-select @error('province') is-invalid @enderror">
                        <option value="">Semua provinsi</option>
                        @foreach ($filterOptions['provinces'] as $province)
                            <option value="{{ $province }}" @selected($filters['province'] === $province)>{{ $province }}</option>
                        @endforeach
                    </select>
                    @error('province')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-3">
                    <label for="filter-category" class="form-label">Kategori lowongan</label>
                    <select id="filter-category" name="category" class="form-select @error('category') is-invalid @enderror">
                        <option value="">Semua kategori</option>
                        @foreach ($filterOptions['categories'] as $category)
                            <option value="{{ $category }}" @selected($filters['category'] === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                    @error('category')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Terapkan filter</button>
                    @if ($hasActiveFilter)
                        <a href="{{ route('government.supervision-dashboard.index') }}" class="btn btn-outline-secondary">Reset</a>
                    @endif
                </div>
            </form>
            <p class="text-muted small mb-0 mt-3">
                Periode dihitung dari tanggal data dibuat. Kategori hanya berlaku untuk data lowongan dan lamaran.
                Grafik tren selalu menampilkan 6 bulan terakhir.
            </p>
        </div>
    </div>

    {{-- Kartu indikator utama (sub-task 3.5.1.2); definisi ada di SupervisionDashboardService --}}
    <div class="row g-3 mb-4">
        @foreach ($indicators as $key => $indicator)
            <div class="col-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100" data-indicator="{{ $key }}">
                    <div class="card-body">
                        <p class="text-muted small mb-1">{{ $indicator['label'] }}</p>
                        <p class="h3 mb-1" data-indicator-value>{{ number_format($indicator['value'], 0, ',', '.') }}</p>
                        <p class="text-muted small mb-0">
                            {{ number_format($indicator['note_value'], 0, ',', '.') }} {{ $indicator['note_label'] }}
                        </p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Grafik (sub-task 3.5.1.4) --}}
    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Tren lowongan dan lamaran per bulan</div>
                <div class="card-body">
                    <div style="position: relative; height: 260px;">
                        <canvas id="monthly-trend-chart" role="img" aria-label="Grafik tren jumlah lowongan yang diajukan dan lamaran yang dikirim per bulan"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Status verifikasi perusahaan</div>
                <div class="card-body">
                    @if (array_sum($companyVerification) > 0)
                        <div style="position: relative; height: 260px;">
                            <canvas id="company-verification-chart" role="img" aria-label="Grafik jumlah perusahaan menurut status verifikasi"></canvas>
                        </div>
                        <dl class="row text-center small mt-3 mb-0">
                            <div class="col-4" data-verification="pending">
                                <dt class="fw-normal text-muted">Menunggu</dt>
                                <dd class="h5 mb-0">{{ number_format($companyVerification['pending'], 0, ',', '.') }}</dd>
                            </div>
                            <div class="col-4" data-verification="verified">
                                <dt class="fw-normal text-muted">Terverifikasi</dt>
                                <dd class="h5 mb-0">{{ number_format($companyVerification['verified'], 0, ',', '.') }}</dd>
                            </div>
                            <div class="col-4" data-verification="rejected">
                                <dt class="fw-normal text-muted">Ditolak</dt>
                                <dd class="h5 mb-0">{{ number_format($companyVerification['rejected'], 0, ',', '.') }}</dd>
                            </div>
                        </dl>
                    @else
                        <div class="d-flex align-items-center justify-content-center text-muted" style="min-height: 260px;">
                            Belum ada perusahaan terdaftar.
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Tabel ringkasan per provinsi (sub-task 3.5.1.4) --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Ringkasan per provinsi</div>
        <p class="small text-muted px-3 pt-2 mb-0 d-md-none">Geser tabel ke samping untuk melihat semua kolom.</p>
        <div class="table-responsive" role="region" aria-label="Tabel ringkasan per provinsi" tabindex="0">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Provinsi</th>
                        <th scope="col" class="text-end">Pencari kerja</th>
                        <th scope="col" class="text-end">Lowongan aktif</th>
                        <th scope="col" class="text-end">Perusahaan terverifikasi</th>
                        <th scope="col" class="text-end">Pengaduan belum selesai</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($provinces as $row)
                        <tr>
                            <th scope="row" class="fw-normal">{{ $row['province'] }}</th>
                            <td class="text-end">{{ number_format($row['jobseekers'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($row['active_jobs'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($row['verified_companies'], 0, ',', '.') }}</td>
                            <td class="text-end">{{ number_format($row['open_complaints'], 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Data belum tersedia.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Chart === 'undefined') {
                return;
            }

            // Warna grafik mengikuti variabel tema di public/css/sikerja-theme.css
            const themeStyle = getComputedStyle(document.documentElement);
            const themeColor = (name, fallback) => themeStyle.getPropertyValue(name).trim() || fallback;
            const navy = themeColor('--sk-navy', '#0f3d5e');
            const success = themeColor('--sk-success', '#146c43');
            const warning = themeColor('--sk-warning', '#9a5b13');
            const danger = themeColor('--sk-danger', '#b42318');
            const monthlyTrend = @json($monthlyTrend);
            const trendCanvas = document.getElementById('monthly-trend-chart');

            if (trendCanvas) {
                new Chart(trendCanvas, {
                    type: 'line',
                    data: {
                        labels: monthlyTrend.labels,
                        datasets: [
                            {
                                label: 'Lowongan diajukan',
                                data: monthlyTrend.job_postings,
                                borderColor: navy,
                                backgroundColor: navy + '26',
                                cubicInterpolationMode: 'monotone',
                                fill: true,
                            },
                            {
                                label: 'Lamaran dikirim',
                                data: monthlyTrend.job_applications,
                                borderColor: success,
                                backgroundColor: success + '26',
                                cubicInterpolationMode: 'monotone',
                                fill: true,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
                    },
                });
            }

            const companyVerification = @json($companyVerification);
            const verificationCanvas = document.getElementById('company-verification-chart');

            if (verificationCanvas) {
                new Chart(verificationCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: ['Menunggu pemeriksaan', 'Terverifikasi', 'Ditolak'],
                        datasets: [{
                            data: [companyVerification.pending, companyVerification.verified, companyVerification.rejected],
                            backgroundColor: [warning, success, danger],
                    }],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { position: 'bottom' } },
                    },
                });
            }
        });
    </script>
@endpush