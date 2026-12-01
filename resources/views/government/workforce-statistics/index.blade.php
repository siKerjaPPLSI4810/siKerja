@extends('government.layouts.app')

@section('title', 'Statistik Pencari Kerja - SIkERJA')

@section('content')
    @php
        $activeCategory = $filters['category_type'] ?? 'all';
        $hasActiveFilter = ($filters['period'] ?? 'all') !== 'all'
            || $activeCategory !== 'all'
            || filled($filters['province'] ?? null)
            || filled($filters['degree'] ?? null)
            || filled($filters['skill'] ?? null)
            || filled($filters['proficiency'] ?? null)
            || filled($filters['nik_status'] ?? null);
        $showLocation = in_array($activeCategory, ['all', 'location'], true);
        $showEducation = in_array($activeCategory, ['all', 'education'], true);
        $showSkill = in_array($activeCategory, ['all', 'skill'], true);
    @endphp

    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <span class="badge bg-primary-subtle text-primary mb-2">Feature 3.3 · PBI 3.3.1</span>
                <h1 class="h4 mb-1">Statistik dan Pemantauan Data Pencari Kerja</h1>
                <p class="text-muted mb-0">Pantau sebaran tenaga kerja menurut lokasi, pendidikan, dan kompetensi berdasarkan periode dan kategori.</p>
            </div>
            <div class="text-md-end">
                <span class="badge bg-light text-dark border px-3 py-2">Periode: {{ $periodLabel }}</span>
            </div>
        </div>
    </div>

    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-header bg-white">
            <h2 class="h6 mb-0">Filter Periode dan Kategori Statistik</h2>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('government.workforce-statistics.index') }}" class="row g-3">
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="filter-period" class="form-label">Periode Pendaftaran</label>
                    <select id="filter-period" name="period" class="form-select @error('period') is-invalid @enderror">
                        @foreach ($options['periods'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['period'] ?? 'all') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('period') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-6 col-md-4 col-lg-2">
                    <label for="filter-start-date" class="form-label">Tanggal Mulai</label>
                    <input id="filter-start-date" type="date" name="start_date" value="{{ $filters['start_date'] ?? '' }}" class="form-control @error('start_date') is-invalid @enderror">
                    @error('start_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-6 col-md-4 col-lg-2">
                    <label for="filter-end-date" class="form-label">Tanggal Akhir</label>
                    <input id="filter-end-date" type="date" name="end_date" value="{{ $filters['end_date'] ?? '' }}" class="form-control @error('end_date') is-invalid @enderror">
                    @error('end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-12 col-md-6 col-lg-5">
                    <label for="filter-category-type" class="form-label">Kategori Statistik yang Ditampilkan</label>
                    <select id="filter-category-type" name="category_type" class="form-select @error('category_type') is-invalid @enderror">
                        @foreach ($options['category_types'] as $value => $label)
                            <option value="{{ $value }}" @selected($activeCategory === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('category_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <label for="filter-province" class="form-label">Lokasi (Provinsi)</label>
                    <select id="filter-province" name="province" class="form-select">
                        <option value="">Semua Provinsi</option>
                        @foreach ($options['provinces'] as $province)
                            <option value="{{ $province }}" @selected(($filters['province'] ?? '') === $province)>{{ $province }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="filter-degree" class="form-label">Jenjang Pendidikan</label>
                    <select id="filter-degree" name="degree" class="form-select">
                        <option value="">Semua Jenjang</option>
                        @foreach ($options['degrees'] as $degree)
                            <option value="{{ $degree }}" @selected(($filters['degree'] ?? '') === $degree)>{{ $degree }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <label for="filter-skill" class="form-label">Kompetensi / Keahlian</label>
                    <input id="filter-skill" type="search" name="skill" list="skill-datalist" value="{{ $filters['skill'] ?? '' }}" class="form-control" placeholder="Contoh: Laravel, Akuntansi, Excel">
                    <datalist id="skill-datalist">
                        @foreach ($options['skills'] as $skillOption)
                            <option value="{{ $skillOption }}"></option>
                        @endforeach
                    </datalist>
                </div>

                <div class="col-6 col-lg-2">
                    <label for="filter-proficiency" class="form-label">Tingkat Kemahiran</label>
                    <select id="filter-proficiency" name="proficiency" class="form-select">
                        <option value="">Semua Tingkat</option>
                        @foreach ($options['proficiencies'] as $level)
                            <option value="{{ $level }}" @selected(($filters['proficiency'] ?? '') === $level)>{{ $level }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-lg-2">
                    <label for="filter-nik-status" class="form-label">Status NIK</label>
                    <select id="filter-nik-status" name="nik_status" class="form-select">
                        <option value="">Semua Status</option>
                        <option value="verified" @selected(($filters['nik_status'] ?? '') === 'verified')>Terverifikasi</option>
                        <option value="unverified" @selected(($filters['nik_status'] ?? '') === 'unverified')>Belum Terverifikasi</option>
                    </select>
                </div>

                <div class="col-12 d-flex flex-wrap gap-2 pt-1">
                    <button type="submit" class="btn btn-primary">Terapkan Filter</button>
                    <a href="{{ route('government.workforce-statistics.index') }}" class="btn btn-outline-secondary">Reset Filter</a>
                </div>
            </form>
        </div>
    </div>

    {{-- Ringkasan KPI --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Pencari Kerja</div>
                    <div class="fs-3 fw-bold text-primary">{{ number_format($summary['total_jobseekers']) }}</div>
                    <div class="small text-muted">{{ $summary['provinces_covered'] }} provinsi terdata</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Identitas NIK Terverifikasi</div>
                    <div class="fs-3 fw-bold text-success">{{ number_format($summary['verified_nik']) }}</div>
                    <div class="small text-muted">{{ $summary['verified_nik_pct'] }}% dari total</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Terdata Pendidikan</div>
                    <div class="fs-3 fw-bold text-info">{{ number_format($summary['with_education']) }}</div>
                    <div class="small text-muted">{{ $summary['with_education_pct'] }}% memiliki riwayat pendidikan</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Terdata Kompetensi</div>
                    <div class="fs-3 fw-bold text-warning">{{ number_format($summary['with_skill']) }}</div>
                    <div class="small text-muted">
                        {{ $summary['with_skill_pct'] }}% memiliki keahlian
                        @if ($summary['avg_expected_salary'] !== null)
                            · Rata-rata ekspektasi Rp {{ number_format($summary['avg_expected_salary'], 0, ',', '.') }}
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Statistik Menurut Lokasi --}}
    @if ($showLocation)
        <section class="card mb-4 border-0 shadow-sm" aria-labelledby="heading-lokasi">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 id="heading-lokasi" class="h6 mb-0">Statistik Pencari Kerja Menurut Lokasi</h2>
                <span class="badge bg-primary-subtle text-primary">{{ $locationStats['by_province']->count() }} kelompok provinsi</span>
            </div>
            <div class="card-body">
                @if ($locationStats['by_province']->isEmpty())
                    <p class="text-muted mb-0">Belum ada data lokasi pencari kerja pada filter yang dipilih.</p>
                @else
                    <div class="row g-4">
                        <div class="col-12 col-lg-7">
                            <h3 class="h6 text-muted mb-3">Sebaran per Provinsi</h3>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Provinsi</th>
                                            <th class="text-end">Jumlah</th>
                                            <th class="text-end">NIK Valid</th>
                                            <th style="width: 32%;">Proporsi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($locationStats['by_province'] as $row)
                                            <tr>
                                                <td>
                                                    @if ($row['is_filterable'])
                                                        <a class="text-decoration-none fw-semibold" href="{{ route('government.workforce-statistics.index', array_merge(array_filter($filters), ['province' => $row['label']])) }}">
                                                            {{ $row['label'] }}
                                                        </a>
                                                    @else
                                                        <span class="text-muted">{{ $row['label'] }}</span>
                                                    @endif
                                                </td>
                                                <td class="text-end fw-semibold">{{ $row['total'] }}</td>
                                                <td class="text-end text-success">{{ $row['verified_count'] }}</td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="progress flex-grow-1" style="height: 8px;">
                                                            <div class="progress-bar bg-primary" role="progressbar" style="width: {{ min(100, $row['percentage']) }}%" aria-valuenow="{{ $row['percentage'] }}" aria-valuemin="0" aria-valuemax="100"></div>
                                                        </div>
                                                        <span class="small text-muted text-nowrap">{{ $row['percentage'] }}%</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-12 col-lg-5">
                            <h3 class="h6 text-muted mb-3">Kota / Kabupaten Terbanyak</h3>
                            <ul class="list-group list-group-flush">
                                @foreach ($locationStats['by_city'] as $cityRow)
                                    <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                        <div>
                                            <div class="fw-semibold">{{ $cityRow['city'] }}</div>
                                            <div class="small text-muted">{{ $cityRow['province'] }}</div>
                                        </div>
                                        <span class="badge bg-light text-dark border">{{ $cityRow['total'] }} ({{ $cityRow['percentage'] }}%)</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- Statistik Menurut Pendidikan --}}
    @if ($showEducation)
        <section class="card mb-4 border-0 shadow-sm" aria-labelledby="heading-pendidikan">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 id="heading-pendidikan" class="h6 mb-0">Statistik Pencari Kerja Menurut Pendidikan</h2>
                @if ($educationStats['without_education'] > 0)
                    <span class="badge bg-secondary-subtle text-secondary">{{ $educationStats['without_education'] }} belum mengisi pendidikan</span>
                @endif
            </div>
            <div class="card-body">
                @if ($educationStats['by_degree']->isEmpty())
                    <p class="text-muted mb-0">Belum ada data pendidikan pencari kerja pada filter yang dipilih.</p>
                @else
                    <div class="row g-4">
                        <div class="col-12 col-lg-6">
                            <h3 class="h6 text-muted mb-3">Distribusi Jenjang Pendidikan</h3>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Jenjang</th>
                                            <th class="text-end">Pencari Kerja</th>
                                            <th style="width: 40%;">Proporsi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($educationStats['by_degree'] as $row)
                                            <tr>
                                                <td>
                                                    <a class="text-decoration-none fw-semibold" href="{{ route('government.workforce-statistics.index', array_merge(array_filter($filters), ['degree' => $row['label']])) }}">
                                                        {{ $row['label'] }}
                                                    </a>
                                                </td>
                                                <td class="text-end fw-semibold">{{ $row['total'] }}</td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="progress flex-grow-1" style="height: 8px;">
                                                            <div class="progress-bar bg-info" role="progressbar" style="width: {{ min(100, $row['percentage']) }}%" aria-valuenow="{{ $row['percentage'] }}" aria-valuemin="0" aria-valuemax="100"></div>
                                                        </div>
                                                        <span class="small text-muted text-nowrap">{{ $row['percentage'] }}%</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-12 col-lg-6">
                            <h3 class="h6 text-muted mb-3">Jurusan / Program Studi Teratas</h3>
                            @if ($educationStats['by_major']->isEmpty())
                                <p class="text-muted small mb-0">Belum ada data jurusan.</p>
                            @else
                                <ul class="list-group list-group-flush">
                                    @foreach ($educationStats['by_major'] as $majorRow)
                                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                            <span class="fw-medium">{{ $majorRow['label'] }}</span>
                                            <span class="badge bg-info-subtle text-info-emphasis">{{ $majorRow['total'] }} orang ({{ $majorRow['percentage'] }}%)</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- Statistik Menurut Kompetensi --}}
    @if ($showSkill)
        <section class="card mb-4 border-0 shadow-sm" aria-labelledby="heading-kompetensi">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 id="heading-kompetensi" class="h6 mb-0">Statistik Pencari Kerja Menurut Kompetensi</h2>
                <span class="badge bg-warning-subtle text-warning-emphasis">{{ $skillStats['total_skill_entries'] }} total entri keahlian</span>
            </div>
            <div class="card-body">
                @if ($skillStats['by_skill']->isEmpty())
                    <p class="text-muted mb-0">Belum ada data kompetensi pencari kerja pada filter yang dipilih.</p>
                @else
                    <div class="row g-4">
                        <div class="col-12 col-lg-7">
                            <h3 class="h6 text-muted mb-3">Kompetensi / Keahlian Paling Banyak Dimiliki</h3>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Kompetensi</th>
                                            <th class="text-end">Pencari Kerja</th>
                                            <th style="width: 36%;">Proporsi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($skillStats['by_skill'] as $row)
                                            <tr>
                                                <td>
                                                    <a class="text-decoration-none fw-semibold" href="{{ route('government.workforce-statistics.index', array_merge(array_filter($filters), ['skill' => $row['label']])) }}">
                                                        {{ $row['label'] }}
                                                    </a>
                                                </td>
                                                <td class="text-end fw-semibold">{{ $row['total'] }}</td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="progress flex-grow-1" style="height: 8px;">
                                                            <div class="progress-bar bg-warning" role="progressbar" style="width: {{ min(100, $row['percentage']) }}%" aria-valuenow="{{ $row['percentage'] }}" aria-valuemin="0" aria-valuemax="100"></div>
                                                        </div>
                                                        <span class="small text-muted text-nowrap">{{ $row['percentage'] }}%</span>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="col-12 col-lg-5">
                            <h3 class="h6 text-muted mb-3">Sebaran Tingkat Kemahiran</h3>
                            <div class="list-group list-group-flush">
                                @foreach ($skillStats['by_proficiency'] as $levelRow)
                                    <div class="list-group-item px-0">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <span class="fw-semibold">{{ $levelRow['label'] }}</span>
                                            <span class="small text-muted">{{ $levelRow['entries'] }} entri · {{ $levelRow['jobseekers'] }} pencari kerja</span>
                                        </div>
                                        <div class="progress" style="height: 8px;">
                                            <div class="progress-bar bg-success" role="progressbar" style="width: {{ min(100, $levelRow['percentage']) }}%" aria-valuenow="{{ $levelRow['percentage'] }}" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </section>
    @endif

    {{-- Daftar Ringkas Pencari Kerja --}}
    <section class="card border-0 shadow-sm" aria-labelledby="heading-daftar-pencari-kerja">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 id="heading-daftar-pencari-kerja" class="h6 mb-0">Daftar Data Pencari Kerja{{ $hasActiveFilter ? ' (Terfilter)' : '' }}</h2>
            <span class="badge bg-light text-dark border">{{ $jobseekers->total() }} pencari kerja</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Nama Pencari Kerja</th>
                        <th>Lokasi</th>
                        <th>Pendidikan</th>
                        <th>Kompetensi</th>
                        <th>Status NIK</th>
                        <th>Tanggal Terdaftar</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($jobseekers as $profile)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $profile->user?->name ?? 'Tanpa Nama' }}</div>
                                <div class="text-muted">{{ $profile->user?->email ?? '-' }}</div>
                            </td>
                            <td>
                                <div>{{ filled($profile->city) ? $profile->city : '-' }}</div>
                                <div class="text-muted">{{ filled($profile->province) ? $profile->province : 'Belum Diisi' }}</div>
                            </td>
                            <td>
                                @forelse ($profile->educations->take(2) as $edu)
                                    <div><span class="badge bg-info-subtle text-info-emphasis">{{ $edu->degree }}</span> {{ $edu->major }}</div>
                                @empty
                                    <span class="text-muted">Belum diisi</span>
                                @endforelse
                            </td>
                            <td>
                                @forelse ($profile->skills->take(4) as $skill)
                                    <span class="badge bg-light text-dark border me-1 mb-1">{{ $skill->skill_name }} ({{ $skill->proficiency_level }})</span>
                                @empty
                                    <span class="text-muted">Belum diisi</span>
                                @endforelse
                            </td>
                            <td>
                                @if ($profile->nik_verified)
                                    <span class="badge bg-success">Terverifikasi</span>
                                @else
                                    <span class="badge bg-secondary">Belum</span>
                                @endif
                            </td>
                            <td class="text-nowrap">{{ $profile->created_at?->format('d M Y') ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                Tidak ada data pencari kerja yang sesuai dengan filter periode dan kategori saat ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($jobseekers->total() > 0)
            <div class="card-body border-top">
                <p class="small text-muted mb-2">Menampilkan {{ $jobseekers->firstItem() }}–{{ $jobseekers->lastItem() }} dari {{ $jobseekers->total() }} pencari kerja.</p>
                {{ $jobseekers->appends(array_filter($filters, fn ($v) => $v !== null && $v !== ''))->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </section>
@endsection
