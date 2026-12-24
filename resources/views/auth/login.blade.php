<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk — SIkERJA</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/sikerja-theme.css') }}" rel="stylesheet">
    <style>
        :root {
            --sikerja-ink: #0f172a;
            --sikerja-muted: #526071;
            --sikerja-navy: #0f3d5e;
            --sikerja-navy-hover: #0a2d46;
            --sikerja-panel: #0d2438;
            --sikerja-border: #d8e0e8;
            --sikerja-surface: #f7f9fb;
        }

        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            color: var(--sikerja-ink);
            background-color: #ffffff;
            -webkit-font-smoothing: antialiased;
        }

        .auth-shell {
            min-height: 100vh;
        }

        .auth-form-pane {
            background-color: #ffffff;
        }

        .auth-form-container {
            width: 100%;
            max-width: 410px;
        }

        .brand-mark {
            display: inline-flex;
            align-items: baseline;
            gap: 0.55rem;
            text-decoration: none;
            color: var(--sikerja-ink);
            font-weight: 700;
            font-size: 1.15rem;
            letter-spacing: -0.025em;
        }

        .brand-mark-sub {
            font-size: 0.8125rem;
            font-weight: 500;
            color: var(--sikerja-muted);
            padding-left: 0.55rem;
            border-left: 1px solid var(--sikerja-border);
            letter-spacing: 0;
        }

        .auth-heading {
            font-size: 1.625rem;
            font-weight: 700;
            letter-spacing: -0.025em;
            color: var(--sikerja-ink);
        }

        .auth-subtitle {
            color: var(--sikerja-muted);
            font-size: 0.9375rem;
            line-height: 1.55;
        }

        .form-label {
            font-size: 0.875rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.4rem;
        }

        .form-control {
            border-color: var(--sikerja-border);
            border-radius: 8px;
            padding: 0.65rem 0.875rem;
            font-size: 0.9375rem;
            color: var(--sikerja-ink);
            background-color: #ffffff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .form-control:focus {
            border-color: var(--sikerja-navy);
            box-shadow: 0 0 0 3px rgba(15, 61, 94, 0.14);
        }

        .input-group .form-control {
            border-top-right-radius: 0;
            border-bottom-right-radius: 0;
        }

        .btn-toggle-password {
            border: 1px solid var(--sikerja-border);
            border-left: 0;
            border-radius: 0 8px 8px 0;
            background-color: #ffffff;
            color: var(--sikerja-muted);
            padding: 0 0.85rem;
        }

        .btn-toggle-password:hover,
        .btn-toggle-password:focus {
            background-color: var(--sikerja-surface);
            color: var(--sikerja-ink);
            border-color: var(--sikerja-border);
        }

        .btn-sikerja {
            background-color: var(--sikerja-navy);
            border-color: var(--sikerja-navy);
            color: #ffffff;
            font-weight: 600;
            font-size: 0.9375rem;
            padding: 0.7rem 1rem;
            border-radius: 8px;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }

        .btn-sikerja:hover,
        .btn-sikerja:focus {
            background-color: var(--sikerja-navy-hover);
            border-color: var(--sikerja-navy-hover);
            color: #ffffff;
        }

        .register-option {
            display: block;
            text-decoration: none;
            color: var(--sikerja-ink);
            border: 1px solid var(--sikerja-border);
            border-radius: 8px;
            padding: 0.75rem 0.9rem;
            background-color: #ffffff;
            transition: border-color 0.15s ease, background-color 0.15s ease;
        }

        .register-option:hover {
            border-color: var(--sikerja-navy);
            background-color: var(--sikerja-surface);
            color: var(--sikerja-ink);
        }

        .auth-context-pane {
            background-color: var(--sikerja-panel);
            background-image:
                linear-gradient(to right, rgba(255, 255, 255, 0.04) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(255, 255, 255, 0.04) 1px, transparent 1px);
            background-size: 36px 36px;
            color: #f8fafc;
            border-left: 1px solid rgba(15, 23, 42, 0.08);
        }

        .context-kicker {
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #93c5fd;
        }

        .context-title {
            font-size: 1.75rem;
            font-weight: 700;
            letter-spacing: -0.025em;
            line-height: 1.25;
        }

        .role-item {
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            padding-top: 1rem;
        }

        .role-icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background-color: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.12);
            color: #dbeafe;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .role-desc {
            color: #cbd5e1;
            font-size: 0.875rem;
            line-height: 1.5;
        }

        .top-back-link {
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--sikerja-muted);
            text-decoration: none;
        }

        .top-back-link:hover {
            color: var(--sikerja-navy);
        }
    </style>
