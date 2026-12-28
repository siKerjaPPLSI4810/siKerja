@extends('government.layouts.app')

@section('title', 'Pengaduan Hak Pekerja - SIkERJA')

@section('content')
    <header class="mb-4">
        <h1 class="h3">Pengaduan Hak Pekerja</h1>
        <p>Periksa dan pantau penanganan pengaduan hak pekerja.</p>
        <p class="text-muted">Informasi pengaduan merupakan laporan yang memerlukan pemeriksaan lebih lanjut.</p>
    </header>

    <section class="card mb-4" aria-labelledby="complaint-filter-heading">
        <div class="card-body">
            <h2 class="h5" id="complaint-filter-heading">Filter pengaduan</h2>
            @if ($state === 'disabled')
                <p id="complaint-filter-help">Filter belum tersedia karena data pengaduan belum terhubung.</p>
            @endif
            @if ($state !== 'disabled')
                <form method="get" action="{{ route('government.worker-complaints.index') }}">
            @endif
                <fieldset @disabled($state === 'disabled') @if ($state === 'disabled') aria-describedby="complaint-filter-help" @endif>
                    <legend class="visually-hidden">Pencarian dan penyaringan pengaduan</legend>
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="complaint-search">Cari pengaduan</label>
                            <input class="form-control" type="search" id="complaint-search" name="q" maxlength="100"
                                placeholder="Nomor tiket atau nama perusahaan" value="{{ $filters['q'] ?? '' }}">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="complaint-status">Status</label>
                            <select class="form-select" id="complaint-status" name="status">
                                <option value="">Semua status</option>
                                @foreach (\App\Models\WorkerComplaint::STATUSES as $code)
                                    <option value="{{ $code }}" @selected(($filters['status'] ?? null) === $code)>{{ ucfirst(str_replace('_', ' ', $code)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="complaint-type">Jenis pengaduan</label>
                            <select class="form-select" id="complaint-type" name="complaint_type">
                                <option value="">Semua jenis</option>
                                @foreach (\App\Models\WorkerComplaint::COMPLAINT_TYPES as $code)
                                    <option value="{{ $code }}" @selected(($filters['complaint_type'] ?? null) === $code)>{{ ucfirst(str_replace('_', ' ', $code)) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2">
                            @if (isset($filters['per_page']))
                                <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                            @endif
                            <button type="{{ $state === 'disabled' ? 'button' : 'submit' }}" class="btn btn-primary">Terapkan filter</button>
                            @if ($state === 'disabled')
                                <button type="button" class="btn btn-outline-secondary">Reset</button>
                            @else
                                <a class="btn btn-outline-secondary" href="{{ route('government.worker-complaints.index') }}">Reset</a>
                            @endif
                        </div>
                    </div>
                </fieldset>
            @if ($state !== 'disabled')
                </form>
            @endif
        </div>
    </section>

    <section class="card" aria-labelledby="complaint-list-heading">
        <div class="card-header">
            <h2 class="h5 mb-0" id="complaint-list-heading">Daftar pengaduan</h2>
        </div>
        <div class="table-responsive focus-ring" role="region" aria-labelledby="complaint-list-heading" tabindex="0">
            <table class="table align-middle mb-0">
                <caption class="visually-hidden">Daftar pengaduan hak pekerja dan status penanganan</caption>
                <thead class="table-light">
                    <tr>
                        <th scope="col">Nomor tiket</th>
                        <th scope="col">Perusahaan</th>
                        <th scope="col">Jenis pengaduan</th>
                        <th scope="col">Tanggal masuk</th>
                        <th scope="col">Status</th>
                        <th scope="col">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @if ($state === 'populated')
                        @foreach ($items as $item)
                            <tr>
                                <th scope="row">{{ $item['ticket_number'] }}</th>
                                <td class="text-break">{{ $item['company_name'] }}</td>
                                <td>{{ $item['complaint_type_label'] }}</td>
                                <td>
                                    @if ($item['submitted_at'])
                                        <time datetime="{{ $item['submitted_at'] }}">{{ substr($item['submitted_at'], 0, 10) }}</time>
                                    @else
                                        Tanggal belum tersedia
                                    @endif
                                </td>
                                <td>{{ $item['status_label'] }}</td>
                                <td>
                                    @isset($item['detail_url'])
                                        <a href="{{ $item['detail_url'] }}" aria-label="Detail pengaduan {{ $item['ticket_number'] }}">Lihat detail</a>
                                    @else
                                        &mdash;
                                    @endisset
                                </td>
                            </tr>
                        @endforeach
                    @else
                        <tr><td colspan="6" class="p-3">
                            @switch($state)
                                @case('disabled')
                                    <p class="fw-semibold mb-1">Data pengaduan belum terhubung.</p>
                                    <p class="text-muted mb-0">Daftar pengaduan akan tersedia setelah integrasi sumber data dan kewenangan akses selesai.</p>
                                    @break
                                @case('out_of_range')
                                    Halaman di luar hasil. <a href="{{ $items->url(1) }}">Kembali ke halaman pertama</a>
                                    @break
                                @case('filtered_empty')
                                    Tidak ada pengaduan yang cocok dengan filter dalam cakupan akses Anda.
                                    @break
                                @default
                                    Belum ada pengaduan dalam cakupan akses Anda.
                            @endswitch
                        </td></tr>
                    @endif
                </tbody>
            </table>
        </div>
    </section>
    @if ($state === 'populated' && $items->hasPages())
        <nav class="d-flex flex-wrap gap-3 mt-3" aria-label="Halaman daftar pengaduan">
            @if ($items->previousPageUrl())
                <a href="{{ $items->previousPageUrl() }}" rel="prev">Halaman sebelumnya</a>
            @endif
            <span>Halaman {{ $items->currentPage() }}</span>
            @if ($items->currentPage() < 10000 && $items->nextPageUrl())
                <a href="{{ $items->nextPageUrl() }}" rel="next">Halaman berikutnya</a>
            @endif
        </nav>
    @endif
@endsection
