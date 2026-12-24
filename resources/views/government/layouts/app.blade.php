<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Pemeriksaan Perusahaan - SIkERJA')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/sikerja-theme.css') }}" rel="stylesheet">
</head>
<body>
    <a href="#main-content" class="visually-hidden-focusable btn btn-light">Lewati ke konten utama</a>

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

    <div class="sk-app-shell">
        {{-- Sidebar Navigasi Pemerintah --}}
        <aside class="sk-sidebar offcanvas-lg offcanvas-start no-print" tabindex="-1" id="skSidebar">
            <div class="sk-sidebar-header">
                @if (Route::has('government.company-inspections.index'))
                    <a class="sk-brand" href="{{ route('government.company-inspections.index') }}">
                        <span class="sk-brand-title">SIkERJA</span>
                        <span class="sk-brand-sub">{{ $navTitle }}</span>
                    </a>
                @else
                    <span class="sk-brand">
                        <span class="sk-brand-title">SIkERJA</span>
                        <span class="sk-brand-sub">{{ $navTitle }}</span>
                    </span>
                @endif
                <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#skSidebar" aria-label="Tutup menu"></button>
            </div>

            <nav class="sk-sidebar-nav" aria-label="Navigasi pemerintah">
                @can('access-government')
                    <div class="sk-nav-group">
                        <div class="sk-nav-heading">Pengawasan &amp; Laporan</div>
                        @if (Route::has('government.supervision-dashboard.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.supervision-dashboard.*') ? 'is-active' : '' }}" href="{{ route('government.supervision-dashboard.index') }}" @if (request()->routeIs('government.supervision-dashboard.*')) aria-current="page" @endif>Dashboard Pengawasan</a>
                        @endif
                        @if (Route::has('government.compliance-report.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.compliance-report.*') ? 'is-active' : '' }}" href="{{ route('government.compliance-report.index') }}" @if (request()->routeIs('government.compliance-report.*')) aria-current="page" @endif>Laporan Kepatuhan</a>
                        @endif
                    </div>

                    <div class="sk-nav-group">
                        <div class="sk-nav-heading">Pemetaan &amp; Asesmen</div>
                        @if (Route::has('government.workforce-statistics.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.workforce-statistics.*') ? 'is-active' : '' }}" href="{{ route('government.workforce-statistics.index') }}" @if (request()->routeIs('government.workforce-statistics.*')) aria-current="page" @endif>Statistik Pencari Kerja</a>
                        @endif
                        @if (Route::has('government.workforce-matching.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.workforce-matching.*') ? 'is-active' : '' }}" href="{{ route('government.workforce-matching.index') }}" @if (request()->routeIs('government.workforce-matching.*')) aria-current="page" @endif>Pencocokan Industri</a>
                        @endif
                        @if (Route::has('government.psychological-tests.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.psychological-tests.*') ? 'is-active' : '' }}" href="{{ route('government.psychological-tests.index') }}" @if (request()->routeIs('government.psychological-tests.*')) aria-current="page" @endif>Tes Psikologi</a>
                        @endif
                    </div>

                    <div class="sk-nav-group">
                        <div class="sk-nav-heading">Verifikasi &amp; Lowongan</div>
                        @if (Route::has('government.company-inspections.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.company-inspections.*') ? 'is-active' : '' }}" href="{{ route('government.company-inspections.index') }}" @if (request()->routeIs('government.company-inspections.*')) aria-current="page" @endif>Pemeriksaan Perusahaan</a>
                        @endif
                        @if (Route::has('government.company-verification-statuses.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.company-verification-statuses.index', 'government.company-verification-statuses.show') ? 'is-active' : '' }}" href="{{ route('government.company-verification-statuses.index') }}" @if (request()->routeIs('government.company-verification-statuses.index', 'government.company-verification-statuses.show')) aria-current="page" @endif>Monitoring verifikasi</a>
                        @endif
                        @if (Route::has('government.job-inspections.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.job-inspections.*') ? 'is-active' : '' }}" href="{{ route('government.job-inspections.index') }}" @if (request()->routeIs('government.job-inspections.*')) aria-current="page" @endif>Pemeriksaan lowongan</a>
                        @endif
                        @if (Route::has('government.job-monitoring.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.job-monitoring.*') ? 'is-active' : '' }}" href="{{ route('government.job-monitoring.index') }}" @if (request()->routeIs('government.job-monitoring.*')) aria-current="page" @endif>Monitoring Lowongan</a>
                        @endif
                    </div>

                    <div class="sk-nav-group">
                        <div class="sk-nav-heading">Upah &amp; Pengaduan</div>
                        @if (Route::has('government.salary-report-monitoring.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.salary-report-monitoring.*') ? 'is-active' : '' }}" href="{{ route('government.salary-report-monitoring.index') }}" @if (request()->routeIs('government.salary-report-monitoring.*')) aria-current="page" @endif>Monitoring Laporan Gaji</a>
                        @endif
                        @if (Route::has('government.salary-compliance-monitoring.index'))
                            <a class="sk-side-link {{ request()->routeIs('government.salary-compliance-monitoring.*') ? 'is-active' : '' }}" href="{{ route('government.salary-compliance-monitoring.index') }}" @if (request()->routeIs('government.salary-compliance-monitoring.*')) aria-current="page" @endif>Kesesuaian Gaji</a>
                        @endif
                        @if (Route::has('government.worker-complaints.index') && ($showComplaintListLink ?? true))
                            <a class="sk-side-link {{ request()->routeIs('government.worker-complaints.index', 'government.worker-complaints.show') ? 'is-active' : '' }}" href="{{ route('government.worker-complaints.index') }}" @if (request()->routeIs('government.worker-complaints.index')) aria-current="page" @endif>Pengaduan Pekerja</a>
                        @endif
                    </div>
                @endcan
            </nav>

            @can('access-government')
                <div class="sk-sidebar-footer">
                    <div class="sk-user-name text-truncate">{{ auth()->user()->name }}</div>
                    <div class="sk-user-meta mb-2">Admin Pemerintah</div>
                    @if (Route::has('logout'))
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-secondary w-100">Keluar</button>
                        </form>
                    @endif
                </div>
            @endcan
        </aside>

        {{-- Konten Utama --}}
        <div class="sk-main-col">
            <header class="sk-mobile-bar d-lg-none no-print">
                <span class="sk-brand">
                    <span class="sk-brand-title">SIkERJA</span>
                </span>
                <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="offcanvas" data-bs-target="#skSidebar" aria-controls="skSidebar">
                    Menu
                </button>
            </header>

            <main id="main-content" class="sk-main-content">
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

            <footer class="sk-footer py-3 px-4 mt-auto no-print">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>&copy; {{ date('Y') }} SIkERJA &middot; Portal Pengawasan &amp; Pemetaan Ketenagakerjaan</span>
                    <span>Kementerian Ketenagakerjaan</span>
                </div>
            </footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
    <script>
        const errorSummary = document.getElementById('validation-summary') || document.getElementById('conflict-message');
        if (errorSummary) errorSummary.focus();
    </script>
</body>
</html>
