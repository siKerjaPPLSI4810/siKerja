{{-- =========================================================================
    VIEW: resources/views/company/workers/index.blade.php
    PBI 2.4.1 (Mencatat Data Pekerja yang Diterima)
    ========================================================================= --}}
@extends('company.layouts.app')

@section('title', 'Data Pekerja Diterima - SIkERJA')

@section('content')
{{-- Bagian 1: Header Halaman Data Pekerja & Pintasan ke Seleksi / Lapor Gaji --}}
<div class="card mb-4">
    <div class="card-body">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
            <div>
                <h4 class="mb-1">Data Pekerja yang Diterima</h4>
                <div class="text-muted small">
                    Perusahaan: <strong>{{ $profile->company_name }}</strong> | Catat kandidat yang telah ditetapkan diterima pada proses seleksi (PBI 2.3.3) sebagai pekerja resmi perusahaan.
                </div>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('company.applicants.index', ['status' => 'diterima']) }}" class="btn btn-outline-secondary btn-sm">
                    Lihat Kandidat Diterima
                </a>
                <a href="{{ route('company.salaries.index') }}" class="btn btn-primary btn-sm">
                    Lapor Pembayaran Gaji
                </a>
            </div>
        </div>
    </div>
</div>

{{-- Bagian 2: Kartu Ringkasan & Filter Status Ketenagakerjaan --}}
<div class="row g-3 mb-4">
    <div class="col-6 col-md-2">
        <a href="{{ route('company.workers.index') }}" class="text-decoration-none">
            <div class="card h-100 {{ empty($statusFilter) ? 'border-primary' : '' }}">
                <div class="card-body py-2 px-3">
                    <div class="text-muted small">Total Pekerja</div>
                    <div class="fs-5 fw-bold text-dark">{{ $summary['total'] }}</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-2">
        <div class="card h-100 border-info">
            <div class="card-body py-2 px-3">
                <div class="text-muted small">Siap Dicatat</div>
                <div class="fs-5 fw-bold text-info">{{ $summary['pending_record'] }}</div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <a href="{{ route('company.workers.index', ['status' => 'aktif']) }}" class="text-decoration-none">
            <div class="card h-100 {{ $statusFilter === 'aktif' ? 'border-primary' : '' }}">
                <div class="card-body py-2 px-3">
                    <div class="text-muted small">Aktif</div>
                    <div class="fs-5 fw-bold text-success">{{ $summary['aktif'] }}</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-2">
        <a href="{{ route('company.workers.index', ['status' => 'cuti']) }}" class="text-decoration-none">
            <div class="card h-100 {{ $statusFilter === 'cuti' ? 'border-primary' : '' }}">
                <div class="card-body py-2 px-3">
                    <div class="text-muted small">Cuti</div>
                    <div class="fs-5 fw-bold text-warning">{{ $summary['cuti'] }}</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-2">
        <a href="{{ route('company.workers.index', ['status' => 'selesai']) }}" class="text-decoration-none">
            <div class="card h-100 {{ $statusFilter === 'selesai' ? 'border-primary' : '' }}">
                <div class="card-body py-2 px-3">
                    <div class="text-muted small">Selesai</div>
                    <div class="fs-5 fw-bold text-secondary">{{ $summary['selesai'] }}</div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-6 col-md-2">
        <a href="{{ route('company.workers.index', ['status' => 'phk']) }}" class="text-decoration-none">
            <div class="card h-100 {{ $statusFilter === 'phk' ? 'border-primary' : '' }}">
                <div class="card-body py-2 px-3">
                    <div class="text-muted small">Berhenti / PHK</div>
                    <div class="fs-5 fw-bold text-danger">{{ $summary['phk'] }}</div>
                </div>
            </div>
        </a>
    </div>
</div>

