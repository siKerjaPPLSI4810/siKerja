<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Pemeriksaan Perusahaan - SIkERJA')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <a href="#main-content" class="visually-hidden-focusable btn btn-light">Lewati ke konten utama</a>
    <nav class="navbar navbar-dark bg-primary mb-4" aria-label="Navigasi pemerintah">
        <div class="container gap-2">
            @if (Route::has('government.company-inspections.index'))
                <a class="navbar-brand fw-bold" href="{{ route('government.company-inspections.index') }}">SIkERJA</a>
            @else
                <span class="navbar-brand fw-bold">SIkERJA</span>
            @endif
            @php
                $navTitle = match (true) {
                    request()->routeIs('government.supervision-dashboard.*') => 'Dashboard Pengawasan',
                    request()->routeIs('government.compliance-report.*') => 'Laporan Kepatuhan',
                    request()->routeIs('government.workforce-statistics.*') => 'Statistik Pencari Kerja',
                    request()->routeIs('government.workforce-matching.*') => 'Pencocokan Tenaga Kerja',
                    request()->routeIs('government.psychological-tests.*') => 'Tes Psikologi Standar',
                    request()->routeIs('government.job-monitoring.*') => 'Monitoring Lowongan',
                    request()->routeIs('government.salary-report-monitoring.*') => 'Monitoring Laporan Gaji',
                    request()->routeIs('government.salary-compliance-monitoring.*') => 'Kesesuaian Gaji',
                    request()->routeIs('government.worker-complaints.index', 'government.worker-complaints.show') => 'Pengaduan Pekerja',
                    request()->routeIs('government.job-inspections.*') => 'Pemeriksaan Lowongan',
                    default => 'Pemeriksaan Perusahaan',
                };
            @endphp
            <span class="text-white me-auto">{{ $navTitle }}</span>
            @can('access-government')
                @if (Route::has('government.supervision-dashboard.index'))
                    <a class="btn btn-sm {{ request()->routeIs('government.supervision-dashboard.*') ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }}" href="{{ route('government.supervision-dashboard.index') }}" @if (request()->routeIs('government.supervision-dashboard.*')) aria-current="page" @endif>Dashboard Pengawasan</a>
                @endif
                @if (Route::has('government.compliance-report.index'))
                    <a class="btn btn-sm {{ request()->routeIs('government.compliance-report.*') ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }}" href="{{ route('government.compliance-report.index') }}" @if (request()->routeIs('government.compliance-report.*')) aria-current="page" @endif>Laporan Kepatuhan</a>
                @endif
                @if (Route::has('government.workforce-statistics.index'))
                    <a class="btn btn-sm {{ request()->routeIs('government.workforce-statistics.*') ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }}" href="{{ route('government.workforce-statistics.index') }}" @if (request()->routeIs('government.workforce-statistics.*')) aria-current="page" @endif>Statistik Pencari Kerja</a>
                @endif
                @if (Route::has('government.workforce-matching.index'))
                    <a class="btn btn-sm {{ request()->routeIs('government.workforce-matching.*') ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }}" href="{{ route('government.workforce-matching.index') }}" @if (request()->routeIs('government.workforce-matching.*')) aria-current="page" @endif>Pencocokan Industri</a>
                @endif
                @if (Route::has('government.psychological-tests.index'))
                    <a class="btn btn-sm {{ request()->routeIs('government.psychological-tests.*') ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }}" href="{{ route('government.psychological-tests.index') }}" @if (request()->routeIs('government.psychological-tests.*')) aria-current="page" @endif>Tes Psikologi</a>
                @endif
                @if (Route::has('government.job-inspections.index'))
                    <a class="btn btn-sm btn-outline-light" href="{{ route('government.job-inspections.index') }}" @if (request()->routeIs('government.job-inspections.*')) aria-current="page" @endif>Pemeriksaan lowongan</a>
                @endif
                @if (Route::has('government.job-monitoring.index'))
                    <a class="btn btn-sm btn-outline-light" href="{{ route('government.job-monitoring.index') }}" @if (request()->routeIs('government.job-monitoring.*')) aria-current="page" @endif>Monitoring Lowongan</a>
                @endif
                @if (Route::has('government.salary-report-monitoring.index'))
                    <a class="btn btn-sm {{ request()->routeIs('government.salary-report-monitoring.*') ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }}" href="{{ route('government.salary-report-monitoring.index') }}" @if (request()->routeIs('government.salary-report-monitoring.*')) aria-current="page" @endif>Monitoring Laporan Gaji</a>
                @endif
                @if (Route::has('government.salary-compliance-monitoring.index'))
                    <a class="btn btn-sm {{ request()->routeIs('government.salary-compliance-monitoring.*') ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }}" href="{{ route('government.salary-compliance-monitoring.index') }}" @if (request()->routeIs('government.salary-compliance-monitoring.*')) aria-current="page" @endif>Kesesuaian Gaji</a>
                @endif
                @if (Route::has('government.worker-complaints.index') && ($showComplaintListLink ?? true))
                    <a class="btn btn-sm {{ request()->routeIs('government.worker-complaints.index', 'government.worker-complaints.show') ? 'btn-light text-primary fw-semibold' : 'btn-outline-light' }}" href="{{ route('government.worker-complaints.index') }}" @if (request()->routeIs('government.worker-complaints.index')) aria-current="page" @endif>Pengaduan Pekerja</a>
                @endif
                @if (Route::has('government.company-verification-statuses.index'))
                    <a class="btn btn-sm btn-outline-light" href="{{ route('government.company-verification-statuses.index') }}" @if (request()->routeIs('government.company-verification-statuses.index', 'government.company-verification-statuses.show')) aria-current="page" @endif>Monitoring verifikasi</a>
                @endif
                <span class="text-white small">{{ auth()->user()->name }} · Admin Pemerintah</span>
                @if (Route::has('jobseeker.logout'))
                    <form method="POST" action="{{ route('jobseeker.logout') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-light">Keluar</button>
                    </form>
                @endif
            @endcan
        </div>
    </nav>
    <main id="main-content" class="container pb-5">
        {{-- Pesan sukses hanya berasal dari backend setelah penyimpanan berhasil. --}}
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert" tabindex="-1" id="validation-summary">
                <p class="fw-semibold mb-1">Periksa isian berikut:</p>
                <ul class="mb-0">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
    <script>
        const errorSummary = document.getElementById('validation-summary') || document.getElementById('conflict-message');
        if (errorSummary) errorSummary.focus();
    </script>
</body>
</html>
