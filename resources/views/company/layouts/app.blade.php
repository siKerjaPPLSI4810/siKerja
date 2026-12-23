<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SIkERJA - Portal Perusahaan')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/sikerja-theme.css') }}" rel="stylesheet">
</head>
<body>
    <div class="sk-app-shell">
        {{-- Sidebar Navigasi Perusahaan --}}
        <aside class="sk-sidebar offcanvas-lg offcanvas-start no-print" tabindex="-1" id="skSidebar" aria-label="Sidebar perusahaan">
            <div class="sk-sidebar-header">
                <a class="sk-brand" href="{{ route('home') }}">
                    <span class="sk-brand-title">SIkERJA</span>
                    <span class="sk-brand-sub">Portal Perusahaan</span>
                </a>
                <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#skSidebar" aria-label="Tutup menu"></button>
            </div>

            <nav class="sk-sidebar-nav" aria-label="Navigasi perusahaan">
                @guest
                    <div class="mb-3 px-1">
                        <a class="btn btn-primary w-100 py-2" href="{{ route('login') }}">
                            Login / Masuk
                        </a>
                        <div class="text-muted text-center mt-1" style="font-size: 0.75rem;">
                            Pencari Kerja, Perusahaan &amp; Pemerintah
                        </div>
                    </div>
                @endguest

                <div class="sk-nav-group">
                    <div class="sk-nav-heading">Umum</div>
                    <a class="sk-side-link {{ request()->routeIs('jobs.*') ? 'is-active' : '' }}" href="{{ route('jobs.index') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="2" y="7" width="20" height="14" rx="2"/>
                            <path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>
                        </svg>
                        <span>Lowongan Kerja</span>
                    </a>
                </div>

                @auth
                    @if (auth()->user()->role === 'perusahaan')
                        <div class="sk-nav-group">
                            <div class="sk-nav-heading">Rekrutmen</div>
                            <a class="sk-side-link {{ request()->routeIs('company.profile.*') ? 'is-active' : '' }}" href="{{ route('company.profile.index') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/>
                                    <path d="M10 6h4"/>
                                    <path d="M10 10h4"/>
                                    <path d="M10 14h4"/>
                                </svg>
                                <span>Profil Perusahaan</span>
                            </a>
                            <a class="sk-side-link {{ request()->routeIs('company.jobs.index', 'company.jobs.edit') ? 'is-active' : '' }}" href="{{ route('company.jobs.index') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M8 6h13"/>
                                    <path d="M8 12h13"/>
                                    <path d="M8 18h13"/>
                                    <path d="M3 6h.01"/>
                                    <path d="M3 12h.01"/>
                                    <path d="M3 18h.01"/>
                                </svg>
                                <span>Kelola Lowongan</span>
                            </a>
                            <a class="sk-side-link {{ request()->routeIs('company.jobs.create') ? 'is-active' : '' }}" href="{{ route('company.jobs.create') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="12" cy="12" r="10"/>
                                    <line x1="12" y1="8" x2="12" y2="16"/>
                                    <line x1="8" y1="12" x2="16" y2="12"/>
                                </svg>
                                <span>Buat Lowongan</span>
                            </a>
                            <a class="sk-side-link {{ request()->routeIs('company.applicants.*', 'company.jobs.applicants.*') ? 'is-active' : '' }}" href="{{ route('company.applicants.index') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                    <circle cx="9" cy="7" r="4"/>
                                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                                    <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                                </svg>
                                <span>Pelamar &amp; Seleksi</span>
                            </a>
                        </div>

                        <div class="sk-nav-group">
                            <div class="sk-nav-heading">Ketenagakerjaan</div>
                            <a class="sk-side-link {{ request()->routeIs('company.workers.*') ? 'is-active' : '' }}" href="{{ route('company.workers.index') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                    <circle cx="12" cy="7" r="4"/>
                                </svg>
                                <span>Data Pekerja</span>
                            </a>
                            <a class="sk-side-link {{ request()->routeIs('company.salaries.*') ? 'is-active' : '' }}" href="{{ route('company.salaries.index') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="2" y="5" width="20" height="14" rx="2"/>
                                    <line x1="2" y1="10" x2="22" y2="10"/>
                                </svg>
                                <span>Lapor Gaji</span>
                            </a>
                        </div>
                    @endif
                @else
                    <div class="sk-nav-group">
                        <div class="sk-nav-heading">Pendaftaran</div>
                        <a class="sk-side-link {{ request()->routeIs('jobseeker.register') ? 'is-active' : '' }}" href="{{ route('jobseeker.register') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                <circle cx="8.5" cy="7" r="4"/>
                                <line x1="20" y1="8" x2="20" y2="14"/>
                                <line x1="23" y1="11" x2="17" y2="11"/>
                            </svg>
                            <span>Daftar Pencari Kerja</span>
                        </a>
                        <a class="sk-side-link {{ request()->routeIs('company.register') ? 'is-active' : '' }}" href="{{ route('company.register') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/>
                                <path d="M10 6h4"/>
                                <path d="M10 10h4"/>
                                <path d="M10 14h4"/>
                            </svg>
                            <span>Daftar Perusahaan</span>
                        </a>
                    </div>
                @endauth
            </nav>

            @auth
                <div class="sk-sidebar-footer">
                    <div class="sk-user-name text-truncate">{{ auth()->user()->companyProfile->company_name ?? auth()->user()->name }}</div>
                    <div class="sk-user-meta text-truncate mb-2">{{ auth()->user()->email }}</div>
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary w-100">Keluar</button>
                    </form>
                </div>
            @endauth
        </aside>

        {{-- Konten Utama --}}
        <div class="sk-main-col">
            <header class="sk-mobile-bar d-lg-none no-print">
                <a class="sk-brand" href="{{ route('home') }}">
                    <span class="sk-brand-title">SIkERJA</span>
                </a>
                <div class="d-flex align-items-center gap-2">
                    @guest
                        <a class="btn btn-sm btn-primary" href="{{ route('login') }}">Login</a>
                    @endguest
                    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="offcanvas" data-bs-target="#skSidebar" aria-controls="skSidebar">
                        Menu
                    </button>
                </div>
            </header>

            <main class="sk-main-content">
                @if (session('status'))
                    <div class="alert alert-success no-print" role="status">
                        {{ session('status') }}
                    </div>
                @endif

                @if (session('error'))
                    <div class="alert alert-danger no-print" role="alert">
                        {{ session('error') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger no-print" role="alert">
                        <div class="fw-semibold mb-1">Terdapat kesalahan validasi:</div>
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </main>

            <footer class="sk-footer py-3 px-4 mt-auto no-print">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>&copy; {{ date('Y') }} SIkERJA &middot; Sistem Informasi Ketenagakerjaan Terpadu</span>
                    <span>Portal Pemberi Kerja &amp; Pelaporan Ketenagakerjaan</span>
                </div>
            </footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>
</html>
