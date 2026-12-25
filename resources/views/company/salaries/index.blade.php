{{-- =========================================================================
    VIEW: resources/views/company/salaries/index.blade.php
    PBI 2.4.2 (Melaporkan Pembayaran Gaji Pekerja)
    ========================================================================= --}}
@extends('company.layouts.app')

@section('title', 'Pelaporan Pembayaran Gaji Pekerja - SIkERJA')

@section('content')
{{-- Bagian 1: Header Halaman Pelaporan Pembayaran Gaji --}}
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div>
                <h4 class="mb-1">Pelaporan Pembayaran Gaji Pekerja</h4>
                <div class="text-muted small">
                    Perusahaan: <strong>{{ $profile->company_name }}</strong> | Laporkan realisasi pembayaran gaji pekerja per periode sebagai bahan pemantauan pemerintah (Kemnaker).
                </div>
            </div>
            <div>
                <a href="{{ route('company.workers.index') }}" class="btn btn-outline-secondary btn-sm">
                    Kelola Data Pekerja
                </a>
            </div>
        </div>
    </div>
</div>

{{-- Bagian 2: Kartu Ringkasan Status Konfirmasi Laporan Gaji --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Total Laporan Terkirim</div>
                <div class="fs-5 fw-bold text-dark">{{ $summary['total'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Menunggu Konfirmasi</div>
                <div class="fs-5 fw-bold text-warning">{{ $summary['pending'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Dikonfirmasi Sesuai</div>
                <div class="fs-5 fw-bold text-success">{{ $summary['sesuai'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card h-100">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Dilaporkan Tidak Sesuai</div>
                <div class="fs-5 fw-bold text-danger">{{ $summary['tidak_sesuai'] }}</div>
            </div>
        </div>
    </div>
</div>

{{-- Bagian 3: Formulir Kirim Laporan Pembayaran Gaji (Sub-task 2.4.2.4 & 2.4.2.5) --}}
<div class="card mb-4">
    <div class="card-header bg-white">
        <h6 class="mb-0">Formulir Laporan Pembayaran Gaji Pekerja</h6>
    </div>
    <div class="card-body">
        @if ($workers->isEmpty())
            <div class="alert alert-light border mb-0 small text-muted">
                Belum ada data pekerja resmi. Silakan catat pekerja terlebih dahulu di halaman <a href="{{ route('company.workers.index') }}">Data Pekerja</a> sebelum melaporkan pembayaran gaji.
            </div>
        @else
            <form action="{{ route('company.salaries.store') }}" method="POST" enctype="multipart/form-data" novalidate>
                @csrf
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="hired_worker_id" class="form-label">Pilih Pekerja <span class="text-danger">*</span></label>
                        <select id="hired_worker_id" name="hired_worker_id" class="form-select @error('hired_worker_id') is-invalid @enderror" required>
                            <option value="" disabled {{ old('hired_worker_id') ? '' : 'selected' }}>-- Pilih Pekerja --</option>
                            @foreach ($workers as $w)
                                <option value="{{ $w->id }}"
                                        data-salary="{{ (int) $w->agreed_salary }}"
                                        @selected((string) old('hired_worker_id') === (string) $w->id)>
                                    {{ $w->jobseeker->user?->name ?? 'Pekerja' }} — {{ $w->position }} ({{ $w->status_label }} | Gaji Kesepakatan: Rp {{ number_format((float) $w->agreed_salary, 0, ',', '.') }})
                                </option>
                            @endforeach
                        </select>
                        @error('hired_worker_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="period_month" class="form-label">Bulan Periode <span class="text-danger">*</span></label>
                        @php $selectedMonth = old('period_month'); @endphp
                        <select id="period_month" name="period_month" class="form-select @error('period_month') is-invalid @enderror" required>
                            <option value="" disabled {{ empty($selectedMonth) ? 'selected' : '' }}>-- Pilih Bulan --</option>
                            @foreach ($monthNames as $num => $name)
                                <option value="{{ $num }}" @selected((string) $selectedMonth === (string) $num)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @error('period_month')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text small">Maksimal 1 laporan per pekerja untuk tiap bulan &amp; tahun.</div>
                    </div>

                    <div class="col-md-3 mb-3">
                        <label for="period_year" class="form-label">Tahun Periode <span class="text-danger">*</span></label>
                        <input type="number"
                            id="period_year"
                            name="period_year"
                            min="2020"
                            max="2035"
                            value="{{ old('period_year', date('Y')) }}"
                            class="form-control @error('period_year') is-invalid @enderror"
                            required>
                        @error('period_year')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                {{-- Input nominal gaji (format titik ribuan), tanggal bayar, dan unggah slip gaji privat --}}
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label for="amount_display" class="form-label">Nominal Gaji Dibayarkan (Rp) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="text"
                                id="amount_display"
                                inputmode="numeric"
                                value="{{ old('reported_amount') ? number_format((float) old('reported_amount'), 0, ',', '.') : '' }}"
                                class="form-control @error('reported_amount') is-invalid @enderror"
                                placeholder="Contoh: 8.500.000"
                                required>
                            <input type="hidden" id="reported_amount" name="reported_amount" value="{{ old('reported_amount') }}">
                            @error('reported_amount')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="payment_date" class="form-label">Tanggal Pembayaran <span class="text-danger">*</span></label>
                        <input type="date"
                            id="payment_date"
                            name="payment_date"
                            max="{{ date('Y-m-d') }}"
                            value="{{ old('payment_date', date('Y-m-d')) }}"
                            class="form-control @error('payment_date') is-invalid @enderror"
                            required>
                        @error('payment_date')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text small">Tanggal pembayaran tidak boleh melebihi hari ini.</div>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="payment_proof_file" class="form-label">Bukti Slip / Transfer Gaji <span class="text-danger">*</span></label>
                        <input type="file"
                            id="payment_proof_file"
                            name="payment_proof_file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            class="form-control @error('payment_proof_file') is-invalid @enderror"
                            required>
                        @error('payment_proof_file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text small">PDF, JPG, PNG (Maks. 5MB).</div>
                    </div>
                </div>

                <div class="d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary">
                        Kirim Laporan Pembayaran Gaji
                    </button>
                </div>
            </form>
        @endif
    </div>
</div>

{{-- Bagian 4: Filter dan Tabel Riwayat Laporan Pembayaran Gaji --}}
<div class="card">
    <div class="card-header bg-white d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
        <h6 class="mb-0">Riwayat Laporan Pembayaran Gaji</h6>
        {{-- Form filter riwayat berdasarkan pekerja, bulan, dan tahun --}}
        <form action="{{ route('company.salaries.index') }}" method="GET" class="d-flex flex-wrap gap-2">
            <select name="worker_id" class="form-select form-select-sm" style="width: auto;">
                <option value="">Semua Pekerja</option>
                @foreach ($workers as $w)
                    <option value="{{ $w->id }}" @selected((string) $workerFilter === (string) $w->id)>
                        {{ $w->jobseeker->user?->name ?? 'Pekerja' }}
                    </option>
                @endforeach
            </select>
            <select name="period_month" class="form-select form-select-sm" style="width: auto;">
                <option value="">Semua Bulan</option>
                @foreach ($monthNames as $num => $name)
                    <option value="{{ $num }}" @selected((string) $monthFilter === (string) $num)>{{ $name }}</option>
                @endforeach
            </select>
            <input type="number" name="period_year" value="{{ $yearFilter }}" placeholder="Tahun" min="2020" max="2035" class="form-control form-control-sm" style="width: 90px;">
            <button type="submit" class="btn btn-sm btn-outline-primary">Filter</button>
            @if ($workerFilter || $monthFilter || $yearFilter)
                <a href="{{ route('company.salaries.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
            @endif
        </form>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Pekerja &amp; Posisi</th>
                        <th>Periode Gaji</th>
                        <th>Nominal Dilaporkan</th>
                        <th>Tanggal Bayar</th>
                        <th>Status Konfirmasi</th>
                        <th class="text-end">Bukti Pembayaran</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($reports as $report)
                        <tr>
                            <td>
                                <div class="fw-bold text-dark">{{ $report->hiredWorker->jobseeker->user?->name ?? '-' }}</div>
                                <div class="text-muted">{{ $report->hiredWorker->position }}</div>
                            </td>
                            <td class="fw-semibold">{{ $report->period_label }}</td>
                            <td>
                                <div class="fw-semibold text-success">
                                    Rp {{ number_format((float) $report->reported_amount, 0, ',', '.') }}
                                </div>
                                <div class="text-muted" style="font-size: 0.75rem;">
                                    Kesepakatan: Rp {{ number_format((float) $report->hiredWorker->agreed_salary, 0, ',', '.') }}
                                </div>
                            </td>
                            <td>{{ $report->payment_date?->format('d/m/Y') ?? '-' }}</td>
                            <td>
                                {{-- Badge status konfirmasi penerimaan gaji dari pekerja --}}
                                <span class="badge {{ $report->confirmation_badge_class }}">
                                    {{ $report->confirmation_label }}
                                </span>
                                @if ($report->worker_confirmation_notes)
                                    <div class="text-muted mt-1" style="font-size: 0.75rem;">
                                        Catatan: {{ $report->worker_confirmation_notes }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-end">
                                {{-- Tautan unduh bukti pembayaran terproteksi kepemilikan perusahaan --}}
                                @if ($report->payment_proof_file)
                                    <a href="{{ route('company.salaries.proof.download', $report->id) }}" class="btn btn-sm btn-outline-primary">
                                        Unduh Bukti
                                    </a>
                                @else
                                    <span class="text-muted">Tidak ada lampiran</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                Belum ada laporan pembayaran gaji yang tercatat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{-- Navigasi paginasi riwayat laporan gaji --}}
    @if ($reports->hasPages())
        <div class="card-footer bg-white d-flex justify-content-center">
            {{ $reports->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    // Pengisian otomatis saran nominal sesuai gaji kesepakatan pekerja serta format titik ribuan Rupiah
    document.addEventListener('DOMContentLoaded', function () {
        const workerSelect = document.getElementById('hired_worker_id');
        const displayInput = document.getElementById('amount_display');
        const hiddenInput = document.getElementById('reported_amount');

        const formatRupiah = (digits) => digits ? digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';

        if (workerSelect && displayInput && hiddenInput) {
            // Otomatis sarankan nominal sesuai gaji kesepakatan pekerja (tetap bisa diubah jika perlu)
            workerSelect.addEventListener('change', function () {
                const selected = this.options[this.selectedIndex];
                const sal = selected ? selected.getAttribute('data-salary') : '';
                if (sal && Number(sal) > 0) {
                    const cleanSal = String(Math.round(Number(sal)));
                    hiddenInput.value = cleanSal;
                    displayInput.value = formatRupiah(cleanSal);
                }
            });
        }

        if (displayInput && hiddenInput) {
            displayInput.addEventListener('input', function () {
                const rawDigits = this.value.replace(/\D/g, '');
                hiddenInput.value = rawDigits;
                this.value = formatRupiah(rawDigits);
            });
        }
    });
</script>
@endpush