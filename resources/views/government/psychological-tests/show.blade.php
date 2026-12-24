@extends('government.layouts.app')

@section('title', 'Kelola Soal & Penilaian: '.$test->title.' - SIkERJA')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="{{ route('government.psychological-tests.index') }}" class="btn btn-sm btn-outline-secondary">&larr; Kembali ke Daftar Paket Tes</a>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('government.psychological-tests.edit', ['psychologicalTest' => $test->id]) }}" class="btn btn-sm btn-outline-primary">Ubah Konfigurasi &amp; Aturan Penilaian</a>
            @if (! $isServedInPbi131)
                <form method="POST" action="{{ route('government.psychological-tests.set-primary', ['psychologicalTest' => $test->id]) }}" class="d-inline">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-sm btn-primary">Jadikan Paket Utama</button>
                </form>
            @endif
            <form method="POST" action="{{ route('government.psychological-tests.toggle-active', ['psychologicalTest' => $test->id]) }}" class="d-inline">
                @csrf
                @method('PATCH')
                <button type="submit" class="btn btn-sm {{ $test->is_active ? 'btn-outline-warning' : 'btn-success' }}">
                    {{ $test->is_active ? 'Nonaktifkan Paket' : 'Aktifkan Paket' }}
                </button>
            </form>
        </div>
    </div>

    {{-- Header Paket Tes --}}
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-3 mb-2 small">
                        @if ($test->is_active)
                            <span class="badge bg-success">Aktif</span>
                        @else
                            <span class="badge bg-secondary">Nonaktif</span>
                        @endif
                        @if ($isServedInPbi131)
                            <span class="fw-semibold text-primary">Paket Aktif Utama</span>
                        @endif
                        @if ($readiness['ready_for_pbi_131'])
                            <span class="badge bg-success-subtle text-success">Valid untuk Sesi Baru</span>
                        @else
                            <span class="badge bg-warning text-dark">Belum Siap untuk Sesi Baru</span>
                        @endif
                    </div>
                    <h1 class="h4 mb-1">{{ $test->title }}</h1>
                    @if ($test->description)
                        <p class="text-muted mb-0">{{ $test->description }}</p>
                    @endif
                </div>
                <div class="text-md-end small text-muted">
                    <div>Durasi: <strong class="text-dark">{{ $test->duration_minutes }} menit</strong></div>
                    <div>Aturan Penilaian: <code>{{ $test->scoring_version ?? 'Belum ditetapkan' }}</code></div>
                    <div>
                        Batas Percobaan:
                        <strong class="text-dark">{{ $test->max_attempts ? $test->max_attempts.'x' : 'Tanpa batas' }}</strong>
                        &middot; Cooldown:
                        <strong class="text-dark">{{ $test->cooldown_days ? $test->cooldown_days.' hari' : 'Tidak ada' }}</strong>
                    </div>
                    <div>
                        Skor Diakui:
                        <strong class="text-dark">{{ \App\Services\PsychologicalTestPolicyService::policyLabel($test->recognized_score_policy) }}</strong>
                        &middot; Riwayat: {{ $test->attempts_count }} sesi · {{ $test->results_count }} hasil
                    </div>
                </div>
            </div>
            @if (($activeCount ?? 0) > 1 && ! $isServedInPbi131 && $test->is_active && $servedPackage !== null)
                <div class="alert alert-warning py-2 px-3 mt-3 mb-0 small">
                    Paket ini berstatus aktif, tetapi portal pencari kerja saat ini sedang menyajikan <strong>{{ $servedPackage->title }}</strong> karena memiliki urutan lebih awal. Klik <strong>Jadikan Paket Utama</strong> agar paket ini yang tampil untuk pencari kerja.
                </div>
            @endif
        </div>
    </div>

    <div class="row g-4 mb-4">
        {{-- Panel Checklist Kesiapan Integrasi PBI 1.3.1 --}}
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h2 class="h6 mb-0">Checklist Kesiapan Paket Tes</h2>
                    <span class="badge {{ $readiness['ready_for_pbi_131'] ? 'bg-success' : 'bg-warning text-dark' }}">
                        {{ $readiness['ready_for_pbi_131'] ? 'Siap' : 'Perlu Perbaikan' }}
                    </span>
                </div>
                <div class="card-body">
                    <p class="small {{ $readiness['ready_for_pbi_131'] ? 'text-success' : 'text-danger' }} fw-medium mb-3">
                        {{ $readiness['status_message'] }}
                    </p>
                    <ul class="list-group list-group-flush small">
                        @foreach ($readiness['checks'] as $check)
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-semibold">{{ $check['label'] }}</div>
                                    <div class="text-muted">{{ $check['detail'] }}</div>
                                </div>
                                <span class="badge {{ $check['passed'] ? 'bg-success' : 'bg-danger' }}">
                                    {{ $check['passed'] ? 'OK' : 'Belum' }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>

        {{-- Ringkasan Aturan Penilaian & Rentang Skor per Kategori --}}
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white">
                    <h2 class="h6 mb-0">Ringkasan Aturan Penilaian &amp; Rentang Bobot per Kategori</h2>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('government.psychological-tests.scoring.update', ['psychologicalTest' => $test->id]) }}" class="mb-4">
                        @csrf
                        @method('PATCH')

                        <div class="mb-2">
                            <label for="inline-scoring-version" class="form-label">Versi Aturan Penilaian Aktif</label>
                            <select id="inline-scoring-version" name="scoring_version" class="form-select form-select-sm @error('scoring_version') is-invalid @enderror">
                                <option value="">-- Belum ditetapkan (tolak sesi baru) --</option>
                                @foreach ($supportedVersions as $versionKey => $versionLabel)
                                    <option value="{{ $versionKey }}" @selected(old('scoring_version', $test->scoring_version) === $versionKey)>{{ $versionLabel }}</option>
                                @endforeach
                            </select>
                            @error('scoring_version') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        @include('government.psychological-tests.partials.scoring-config-fields', [
                            'selectId' => 'inline-scoring-version',
                            'panelId' => 'inline-scoring-panel',
                            'currentVersion' => $test->scoring_version,
                            'scoringConfig' => $scoringConfig,
                            'calculationModes' => $calculationModes,
                            'categories' => array_keys($readiness['category_summary']),
                        ])

                        @include('government.psychological-tests.partials.attempt-policy-fields', [
                            'policyPrefix' => 'inline-policy',
                            'package' => $test,
                            'scorePolicies' => $scorePolicies,
                        ])

                        <div class="mt-3">
                            <button type="submit" class="btn btn-sm btn-primary">Simpan Aturan &amp; Kebijakan Paket</button>
                        </div>
                    </form>

                    <hr class="my-3">

                    <h3 class="h6 mb-2">Rentang Bobot Soal per Kategori</h3>
                    @if (empty($readiness['category_summary']))
                        <p class="text-muted small mb-0">Belum ada soal untuk dihitung rentang bobotnya.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr>
                                        <th>Kategori</th>
                                        <th class="text-center">Soal</th>
                                        <th class="text-end">Min</th>
                                        <th class="text-end">Maks</th>
                                        <th class="text-end">Status Rentang</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($readiness['category_summary'] as $catName => $catInfo)
                                        <tr>
                                            <td class="fw-semibold">{{ $catName }}</td>
                                            <td class="text-center">{{ $catInfo['question_count'] }}</td>
                                            <td class="text-end">{{ $catInfo['min_score'] }}</td>
                                            <td class="text-end">{{ $catInfo['max_score'] }}</td>
                                            <td class="text-end">
                                                @if ($catInfo['range_valid'])
                                                    <span class="badge bg-success-subtle text-success">Valid (+{{ $catInfo['max_score'] - $catInfo['min_score'] }})</span>
                                                @else
                                                    <span class="badge bg-danger">Rentang 0</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="table-light fw-semibold">
                                    <tr>
                                        <td>Total Keseluruhan</td>
                                        <td class="text-center">{{ $test->questions->count() }}</td>
                                        <td class="text-end">{{ $readiness['total_min_score'] }}</td>
                                        <td class="text-end">{{ $readiness['total_max_score'] }}</td>
                                        <td class="text-end">
                                            @if ($readiness['total_range_valid'])
                                                <span class="badge bg-success">Valid</span>
                                            @else
                                                <span class="badge bg-danger">Tidak Valid</span>
                                            @endif
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Form Tambah Soal Baru --}}
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-header bg-white">
            <h2 class="h6 mb-0">Tambah Soal &amp; Bobot Penilaian Baru</h2>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('government.psychological-tests.questions.store', ['psychologicalTest' => $test->id]) }}" class="row g-3">
                @csrf

                <div class="col-12">
                    <label for="new-question-text" class="form-label fw-semibold">Teks Pertanyaan / Pernyataan Soal <span class="text-danger">*</span></label>
                    <textarea id="new-question-text" name="question_text" rows="2" maxlength="5000" class="form-control @error('question_text') is-invalid @enderror" placeholder="Tuliskan pertanyaan atau studi kasus psikologi kerja..." required>{{ old('question_text') }}</textarea>
                    @error('question_text') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-12 col-md-8">
                    <label for="new-question-category" class="form-label fw-semibold">Kategori Penilaian <span class="text-danger">*</span></label>
                    <input id="new-question-category" type="text" name="category" list="question-category-list" maxlength="50" value="{{ old('category', 'Situasi Kerja') }}" class="form-control @error('category') is-invalid @enderror" required>
                    <datalist id="question-category-list">
                        @foreach ($categorySuggestions as $catSuggestion)
                            <option value="{{ $catSuggestion }}"></option>
                        @endforeach
                    </datalist>
                    @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                <div class="col-12 col-md-4">
                    <label for="new-question-order" class="form-label fw-semibold">Nomor Urut Soal <span class="text-danger">*</span></label>
                    <input id="new-question-order" type="number" name="question_order" value="{{ old('question_order', $nextOrder) }}" class="form-control @error('question_order') is-invalid @enderror" required>
                    @error('question_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>

                @foreach (['a' => ['A', 1], 'b' => ['B', 2], 'c' => ['C', 3], 'd' => ['D', 4]] as $key => [$label, $defaultScore])
                    <div class="col-12 col-md-9">
                        <label for="new-option-{{ $key }}" class="form-label">Pilihan {{ $label }} <span class="text-danger">*</span></label>
                        <input id="new-option-{{ $key }}" type="text" name="option_{{ $key }}" maxlength="255" value="{{ old('option_'.$key) }}" class="form-control @error('option_'.$key) is-invalid @enderror" placeholder="Teks jawaban pilihan {{ $label }}" required>
                        @error('option_'.$key) <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-md-3">
                        <label for="new-score-{{ $key }}" class="form-label">Bobot Skor {{ $label }} <span class="text-danger">*</span></label>
                        <input id="new-score-{{ $key }}" type="number" name="score_{{ $key }}" step="1" value="{{ old('score_'.$key, $defaultScore) }}" class="form-control @error('score_'.$key) is-invalid @enderror" required>
                        @error('score_'.$key) <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                @endforeach

                <div class="col-12">
                    <button type="submit" class="btn btn-primary">+ Tambah Soal ke Paket</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Daftar Soal yang Sudah Ada --}}
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h2 class="h6 mb-0">Daftar Soal dalam Paket ({{ $test->questions->count() }} soal)</h2>
            <span class="small text-muted">Diurutkan berdasarkan nomor urut lalu ID soal</span>
        </div>
        <div class="card-body p-0">
            @forelse ($test->questions as $question)
                <div class="p-3 border-bottom">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <span class="badge bg-dark me-1">Urutan #{{ $question->question_order }}</span>
                            <span class="badge bg-info-subtle text-info-emphasis">{{ $question->category }}</span>
                        </div>
                        <div class="d-flex gap-1">
                            <a href="{{ route('government.psychological-tests.questions.edit', ['psychologicalTest' => $test->id, 'question' => $question->id]) }}" class="btn btn-sm btn-outline-primary">Ubah Soal</a>
                            <form method="POST" action="{{ route('government.psychological-tests.questions.destroy', ['psychologicalTest' => $test->id, 'question' => $question->id]) }}" class="d-inline" onsubmit="return confirm('Hapus soal ini dari paket? Snapshot sesi terdahulu tidak terpengaruh.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                            </form>
                        </div>
                    </div>
                    <p class="fw-semibold mb-2">{{ $question->question_text }}</p>
                    <div class="row g-2 small">
                        @foreach (['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D'] as $optKey => $optLabel)
                            <div class="col-12 col-md-6">
                                <div class="border rounded px-2 py-1 bg-light d-flex justify-content-between align-items-center gap-2">
                                    <span><strong>{{ $optLabel }}.</strong> {{ $question->{"option_{$optKey}"} }}</span>
                                    <span class="badge bg-secondary text-nowrap">Bobot: {{ $question->{"score_{$optKey}"} }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="p-5 text-center text-muted">
                    Belum ada soal dalam paket ini. Gunakan formulir di atas untuk menambahkan soal pertama.
                </div>
            @endforelse
        </div>
    </div>

    {{-- Riwayat Sesi & Hasil Peserta --}}
    <div class="card border-0 shadow-sm mt-4">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h2 class="h6 mb-0">Riwayat Sesi &amp; Hasil Peserta Terbaru</h2>
            <span class="badge bg-light text-dark border">{{ $test->attempts_count }} sesi · {{ $test->results_count }} hasil</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Peserta</th>
                        <th>Status Sesi</th>
                        <th class="text-center">Progres Jawaban</th>
                        <th>Waktu Mulai / Selesai</th>
                        <th>Skor Latihan (1–100)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentAttempts ?? [] as $attemptRow)
                        <tr>
                            <td>
                                <div class="fw-semibold">{{ $attemptRow->jobseekerProfile?->user?->name ?? 'Peserta #'.$attemptRow->jobseeker_profile_id }}</div>
                                <div class="text-muted">{{ $attemptRow->jobseekerProfile?->user?->email ?? '-' }}</div>
                            </td>
                            <td>
                                @if ($attemptRow->submitted_at !== null)
                                    <span class="badge bg-success-subtle text-success">Terkumpul</span>
                                @elseif ($attemptRow->hasExpired())
                                    <span class="badge bg-secondary-subtle text-secondary">Kedaluwarsa</span>
                                @else
                                    <span class="badge bg-primary-subtle text-primary">Sedang Dikerjakan</span>
                                @endif
                            </td>
                            <td class="text-center text-nowrap">
                                {{ $attemptRow->answers_count }} / {{ $attemptRow->questions_count }} soal
                            </td>
                            <td class="text-nowrap">
                                <div>Mulai: {{ $attemptRow->started_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
                                @if ($attemptRow->submitted_at !== null)
                                    <div class="text-muted">Selesai: {{ $attemptRow->submitted_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</div>
                                @endif
                            </td>
                            <td>
                                @if ($attemptRow->result !== null && $attemptRow->result->psychological_test_id === $test->id && $attemptRow->result->jobseeker_profile_id === $attemptRow->jobseeker_profile_id)
                                    @php
                                        $attemptScaleMax = $attemptRow->result->scoring_snapshot['scale_max'] ?? 100;
                                    @endphp
                                    <div class="fw-bold text-primary mb-1">
                                        Total: {{ $attemptRow->result->total_score }} / {{ $attemptScaleMax }}
                                        @if ($attemptRow->result->passed_standard === true)
                                            <span class="badge bg-success ms-2">Memenuhi Standar</span>
                                        @elseif ($attemptRow->result->passed_standard === false)
                                            <span class="badge bg-warning ms-2">Belum Memenuhi Standar</span>
                                        @endif
                                    </div>
                                    @if (is_array($attemptRow->result->category_scores) && count($attemptRow->result->category_scores) > 0)
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach ($attemptRow->result->category_scores as $cat => $score)
                                                <span class="badge bg-light text-dark border">{{ $cat }}: {{ $score }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                @else
                                    <span class="text-muted">Belum tersedia</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-4 text-muted">
                                Belum ada pencari kerja yang mengikuti paket tes psikologi ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
