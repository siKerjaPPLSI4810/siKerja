@extends('government.layouts.app')

@section('title', 'Pemantauan Laporan Pembayaran Gaji - SIkERJA')

@section('content')
    <header class="mb-4">
        <h1 class="h3">Pemantauan Laporan Pembayaran Gaji</h1>
        <p class="text-muted mb-0">Pantau laporan pembayaran gaji yang disampaikan perusahaan per periode. Verifikasi pembayaran berada di luar cakupan halaman ini.</p>
    </header>

    <section class="card mb-4" aria-labelledby="salary-report-filters-heading">
        <div class="card-body">
            <h2 class="h5" id="salary-report-filters-heading">Filter laporan</h2>
            @if (($filters['population_scope'] ?? null) !== 'current_snapshot' || ! $policy->snapshotEnabled)
                <p class="text-muted small">Cakupan laporan aktual menampilkan status <strong>Laporan tercatat</strong>. Status laporan belum tercatat belum dapat dinilai pada cakupan ini.</p>
            @endif
            <form method="GET" action="{{ route('government.salary-report-monitoring.index') }}">
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-6">
                        <label for="salary-report-company" class="form-label">Nama perusahaan</label>
                        <input type="search" class="form-control @error('q') is-invalid @enderror" id="salary-report-company" name="q" maxlength="255" value="{{ $filters['q'] ?? '' }}" @error('q') aria-invalid="true" aria-describedby="salary-report-company-error" @enderror>
                        @error('q') <div class="invalid-feedback" id="salary-report-company-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="salary-report-month" class="form-label">Bulan</label>
                        <select class="form-select @error('period_month') is-invalid @enderror" id="salary-report-month" name="period_month" @error('period_month') aria-invalid="true" aria-describedby="salary-report-month-error" @enderror>
                            <option value="">Semua bulan</option>
                            @foreach (\App\Models\SalaryReport::MONTH_NAMES as $month => $label)
                                <option value="{{ $month }}" @selected(($filters['period_month'] ?? null) === $month)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('period_month') <div class="invalid-feedback" id="salary-report-month-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="salary-report-year" class="form-label">Tahun</label>
                        <select class="form-select @error('period_year') is-invalid @enderror" id="salary-report-year" name="period_year" @error('period_year') aria-invalid="true" aria-describedby="salary-report-year-error" @enderror>
                            <option value="">Semua tahun</option>
                            @foreach (range(2035, 2020) as $year)
                                <option value="{{ $year }}" @selected(($filters['period_year'] ?? null) === $year)>{{ $year }}</option>
                            @endforeach
                        </select>
                        @error('period_year') <div class="invalid-feedback" id="salary-report-year-error">{{ $message }}</div> @enderror
                    </div>
                    @if ($policy->snapshotEnabled)
                        @include('government.salary-report-monitoring.partials.scope-filters')
                    @endif
                    <div class="col-12 d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-primary">Terapkan filter</button>
                        <a href="{{ route('government.salary-report-monitoring.index') }}" class="btn btn-outline-secondary">Reset filter</a>
                    </div>
                </div>
            </form>
        </div>
    </section>

    @php($snapshot = $scope['snapshot_assessment_available'] ?? false)
    @if ($snapshot)
        <div class="alert alert-info" role="note">
            <p class="mb-1">Snapshot record kerja aktif yang tercatat per {{ $policy->asOf->format('d/m/Y') }} WIB.</p>
            <p class="mb-0">Penilaian terbatas pada record kerja aktif yang tercatat dalam sistem. Penanda laporan belum tercatat bukan bukti gagal bayar, keterlambatan, atau pelanggaran hukum.</p>
        </div>
    @elseif (isset($scope) && ! $scope['obligation_assessment_available'])
        <div class="alert alert-info" role="note">
            <p class="mb-1">Kelengkapan kewajiban pelaporan belum dapat dinilai karena cakupan pekerja yang diharapkan memiliki laporan belum tersedia.</p>
            <p class="mb-0">Daftar mencakup laporan yang dapat diatribusikan ke perusahaan. Laporan bermasalah dapat dikecualikan. Keterangan kualitas berlaku untuk kelompok pada halaman ini.</p>
        </div>
    @endif

    @if ($dataState === 'load_error')
        <div class="alert alert-danger" role="alert">
            <p>Data laporan gagal dimuat.</p>
            <a href="{{ $retryUrl }}" class="btn btn-outline-danger">Coba lagi</a>
        </div>
    @elseif ($groups !== null)
        <section class="card" aria-labelledby="salary-report-table-heading">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h2 class="h5 mb-0" id="salary-report-table-heading">Daftar laporan per perusahaan</h2>
                <span class="badge bg-light text-dark border">{{ $groups->total() }} kelompok</span>
            </div>
            <div class="table-responsive focus-ring" role="region" aria-labelledby="salary-report-table-heading" tabindex="0">
                <table class="table align-middle mb-0">
                    <caption class="visually-hidden">Ringkasan laporan pembayaran gaji berdasarkan perusahaan dan periode.</caption>
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Perusahaan</th>
                            <th scope="col">Periode</th>
                            <th scope="col">Status laporan</th>
                            <th scope="col" class="text-end">Jumlah laporan tercatat</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($groups as $group)
                            <tr>
                                <th scope="row" class="text-break">{{ $group['company_name'] }}</th>
                                <td>{{ $group['period_label'] }}</td>
                                <td>
                                    @include('government.salary-report-monitoring.partials.report-status', ['status' => $group['report_existence_status']])
                                    @if ($snapshot)
                                        <p class="small mt-2 mb-0">
                                            @if ($group['covered_worker_count'] === null)
                                                Kelengkapan snapshot belum dapat dinilai.
                                            @elseif ($group['expected_worker_count'] === 0)
                                                Tidak ada anggota dalam cakupan snapshot aktif.
                                            @else
                                                {{ $group['covered_worker_count'] }} dari {{ $group['expected_worker_count'] }} record kerja dalam snapshot tercakup.
                                                {{ $group['missing_worker_count'] }} record kerja belum tercakup.
                                            @endif
                                        </p>
                                    @endif
                                    @include('government.salary-report-monitoring.partials.data-quality', ['group' => $group])
                                </td>
                                <td class="text-end">{{ $group['recorded_report_count'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="p-3">
                                    @if ($dataState === 'page_out_of_range')
                                        Halaman yang diminta tidak tersedia.
                                        <a href="{{ $firstPageUrl }}" class="d-block mt-2">Kembali ke halaman pertama</a>
                                    @elseif ($dataState === 'no_results')
                                        @if ($snapshot)
                                            Tidak ada kelompok yang cocok dengan cakupan dan filter yang dipilih.
                                        @else
                                            Tidak ada laporan yang cocok dengan filter.
                                        @endif
                                    @else
                                        Belum ada laporan yang dapat diatribusikan dalam cakupan monitoring.
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($dataState === 'ready' && $groups->hasPages())
                <div class="card-footer">
                    {{ $groups->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </section>
    @endif
@endsection
