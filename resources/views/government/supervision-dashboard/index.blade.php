@extends('government.layouts.app')

@section('title', 'Dashboard Pengawasan Ketenagakerjaan - SIkERJA')

@section('content')
    {{-- PBI 3.5.1 - Dashboard Pengawasan Ketenagakerjaan --}}
    {{-- Sub-task 3.5.1.1: kerangka tampilan. Angka, grafik, dan filter diisi pada sub-task 3.5.1.2-3.5.1.5. --}}

    <div class="mb-4">
        <h1 class="h3 mb-1">Dashboard Pengawasan Ketenagakerjaan</h1>
        <p class="text-muted mb-0">Ringkasan data pencari kerja, lowongan, perusahaan, dan pengaduan untuk mendukung pengambilan keputusan.</p>
    </div>

    {{-- Filter (diaktifkan pada sub-task 3.5.1.5) --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <form class="row g-3 align-items-end" aria-label="Filter dashboard">
                <div class="col-md-3">
                    <label for="filter-period" class="form-label">Periode</label>
                    <select id="filter-period" class="form-select" disabled>
                        <option>Semua periode</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="filter-province" class="form-label">Provinsi</label>
                    <select id="filter-province" class="form-select" disabled>
                        <option>Semua provinsi</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="filter-category" class="form-label">Kategori lowongan</label>
                    <select id="filter-category" class="form-select" disabled>
                        <option>Semua kategori</option>
                    </select>
                </div>
                <div class="col-md-3 d-grid">
                    <button type="button" class="btn btn-primary" disabled>Terapkan filter</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Kartu indikator utama (diisi pada sub-task 3.5.1.2 dan 3.5.1.3) --}}
    @php
        $indicatorPlaceholders = [
            ['key' => 'jobseekers', 'label' => 'Pencari kerja terdaftar'],
            ['key' => 'active_jobs', 'label' => 'Lowongan aktif'],
            ['key' => 'verified_companies', 'label' => 'Perusahaan terverifikasi'],
            ['key' => 'complaints', 'label' => 'Pengaduan pekerja'],
        ];
    @endphp
    <div class="row g-3 mb-4">
        @foreach ($indicatorPlaceholders as $indicator)
            <div class="col-sm-6 col-lg-3">
                <div class="card border-0 shadow-sm h-100" data-indicator="{{ $indicator['key'] }}">
                    <div class="card-body">
                        <p class="text-muted small mb-1">{{ $indicator['label'] }}</p>
                        <p class="h3 mb-0">&ndash;</p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Area grafik (diisi pada sub-task 3.5.1.4) --}}
    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Tren lowongan dan lamaran per bulan</div>
                <div class="card-body d-flex align-items-center justify-content-center text-muted" style="min-height: 260px;">
                    Grafik akan ditampilkan di sini.
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white fw-semibold">Status verifikasi perusahaan</div>
                <div class="card-body d-flex align-items-center justify-content-center text-muted" style="min-height: 260px;">
                    Grafik akan ditampilkan di sini.
                </div>
            </div>
        </div>
    </div>

    {{-- Tabel ringkasan (diisi pada sub-task 3.5.1.4) --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white fw-semibold">Ringkasan per provinsi</div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Provinsi</th>
                        <th scope="col" class="text-end">Pencari kerja</th>
                        <th scope="col" class="text-end">Lowongan aktif</th>
                        <th scope="col" class="text-end">Perusahaan terverifikasi</th>
                        <th scope="col" class="text-end">Pengaduan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">Data belum tersedia.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
@endsection