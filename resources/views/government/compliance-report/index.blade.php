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
        <button type="button" class="btn btn-outline-primary" disabled>Ekspor CSV</button>
    </div>

    {{-- Filter (diaktifkan pada sub-task 3.5.2.5) --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form class="row g-3 align-items-end" aria-label="Filter laporan kepatuhan">
                <div class="col-md-2">
                    <label for="filter-month" class="form-label">Bulan</label>
                    <select id="filter-month" class="form-select" disabled>
                        <option>Bulan ini</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="filter-year" class="form-label">Tahun</label>
                    <select id="filter-year" class="form-select" disabled>
                        <option>Tahun ini</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="filter-province" class="form-label">Provinsi</label>
                    <select id="filter-province" class="form-select" disabled>
                        <option>Semua provinsi</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="filter-evaluation" class="form-label">Hasil evaluasi</label>
                    <select id="filter-evaluation" class="form-select" disabled>
                        <option>Semua hasil</option>
                    </select>
                </div>
                <div class="col-md-2 d-grid">
                    <button type="button" class="btn btn-primary" disabled>Terapkan filter</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Ringkasan evaluasi (diisi pada sub-task 3.5.2.4) --}}
    @php
        $summaryPlaceholders = [
            ['key' => 'total', 'label' => 'Perusahaan dievaluasi', 'class' => 'text-body'],
            ['key' => 'no_findings', 'label' => 'Tanpa temuan', 'class' => 'text-success'],
            ['key' => 'needs_review', 'label' => 'Perlu ditinjau', 'class' => 'text-warning'],
            ['key' => 'priority_review', 'label' => 'Prioritas tinjauan', 'class' => 'text-danger'],
        ];
    @endphp
    <div class="row g-3 mb-4">
        @foreach ($summaryPlaceholders as $card)
            <div class="col-sm-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100" data-summary="{{ $card['key'] }}">
                    <div class="card-body">
                        <p class="text-muted small mb-1">{{ $card['label'] }}</p>
                        <p class="h3 mb-0 {{ $card['class'] }}">&ndash;</p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Tabel laporan per perusahaan (diisi pada sub-task 3.5.2.4) --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">Laporan per perusahaan</div>
        <div class="table-responsive">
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
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Data belum tersedia.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- Keterangan aturan evaluasi (diisi pada sub-task 3.5.2.2) --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Cara membaca hasil evaluasi</div>
        <div class="card-body text-muted small">
            Aturan evaluasi akan ditampilkan di sini.
        </div>
    </div>
@endsection