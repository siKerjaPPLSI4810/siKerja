@extends('government.layouts.app')

@section('title', 'Kelola Tes Psikologi Standar Pemerintah - SIkERJA')

@section('content')
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h1 class="h4 mb-1">Pengelolaan Tes Psikologi Standar Pemerintah</h1>
                <p class="text-muted mb-0">Kelola paket tes, butir soal, bobot pilihan, dan versi aturan penilaian yang terhubung langsung ke sesi tes pencari kerja.</p>
            </div>
            <div>
                <a href="{{ route('government.psychological-tests.create') }}" class="btn btn-primary">+ Buat Paket Tes Baru</a>
            </div>
        </div>
    </div>

    {{-- Status Koneksi ke PBI 1.3.1 --}}
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h2 class="h6 mb-1">Paket Tes Aktif di Portal Pencari Kerja</h2>
                    @if ($servedPackage !== null)
                        @php
                            $servedReadiness = $readinessMap[$servedPackage->id] ?? null;
                        @endphp
                        <p class="mb-0 small">
                            Paket aktif yang disajikan: <strong>{{ $servedPackage->title }}</strong>
                            (Durasi: {{ $servedPackage->duration_minutes }} menit · Versi Penilaian:
                            <code>{{ $servedPackage->scoring_version ?? 'Belum ditetapkan' }}</code>)
                        </p>
                        @if ($servedReadiness && ! $servedReadiness['ready_for_pbi_131'])
                            <div class="alert alert-warning py-2 px-3 mt-2 mb-0 small">
                                <strong>Perhatian:</strong> {{ $servedReadiness['status_message'] }} Peserta belum dapat memulai tes sampai konfigurasi paket dilengkapi.
                            </div>
                        @endif
                        @if (($activeCount ?? 0) > 1)
                            <div class="alert alert-info py-2 px-3 mt-2 mb-0 small">
                                Terdapat <strong>{{ $activeCount }} paket aktif</strong> sekaligus. Portal pencari kerja hanya menyajikan satu paket aktif utama (ID terkecil: <strong>{{ $servedPackage->title }}</strong>). Gunakan tombol <strong>Jadikan Utama</strong> pada paket lain jika ingin mengganti paket yang disajikan.
                            </div>
                        @endif
                    @else
                        <p class="text-muted mb-0 small">Belum ada paket tes psikologi yang aktif. Aktifkan satu paket yang sudah memiliki soal dan aturan penilaian agar pencari kerja dapat mulai mengikuti tes.</p>
                    @endif
                </div>
                @if ($servedPackage !== null)
                    @php
                            $servedReadiness = $readinessMap[$servedPackage->id] ?? null;
                        @endphp
                    <div class="d-flex align-items-center gap-2">
                        @if ($servedReadiness && $servedReadiness['ready_for_pbi_131'])
                            <span class="badge bg-success px-3 py-2">Siap Digunakan</span>
                        @else
                            <span class="badge bg-warning text-dark px-3 py-2">Perlu Dilengkapi</span>
                        @endif
                        <a href="{{ route('government.psychological-tests.show', ['psychologicalTest' => $servedPackage->id]) }}" class="btn btn-sm btn-outline-primary">Kelola Paket Aktif</a>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Daftar Paket Tes Psikologi --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h2 class="h6 mb-0">Daftar Paket Tes Psikologi</h2>
            <span class="badge bg-light text-dark border">{{ $tests->count() }} paket</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Paket Tes</th>
                        <th>Durasi</th>
                        <th>Aturan Penilaian</th>
                        <th class="text-center">Jumlah Soal</th>
                        <th class="text-center">Sesi / Hasil</th>
                        <th>Status &amp; Kesiapan</th>
                        <th class="text-end">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tests as $test)
                        @php
                            $readiness = $readinessMap[$test->id];
                            $isPrimary = $servedPackage !== null && $servedPackage->id === $test->id;
                        @endphp
                        <tr>
                            <td>
                                <div class="fw-semibold">
                                    <a href="{{ route('government.psychological-tests.show', ['psychologicalTest' => $test->id]) }}" class="text-decoration-none">
                                        {{ $test->title }}
                                    </a>
                                </div>
                                @if ($test->description)
                                    <div class="text-muted">{{ \Illuminate\Support\Str::limit($test->description, 90) }}</div>
                                @endif
                                @if ($isPrimary)
                                    <span class="badge bg-primary mt-1">Paket Aktif Utama</span>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <div>{{ $test->duration_minutes }} menit</div>
                                <div class="text-muted">
                                    {{ $test->max_attempts ? 'Maks '.$test->max_attempts.'x' : 'Bebas' }}
                                    @if ($test->cooldown_days)
                                        &middot; jeda {{ $test->cooldown_days }} hr
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if ($test->scoring_version === \App\Services\PsychologicalTestConfigurableScoring::VERSION)
                                    @php
                                        $cfg = \App\Services\PsychologicalTestConfigurableScoring::normalizeConfig($test->scoring_config);
                                    @endphp
                                    <div class="fw-semibold">{{ $cfg['rule_label'] }}</div>
                                    <div class="text-muted">
                                        <code>{{ $test->scoring_version }}</code> &middot; skala {{ $cfg['scale_min'] }}–{{ $cfg['scale_max'] }}
                                        @if ($cfg['passing_score'] !== null)
                                            &middot; ambang {{ $cfg['passing_score'] }}
                                        @endif
                                    </div>
                                @elseif ($test->scoring_version)
                                    <code>{{ $test->scoring_version }}</code>
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary">Belum ditetapkan</span>
                                @endif
                            </td>
                            <td class="text-center fw-semibold">{{ $test->questions_count }}</td>
                            <td class="text-center text-nowrap">{{ $test->attempts_count }} sesi · {{ $test->results_count }} hasil</td>
                            <td>
                                <div class="d-flex flex-column gap-1">
                                    <div>
                                        @if ($test->is_active)
                                            <span class="badge bg-success-subtle text-success">Aktif</span>
                                        @else
                                            <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                                        @endif
                                        @if ($readiness['ready_for_pbi_131'])
                                            <span class="badge bg-success">Siap Digunakan</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Belum Siap</span>
                                        @endif
                                    </div>
                                    @if (! $readiness['ready_for_pbi_131'])
                                        <span class="text-muted">{{ $readiness['status_message'] }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                    <a href="{{ route('government.psychological-tests.show', ['psychologicalTest' => $test->id]) }}" class="btn btn-sm btn-primary">Kelola Soal</a>
                                    <a href="{{ route('government.psychological-tests.edit', ['psychologicalTest' => $test->id]) }}" class="btn btn-sm btn-outline-secondary">Ubah</a>
                                    @if (! $isPrimary)
                                        <form method="POST" action="{{ route('government.psychological-tests.set-primary', ['psychologicalTest' => $test->id]) }}" class="d-inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Jadikan Utama</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('government.psychological-tests.toggle-active', ['psychologicalTest' => $test->id]) }}" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-sm {{ $test->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}">
                                            {{ $test->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    @if ($test->attempts_count === 0 && $test->results_count === 0)
                                        <form method="POST" action="{{ route('government.psychological-tests.destroy', ['psychologicalTest' => $test->id]) }}" class="d-inline" onsubmit="return confirm('Hapus paket tes ini beserta seluruh soalnya?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <p class="mb-2">Belum ada paket tes psikologi yang dibuat.</p>
                                <a href="{{ route('government.psychological-tests.create') }}" class="btn btn-sm btn-primary">Buat Paket Tes Pertama</a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