</head>
<body>
    <div class="container-fluid px-0 auth-shell">
        <div class="row g-0 min-vh-100">
            {{-- Panel Kiri: Form Masuk Tunggal --}}
            <div class="col-12 col-lg-7 auth-form-pane d-flex flex-column justify-content-between p-4 p-sm-5">
                <header class="d-flex justify-content-between align-items-center">
                    <a href="{{ route('home') }}" class="brand-mark">
                        <span>SIkERJA</span>
                        <span class="brand-mark-sub d-none d-sm-inline">Ketenagakerjaan</span>
                    </a>
                    <a href="{{ route('jobs.index') }}" class="top-back-link">
                        Lihat Lowongan Kerja &rarr;
                    </a>
                </header>

                <main class="d-flex justify-content-center my-auto py-4 py-lg-5">
                    <div class="auth-form-container">
                        <div class="mb-4">
                            <h1 class="auth-heading mb-2">Masuk ke SIkERJA</h1>
                            <p class="auth-subtitle mb-0">
                                Gunakan satu akun untuk masuk ke portal Pencari Kerja, Perusahaan, maupun Admin Pemerintah.
                            </p>
                        </div>

                        @if (session('status'))
                            <div class="alert alert-success py-2 px-3 small border-0 mb-3" role="status">
                                {{ session('status') }}
                            </div>
                        @endif

                        @if (session('error'))
                            <div class="alert alert-danger py-2 px-3 small border-0 mb-3" role="alert">
                                {{ session('error') }}
                            </div>
                        @endif

                        <form action="{{ route('login.submit') }}" method="POST" novalidate>
                            @csrf

                            <div class="mb-3">
                                <label for="email" class="form-label">Alamat Email</label>
                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    value="{{ old('email') }}"
                                    class="form-control @error('email') is-invalid @enderror"
                                    placeholder="nama@domain.id"
                                    autocomplete="email"
                                    required
                                    autofocus
                                >
                                @error('email')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label">Kata Sandi</label>
                                <div class="input-group">
                                    <input
                                        type="password"
                                        id="password"
                                        name="password"
                                        class="form-control @error('password') is-invalid @enderror"
                                        placeholder="Masukkan kata sandi"
                                        autocomplete="current-password"
                                        required
                                    >
                                    <button
                                        type="button"
                                        class="btn btn-toggle-password"
                                        id="togglePassword"
                                        aria-label="Tampilkan atau sembunyikan kata sandi"
                                        aria-pressed="false"
                                    >
                                        <svg id="eyeIconShow" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                        <svg id="eyeIconHide" class="d-none" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/>
                                            <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/>
                                            <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/>
                                            <line x1="2" x2="22" y1="2" y2="22"/>
                                        </svg>
                                    </button>
                                </div>
                                @error('password')
                                    <div class="text-danger small mt-1">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <div class="form-check mb-0">
                                    <input
                                        type="checkbox"
                                        name="remember"
                                        id="remember"
                                        value="1"
                                        class="form-check-input"
                                        @checked(old('remember'))
                                    >
                                    <label for="remember" class="form-check-label small text-secondary">
                                        Ingat sesi saya
                                    </label>
                                </div>
                                <span class="small text-secondary">Akses otomatis sesuai peran</span>
                            </div>

                            <button type="submit" class="btn btn-sikerja w-100">
                                Masuk
                            </button>
                        </form>

                        <hr class="my-4 border-secondary-subtle">

                        <div>
                            <p class="small fw-semibold text-secondary mb-2">Belum memiliki akun?</p>
                            <div class="row g-2">
                                <div class="col-12 col-sm-6">
                                    <a href="{{ route('jobseeker.register') }}" class="register-option">
                                        <div class="fw-semibold small">Daftar Pencari Kerja</div>
                                        <div class="text-secondary" style="font-size: 0.78rem;">Verifikasi NIK &amp; buat CV</div>
                                    </a>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <a href="{{ route('company.register') }}" class="register-option">
                                        <div class="fw-semibold small">Daftar Perusahaan</div>
                                        <div class="text-secondary" style="font-size: 0.78rem;">Verifikasi NPWP &amp; rekrutmen</div>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </main>

                <footer class="small text-secondary d-flex flex-wrap justify-content-between gap-2">
                    <span>&copy; {{ date('Y') }} SIkERJA</span>
                    <span>Sistem Informasi Ketenagakerjaan Terpadu</span>
                </footer>
            </div>

            {{-- Panel Kanan: Konteks Portal Terpadu --}}
            <aside class="col-lg-5 d-none d-lg-flex flex-column justify-content-between auth-context-pane p-5">
                <div>
                    <div class="context-kicker mb-3">Portal Autentikasi Tunggal</div>
                    <h2 class="context-title mb-3">Satu pintu masuk untuk seluruh ekosistem ketenagakerjaan.</h2>
                    <p class="role-desc mb-0">
                        Sistem mengenali peran akun Anda secara otomatis setelah masuk dan mengarahkan langsung ke ruang kerja yang sesuai.
                    </p>
                </div>

                <div class="d-flex flex-column gap-3 my-4">
                    <div class="role-item d-flex gap-3 align-items-start">
                        <span class="role-icon" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/>
                                <circle cx="12" cy="7" r="4"/>
                            </svg>
                        </span>
                        <div>
                            <div class="fw-semibold small mb-1">Pencari Kerja</div>
                            <p class="role-desc mb-0">Kelola profil terverifikasi NIK, unduh CV otomatis, ikuti tes psikologi standar, dan pantau lamaran kerja.</p>
                        </div>
                    </div>

                    <div class="role-item d-flex gap-3 align-items-start">
                        <span class="role-icon" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/>
                                <path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/>
                                <path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/>
                                <path d="M10 6h4"/>
                                <path d="M10 10h4"/>
                                <path d="M10 14h4"/>
                                <path d="M10 18h4"/>
                            </svg>
                        </span>
                        <div>
                            <div class="fw-semibold small mb-1">Perusahaan</div>
                            <p class="role-desc mb-0">Ajukan lowongan kerja, seleksi kandidat beserta CV dan hasil tes psikologi, catat pekerja, dan laporkan gaji.</p>
                        </div>
                    </div>

                    <div class="role-item d-flex gap-3 align-items-start">
                        <span class="role-icon" aria-hidden="true">
                            <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/>
                                <path d="m9 12 2 2 4-4"/>
                            </svg>
                        </span>
                        <div>
                            <div class="fw-semibold small mb-1">Admin Pemerintah</div>
                            <p class="role-desc mb-0">Verifikasi legalitas perusahaan, awasi kepatuhan upah dan pengaduan, serta kelola standar tes psikologi nasional.</p>
                        </div>
                    </div>
                </div>

                <div class="pt-3 border-top border-white border-opacity-10 small" style="color: #94a3b8;">
                    Kementerian Ketenagakerjaan &middot; Akses Terproteksi &amp; Terenkripsi
                </div>
            </aside>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const toggleButton = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('password');
            const eyeShow = document.getElementById('eyeIconShow');
            const eyeHide = document.getElementById('eyeIconHide');

            if (toggleButton && passwordInput) {
                toggleButton.addEventListener('click', function () {
                    const isHidden = passwordInput.type === 'password';
                    passwordInput.type = isHidden ? 'text' : 'password';
                    toggleButton.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                    eyeShow.classList.toggle('d-none', isHidden);
                    eyeHide.classList.toggle('d-none', !isHidden);
                });
            }
        });
    </script>
</body>
</html>
