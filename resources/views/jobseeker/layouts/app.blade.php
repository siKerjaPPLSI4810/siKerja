<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SIkERJA - Portal Pencari Kerja')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/sikerja-theme.css') }}" rel="stylesheet">
</head>
<body>
    <div class="sk-app-shell">
        {{-- Sidebar Navigasi --}}
        <aside class="sk-sidebar offcanvas-lg offcanvas-start no-print" tabindex="-1" id="skSidebar" aria-label="Sidebar pencari kerja">
            <div class="sk-sidebar-header">
                <a class="sk-brand" href="{{ route('home') }}">
                    <span class="sk-brand-title">SIkERJA</span>
                    <span class="sk-brand-sub">Portal Pencari Kerja</span>
                </a>
                <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#skSidebar" aria-label="Tutup menu"></button>
            </div>

            <nav class="sk-sidebar-nav" aria-label="Navigasi pencari kerja">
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
                    <div class="sk-nav-heading">Eksplorasi</div>
                    <a class="sk-side-link {{ request()->routeIs('jobs.*') ? 'is-active' : '' }}" href="{{ route('jobs.index') }}">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="2" y="7" width="20" height="14" rx="2"/>
                            <path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>
                        </svg>
                        <span>Lowongan Kerja</span>
                    </a>
                </div>

                @auth
                    <div class="sk-nav-group">
                        <div class="sk-nav-heading">Lamaran &amp; Asesmen</div>
                        @can('access-job-applications')
                            <a class="sk-side-link {{ request()->routeIs('jobseeker.applications') ? 'is-active' : '' }}" href="{{ route('jobseeker.applications') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                    <polyline points="14 2 14 8 20 8"/>
                                    <line x1="8" y1="13" x2="16" y2="13"/>
                                    <line x1="8" y1="17" x2="13" y2="17"/>
                                </svg>
                                <span>Riwayat Lamaran</span>
                            </a>
                        @endcan
                        @can('access-psychological-test')
                            <a class="sk-side-link {{ request()->routeIs('jobseeker.psychological.test') ? 'is-active' : '' }}" href="{{ route('jobseeker.psychological.test') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M9 11l3 3L22 4"/>
                                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
                                </svg>
                                <span>Tes Psikologi</span>
                            </a>
                            <a class="sk-side-link {{ request()->routeIs('jobseeker.psychological.result') ? 'is-active' : '' }}" href="{{ route('jobseeker.psychological.result') }}">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <line x1="18" y1="20" x2="18" y2="10"/>
                                    <line x1="12" y1="20" x2="12" y2="4"/>
                                    <line x1="6" y1="20" x2="6" y2="14"/>
                                </svg>
                                <span>Hasil Tes Psikologi</span>
                            </a>
                        @endcan
                    </div>

                    <div class="sk-nav-group">
                        <div class="sk-nav-heading">Akun &amp; Dokumen</div>
                        <a class="sk-side-link {{ request()->routeIs('jobseeker.profile.*') ? 'is-active' : '' }}" href="{{ route('jobseeker.profile.index') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                            <span>Profil Pencari Kerja</span>
                        </a>
                        <a class="sk-side-link {{ request()->routeIs('jobseeker.cv.*') ? 'is-active' : '' }}" href="{{ route('jobseeker.cv.show') }}">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M4 4h16v16H4z"/>
                                <path d="M8 9h8"/>
                                <path d="M8 13h8"/>
                                <path d="M8 17h5"/>
                            </svg>
                            <span>CV Otomatis</span>
                        </a>
                    </div>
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
                    <div class="sk-user-name text-truncate">{{ auth()->user()->name }}</div>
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
                    <span>Layanan Pencari Kerja &amp; Pasar Kerja Nasional</span>
                </div>
            </footer>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>
</html>
