@extends('government.layouts.app')

@section('title', 'Pencocokan Tenaga Kerja & Industri - SIkERJA')

@section('content')
    @php
        $hasFilters = filled($filters['job_posting_id'] ?? null)
            || filled($filters['category'] ?? null)
            || filled($filters['education'] ?? null)
            || filled($filters['skill'] ?? null)
            || filled($filters['requirement'] ?? null)
            || filled($filters['location'] ?? null)
            || ($filters['min_score'] ?? null) !== null;
    @endphp

    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <span class="badge bg-primary-subtle text-primary mb-2">Feature 3.3 · PBI 3.3.2</span>
                <h1 class="h4 mb-1">Pencocokan Kualifikasi Pencari Kerja dengan Kebutuhan Industri</h1>
                <p class="text-muted mb-0">Saring dan cocokkan pencari kerja terhadap lowongan industri berdasarkan bidang, pendidikan, kompetensi, dan persyaratan.</p>
            </div>
            <div class="text-md-end">
                <span class="badge bg-light text-dark border px-3 py-2">{{ $summary['published_jobs_count'] }} lowongan tayang tersedia</span>
            </div>
        </div>
    </div>

    {{-- Form Penyaringan dan Pilihan Lowongan --}}
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-header bg-white">
            <h2 class="h6 mb-0">Kriteria Pencocokan (Lowongan Industri &amp; Penyaringan Data)</h2>
        </div>
        <div class="card-body">
            <form method="GET" action="{{ route('government.workforce-matching.index') }}" class="row g-3">
                <div class="col-12 col-lg-6">
                    <label for="match-job-posting" class="form-label fw-semibold">Pilih Lowongan Kebutuhan Industri (Opsional)</label>
                    <select id="match-job-posting" name="job_posting_id" class="form-select @error('job_posting_id') is-invalid @enderror">
                        <option value="">-- Pencocokan Umum / Berdasarkan Filter di Bawah --</option>
                        @foreach ($publishedJobs as $job)
                            <option value="{{ $job->id }}" @selected((int) ($filters['job_posting_id'] ?? 0) === $job->id)>
                                {{ $job->title }} — {{ $job->company?->company_name ?? 'Perusahaan' }} ({{ $job->category }} · {{ $job->education_requirement }} · {{ $job->location }})
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">Memilih lowongan akan otomatis menerapkan bidang, pendidikan minimum, persyaratan, dan lokasi lowongan tersebut.</div>
                    @error('job_posting_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <label for="match-category" class="form-label">Bidang / Kategori</label>
                    <select id="match-category" name="category" class="form-select">
                        <option value="">Semua Bidang</option>
                        @foreach ($options['categories'] as $category)
                            <option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <label for="match-education" class="form-label">Pendidikan Minimum</label>
                    <select id="match-education" name="education" class="form-select">
                        <option value="">Semua Jenjang</option>
                        @foreach ($options['educations'] as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['education'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-4">
                    <label for="match-skill" class="form-label">Kompetensi / Keahlian</label>
                    <input id="match-skill" type="search" name="skill" list="matching-skill-list" value="{{ $filters['skill'] ?? '' }}" class="form-control" placeholder="Pisahkan koma, misal: Laravel, MySQL">
                    <datalist id="matching-skill-list">
                        @foreach ($options['skills'] as $skillOption)
                            <option value="{{ $skillOption }}"></option>
                        @endforeach
                    </datalist>
                </div>

                <div class="col-12 col-md-4">
                    <label for="match-requirement" class="form-label">Kata Kunci Persyaratan</label>
                    <input id="match-requirement" type="search" name="requirement" value="{{ $filters['requirement'] ?? '' }}" class="form-control" placeholder="Misal: PHP, analisis, spreadsheet, K3">
                </div>

                <div class="col-6 col-md-2">
                    <label for="match-location" class="form-label">Lokasi</label>
                    <input id="match-location" type="search" name="location" value="{{ $filters['location'] ?? '' }}" class="form-control" placeholder="Kota / Provinsi">
                </div>

                <div class="col-6 col-md-2">
                    <label for="match-min-score" class="form-label">Skor Minimum</label>
                    <select id="match-min-score" name="min_score" class="form-select @error('min_score') is-invalid @enderror">
                        @foreach ($options['min_scores'] as $val => $label)
                            <option value="{{ $val }}" @selected((int) ($effectiveCriteria['min_score'] ?? 0) === $val)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('min_score') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-12 d-flex flex-wrap gap-2 pt-1">
                    <button type="submit" class="btn btn-primary">Cocokkan Kualifikasi</button>
                    <a href="{{ route('government.workforce-matching.index') }}" class="btn btn-outline-secondary">Reset Penyaringan</a>
                </div>
            </form>
        </div>
    </div>

    {{-- Detail Lowongan Industri Terpilih --}}
    @if ($selectedJob !== null)
        <div class="card mb-4 border-primary shadow-sm">
            <div class="card-header bg-primary text-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <strong>Target Kebutuhan Industri:</strong> {{ $selectedJob->title }}
                </div>
                <span class="badge bg-light text-primary">{{ $selectedJob->company?->company_name ?? 'Perusahaan' }}</span>
            </div>
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Bidang</div>
                        <div class="fw-semibold">{{ $selectedJob->category }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Pendidikan Minimum</div>
                        <div class="fw-semibold">{{ $selectedJob->education_requirement }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Lokasi Penempatan</div>
                        <div class="fw-semibold">{{ $selectedJob->location }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="text-muted">Kuota &amp; Estimasi Gaji</div>
                        <div class="fw-semibold">
                            {{ $selectedJob->quota }} orang
                            @if ($selectedJob->salary_around)
                                · Rp {{ number_format((float) $selectedJob->salary_around, 0, ',', '.') }}
                            @endif
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="text-muted">Persyaratan Industri</div>
                        <p class="mb-2">{{ $selectedJob->requirements }}</p>
                        @if (! empty($effectiveCriteria['requirement_keywords']))
                            <div class="d-flex flex-wrap align-items-center gap-1">
                                <span class="text-muted me-1">Kata kunci pencocokan:</span>
                                @foreach ($effectiveCriteria['requirement_keywords'] as $kw)
                                    <span class="badge bg-primary-subtle text-primary">{{ $kw }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Ringkasan Hasil Pencocokan --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Kandidat Cocok</div>
                    <div class="fs-3 fw-bold text-primary">{{ $summary['total_matched'] }}</div>
                    <div class="small text-muted">dari {{ $summary['total_candidates_evaluated'] }} pencari kerja aktif</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Sangat Sesuai (≥ 75%)</div>
                    <div class="fs-3 fw-bold text-success">{{ $summary['high_match'] }}</div>
                    <div class="small text-muted">prioritas penghubungan</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Cukup Sesuai (50–74%)</div>
                    <div class="fs-3 fw-bold text-info">{{ $summary['medium_match'] }}</div>
                    <div class="small text-muted">memenuhi sebagian besar syarat</div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="text-muted small">Rata-rata Skor Kecocokan</div>
                    <div class="fs-3 fw-bold text-dark">{{ $summary['avg_score'] }}%</div>
                    <div class="small text-muted">ambang tampil ≥ {{ $effectiveCriteria['min_score'] }}%</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Tabel Hasil Pencocokan Kandidat --}}
    <section class="card mb-4 border-0 shadow-sm" aria-labelledby="heading-hasil-pencocokan">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h2 id="heading-hasil-pencocokan" class="h6 mb-0">
                Hasil Pencocokan Pencari Kerja{{ $selectedJob ? ' untuk '.$selectedJob->title : '' }}
            </h2>
            <span class="badge bg-light text-dark border">{{ $results->total() }} kandidat ditemukan</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Pencari Kerja</th>
                        <th>Pendidikan</th>
                        <th>Kompetensi &amp; Bidang</th>
                        <th>Kecocokan Persyaratan</th>
                        <th style="min-width: 150px;">Skor Kecocokan</th>
                        <th>{{ $selectedJob ? 'Status Lamaran' : 'Rekomendasi Lowongan' }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($results as $row)
                        @php($profile = $row['profile'])
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $profile->user?->name ?? 'Tanpa Nama' }}</div>
                                <div class="text-muted">{{ $profile->city ?? '-' }}{{ filled($profile->province) ? ', '.$profile->province : '' }}</div>
                                <div class="mt-1 d-flex flex-wrap gap-1">
                                    @if ($profile->nik_verified)
                                        <span class="badge bg-success-subtle text-success">NIK Valid</span>
                                    @endif
                                    @if ($row['latest_psych_score'] !== null)
                                        <span class="badge bg-light text-dark border">Tes Psikologi: {{ $row['latest_psych_score'] }}</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if ($row['highest_education'] !== null)
                                    <div class="fw-semibold">{{ $row['highest_education']->degree }}</div>
                                    <div class="text-muted">{{ $row['highest_education']->major }}</div>
                                    <div class="mt-1">
                                        @if ($row['education_matched'])
                                            <span class="badge bg-success-subtle text-success">Memenuhi Pendidikan</span>
                                        @else
                                            <span class="badge bg-warning-subtle text-warning-emphasis">Di bawah syarat</span>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-muted">Belum diisi</span>
                                @endif
                            </td>
                            <td>
                                <div class="mb-1">
                                    @forelse ($profile->skills->take(5) as $skill)
                                        @php($isMatched = collect($row['matched_skills'])->contains(fn ($m) => $m['name'] === $skill->skill_name))
                                        <span class="badge {{ $isMatched ? 'bg-success text-white' : 'bg-light text-dark border' }} me-1 mb-1">
                                            {{ $skill->skill_name }} ({{ $skill->proficiency_level }})
                                        </span>
                                    @empty
                                        <span class="text-muted">Belum ada kompetensi</span>
                                    @endforelse
                                </div>
                                @if ($effectiveCriteria['category'] !== null)
                                    <div>
                                        @if ($row['category_matched'])
                                            <span class="text-success fw-medium">Cocok bidang {{ $effectiveCriteria['category'] }}</span>
                                        @else
                                            <span class="text-muted">Bidang belum teridentifikasi</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if (! empty($row['matched_requirements']))
                                    <div class="d-flex flex-wrap gap-1 mb-1">
                                        @foreach ($row['matched_requirements'] as $reqKw)
                                            <span class="badge bg-info-subtle text-info-emphasis">{{ $reqKw }}</span>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-muted">Belum ada kata kunci cocok</span>
                                @endif
                                @if ($effectiveCriteria['location'] !== null)
                                    <div class="small {{ $row['location_matched'] ? 'text-success' : 'text-muted' }}">
                                        Lokasi: {{ $row['location_matched'] ? 'Sesuai' : 'Berbeda wilayah' }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-bold">{{ $row['score'] }}%</span>
                                    <span class="badge {{ $row['level']['badge'] }}">{{ $row['level']['label'] }}</span>
                                </div>
                                <div class="progress" style="height: 8px;">
                                    <div class="progress-bar {{ $row['score'] >= 75 ? 'bg-success' : ($row['score'] >= 50 ? 'bg-primary' : 'bg-warning') }}"
                                         role="progressbar"
                                         style="width: {{ $row['score'] }}%"
                                         aria-valuenow="{{ $row['score'] }}"
                                         aria-valuemin="0"
                                         aria-valuemax="100"></div>
                                </div>
                            </td>
                            <td>
                                @if ($selectedJob !== null)
                                    @if ($row['application_status'] !== null)
                                        <span class="badge bg-info text-dark">Sudah Melamar ({{ $row['application_status'] }})</span>
                                    @else
                                        <span class="badge bg-light text-dark border">Belum Melamar</span>
                                    @endif
                                @else
                                    @forelse ($row['recommended_jobs'] as $rec)
                                        <div class="mb-1">
                                            <a class="text-decoration-none fw-semibold" href="{{ route('government.workforce-matching.index', ['job_posting_id' => $rec['job']->id]) }}">
                                                {{ $rec['job']->title }}
                                            </a>
                                            <span class="badge bg-primary-subtle text-primary">{{ $rec['score'] }}%</span>
                                        </div>
                                    @empty
                                        <span class="text-muted">Pilih lowongan untuk rincian</span>
                                    @endforelse
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">
                                Tidak ada pencari kerja yang memenuhi kriteria pencocokan saat ini. Coba longgarkan filter atau turunkan skor minimum.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($results->total() > 0)
            <div class="card-body border-top">
                <p class="small text-muted mb-2">Menampilkan {{ $results->firstItem() }}–{{ $results->lastItem() }} dari {{ $results->total() }} kandidat cocok.</p>
                {{ $results->links('pagination::bootstrap-5') }}
            </div>
        @endif
    </section>

    {{-- Daftar Ringkas Lowongan Industri Aktif untuk Dipilih Cepat --}}
    @if ($selectedJob === null && $matchingJobs->isNotEmpty())
        <section class="card border-0 shadow-sm" aria-labelledby="heading-lowongan-industri">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h2 id="heading-lowongan-industri" class="h6 mb-0">Lowongan Industri Tayang{{ $hasFilters ? ' Sesuai Filter' : '' }}</h2>
                <span class="badge bg-light text-dark border">{{ $matchingJobs->count() }} lowongan</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Lowongan &amp; Perusahaan</th>
                            <th>Bidang</th>
                            <th>Pendidikan Minimum</th>
                            <th>Lokasi</th>
                            <th>Persyaratan</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($matchingJobs as $job)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $job->title }}</div>
                                    <div class="text-muted">{{ $job->company?->company_name ?? '-' }}</div>
                                </td>
                                <td>{{ $job->category }}</td>
                                <td><span class="badge bg-info-subtle text-info-emphasis">{{ $job->education_requirement }}</span></td>
                                <td>{{ $job->location }}</td>
                                <td class="text-muted">{{ \Illuminate\Support\Str::limit($job->requirements, 90) }}</td>
                                <td class="text-end text-nowrap">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('government.workforce-matching.index', ['job_posting_id' => $job->id]) }}">
                                        Cocokkan Kandidat
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
