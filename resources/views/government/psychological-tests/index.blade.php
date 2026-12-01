@extends('government.layouts.app')

@section('title', 'Kelola Tes Psikologi Standar Pemerintah - SIkERJA')

@section('content')
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <span class="badge bg-primary-subtle text-primary mb-2">Feature 3.3 · PBI 3.3.3</span>
                <h1 class="h4 mb-1">Pengelolaan Tes Psikologi Standar Pemerintah</h1>
                <p class="text-muted mb-0">Kelola paket tes, butir soal, bobot pilihan, dan versi aturan penilaian yang terhubung langsung ke sesi tes pencari kerja (PBI 1.3.1).</p>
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
                    <h2 class="h6 mb-1">Status Konfigurasi Aktif di Portal Pencari Kerja (PBI 1.3.1)</h2>
                    @if ($servedPackage !== null)
                        @php($servedReadiness = $readinessMap[$servedPackage->id] ?? null)
                        <p class="mb-0 small">
                            Paket aktif yang disajikan: <strong>{{ $servedPackage->title }}</strong>
                            (Durasi: {{ $servedPackage->duration_minutes }} menit · Versi Penilaian:
                            <code>{{ $servedPackage->scoring_version ?? 'Belum ditetapkan' }}</code>)
                        </p>
                        @if ($servedReadiness && ! $servedReadiness['ready_for_pbi_131'])
                            <div class="alert alert-warning py-2 px-3 mt-2 mb-0 small">
                                <strong>Perhatian:</strong> {{ $servedReadiness['status_message'] }} Sesi baru pencari kerja akan ditolak (HTTP 409) sampai konfigurasi lengkap.
                            </div>
                        @endif
                    @else
                        <p class="text-muted mb-0 small">Belum ada paket tes psikologi yang aktif. Aktifkan satu paket yang memiliki soal dan versi penilaian <code>practice-min-max-v1</code> agar pencari kerja dapat mengikuti tes di PBI 1.3.1.</p>
                    @endif
                </div>
                @if ($servedPackage !== null)
                    @php($servedReadiness = $readinessMap[$servedPackage->id] ?? null)
                    <div class="d-flex align-items-center gap-2">
                        @if ($servedReadiness && $servedReadiness['ready_for_pbi_131'])
                            <span class="badge bg-success px-3 py-2">Siap Digunakan (PBI 1.3.1)</span>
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
                        <th>Status &amp; Kesiapan PBI 1.3.1</th>
                        <th class="text-end">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tests as $test)
                        @php($readiness = $readinessMap[$test->id])
                        @php($isPrimary = $servedPackage !== null && $servedPackage->id === $test->id)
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
                                    <span class="badge bg-primary mt-1">Disajikan di PBI 1.3.1</span>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ $test->duration_minutes }} menit</td>
                            <td>
                                @if ($test->scoring_version)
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
                                            <span class="badge bg-success">Siap PBI 1.3.1</span>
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