{{-- Bagian 3: Formulir Pencatatan Pekerja Resmi dari Kandidat Diterima (Sub-task 2.4.1.4 & 2.4.1.5) --}}
<div class="card mb-4">
    <div class="card-header bg-white">
        <h6 class="mb-0">Catat Data Pekerja dari Kandidat Diterima</h6>
    </div>
    <div class="card-body">
        @if ($pendingAcceptedApplications->isEmpty())
            <div class="alert alert-light border mb-0 small text-muted">
                Saat ini belum ada kandidat baru berstatus <strong>Diterima</strong> yang menunggu pencatatan. Anda dapat menetapkan penerimaan kandidat terlebih dahulu di menu <a href="{{ route('company.applicants.index') }}">Pelamar &amp; Seleksi</a>.
            </div>
        @else
            <form action="{{ route('company.workers.store') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="job_application_id" class="form-label">Kandidat Diterima <span class="text-danger">*</span></label>
                        <select id="job_application_id" name="job_application_id" class="form-select @error('job_application_id') is-invalid @enderror" required>
                            <option value="" disabled {{ old('job_application_id') ? '' : 'selected' }}>-- Pilih Kandidat Diterima --</option>
                            @foreach ($pendingAcceptedApplications as $app)
                                <option value="{{ $app->id }}"
                                        data-position="{{ $app->jobPosting->title }}"
                                        data-salary="{{ (int) ($app->offered_salary ?? $app->jobPosting->salary_around ?? 0) }}"
                                        @selected((string) old('job_application_id') === (string) $app->id)>
                                    {{ $app->jobseeker->user?->name ?? 'Pelamar' }} — {{ $app->jobPosting->title }} (Penawaran: Rp {{ number_format((float) $app->offered_salary, 0, ',', '.') }})
                                </option>
                            @endforeach
                        </select>
                        @error('job_application_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-6 mb-3">
                        <label for="position" class="form-label">Posisi Pekerjaan <span class="text-danger">*</span></label>
                        <input type="text"
                            id="position"
                            name="position"
                            value="{{ old('position') }}"
                            class="form-control @error('position') is-invalid @enderror"
                            placeholder="Otomatis terisi dari lowongan kandidat"
                            required>
                        @error('position')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label for="salary_display" class="form-label">Gaji yang Disepakati (Rp) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Rp</span>
                            <input type="text"
                                id="salary_display"
                                inputmode="numeric"
                                value="{{ old('agreed_salary') ? number_format((float) old('agreed_salary'), 0, ',', '.') : '' }}"
                                class="form-control @error('agreed_salary') is-invalid @enderror"
                                placeholder="Otomatis terisi dari penawaran"
                                required>
                            <input type="hidden" id="agreed_salary" name="agreed_salary" value="{{ old('agreed_salary') }}">
                            @error('agreed_salary')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="start_date" class="form-label">Tanggal Mulai Kerja <span class="text-danger">*</span></label>
                        <input type="date"
                            id="start_date"
                            name="start_date"
                            value="{{ old('start_date', date('Y-m-d')) }}"
                            class="form-control @error('start_date') is-invalid @enderror"
                            required>
                        @error('start_date')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-md-4 mb-3">
                        <label for="employment_status" class="form-label">Status Kerja <span class="text-danger">*</span></label>
                        @php $selectedStatus = old('employment_status', 'aktif'); @endphp
                        <select id="employment_status" name="employment_status" class="form-select @error('employment_status') is-invalid @enderror" required>
                            @foreach ($statusLabels as $value => $label)
                                <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('employment_status')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                {{-- Input unggah berkas kontrak kerja (disimpan ke storage privat) --}}
                <div class="row align-items-end">
                    <div class="col-md-8 mb-3 mb-md-0">
                        <label for="contract_file" class="form-label">Berkas Perjanjian / Kontrak Kerja (Opsional)</label>
                        <input type="file"
                            id="contract_file"
                            name="contract_file"
                            accept=".pdf,.jpg,.jpeg,.png"
                            class="form-control @error('contract_file') is-invalid @enderror">
                        <div class="form-text small">Format: PDF, JPG, PNG (Maks. 5MB).</div>
                        @error('contract_file')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-4 text-md-end">
                        <button type="submit" class="btn btn-primary w-100 w-md-auto">
                            Simpan Data Pekerja
                        </button>
                    </div>
                </div>
            </form>
        @endif
    </div>
</div>

{{-- Bagian 4: Tabel Daftar Pekerja Resmi, Unduh Kontrak, dan Pembaruan Status --}}
<div class="card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h6 class="mb-0">Daftar Pekerja Resmi Perusahaan</h6>
        <span class="badge bg-light text-dark border">Menampilkan {{ $workers->total() }} Pekerja</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Nama Pekerja &amp; Kontak</th>
                        <th>Posisi &amp; Lowongan Asal</th>
                        <th>Gaji Disepakati</th>
                        <th>Mulai Kerja</th>
                        <th>Status Kerja</th>
                        <th>Kontrak &amp; Laporan Gaji</th>
                        <th class="text-end" style="min-width: 190px;">Perbarui Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($workers as $worker)
                        <tr>
                            <td>
                                <div class="fw-bold text-dark">{{ $worker->jobseeker->user?->name ?? '-' }}</div>
                                <div class="text-muted">{{ $worker->jobseeker->user?->email ?? '-' }}</div>
                                @if ($worker->jobseeker->nik)
                                    <div class="text-muted">NIK: {{ $worker->jobseeker->nik }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-semibold">{{ $worker->position }}</div>
                                <div class="text-muted">
                                    Lowongan: {{ $worker->application?->jobPosting?->title ?? '-' }}
                                </div>
                            </td>
                            <td>
                                <div class="fw-semibold text-success">
                                    Rp {{ number_format((float) $worker->agreed_salary, 0, ',', '.') }}
                                </div>
                                @if ($worker->application && $worker->application->offered_salary)
                                    <div class="text-muted" style="font-size: 0.75rem;">
                                        Sesuai offering: Rp {{ number_format((float) $worker->application->offered_salary, 0, ',', '.') }}
                                    </div>
                                @endif
                            </td>
                            <td>{{ $worker->start_date?->format('d/m/Y') ?? '-' }}</td>
                            <td>
                                <span class="badge {{ $worker->status_badge_class }}">{{ $worker->status_label }}</span>
                            </td>
                            <td>
                                {{-- Tautan unduh berkas kontrak kerja terproteksi kepemilikan perusahaan --}}
                                <div class="mb-1">
                                    @if ($worker->contract_file)
                                        <a href="{{ route('company.workers.contract.download', $worker->id) }}" class="btn btn-sm btn-outline-primary py-0 px-2">
                                            Unduh Kontrak
                                        </a>
                                    @else
                                        <span class="text-muted">Belum ada berkas</span>
                                    @endif
                                </div>
                                <div class="text-muted" style="font-size: 0.75rem;">
                                    {{ $worker->salary_reports_count }} laporan gaji tercatat
                                </div>
                            </td>
                            <td class="text-end">
                                {{-- Form pembaruan status ketenagakerjaan (PATCH) --}}
                                <form action="{{ route('company.workers.status.update', $worker->id) }}" method="POST"
                                    class="d-flex gap-1 justify-content-end" onsubmit="return confirm('Yakin ingin memperbarui status ketenagakerjaan pekerja ini?');">
                                    @csrf
                                    @method('PATCH')
                                    <select name="employment_status" class="form-select form-select-sm" style="max-width: 135px;">
                                        @foreach ($statusLabels as $value => $label)
                                            <option value="{{ $value }}" @selected($worker->employment_status === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Simpan</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">
                                Belum ada pekerja resmi yang tercatat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{-- Navigasi paginasi daftar pekerja --}}
    @if ($workers->hasPages())
        <div class="card-footer bg-white d-flex justify-content-center">
            {{ $workers->links('pagination::bootstrap-5') }}
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    // Pengisian otomatis posisi & nominal gaji dari kandidat terpilih serta format titik ribuan Rupiah
    document.addEventListener('DOMContentLoaded', function () {
        const appSelect = document.getElementById('job_application_id');
        const positionInput = document.getElementById('position');
        const displayInput = document.getElementById('salary_display');
        const hiddenInput = document.getElementById('agreed_salary');

        const formatRupiah = (digits) => digits ? digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : '';

        if (appSelect && positionInput && displayInput && hiddenInput) {
            // Otomatis isi posisi & gaji disepakati dari kandidat yang dipilih (konsisten dengan PBI 2.3.3 Abyan)
            appSelect.addEventListener('change', function () {
                const selected = this.options[this.selectedIndex];
                if (!selected) return;

                const pos = selected.getAttribute('data-position') || '';
                const sal = selected.getAttribute('data-salary') || '';

                if (pos) positionInput.value = pos;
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