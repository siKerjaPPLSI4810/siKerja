@extends('government.layouts.app')

@section('title', 'Kelola Soal & Penilaian: '.$test->title.' - SIkERJA')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="{{ route('government.psychological-tests.index') }}" class="btn btn-sm btn-outline-secondary">&larr; Kembali ke Daftar Paket Tes</a>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('government.psychological-tests.edit', ['psychologicalTest' => $test->id]) }}" class="btn btn-sm btn-outline-primary">Ubah Konfigurasi &amp; Aturan Penilaian</a>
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
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge bg-primary-subtle text-primary">PBI 3.3.3</span>
                        @if ($test->is_active)
                            <span class="badge bg-success">Aktif</span>
                        @else
                            <span class="badge bg-secondary">Nonaktif</span>
                        @endif
                        @if ($isServedInPbi131)
                            <span class="badge bg-primary">Paket Utama PBI 1.3.1</span>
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
                    <div>Riwayat: {{ $test->attempts_count }} sesi · {{ $test->results_count }} hasil</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        {{-- Panel Checklist Kesiapan Integrasi PBI 1.3.1 --}}
        <div class="col-12 col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h2 class="h6 mb-0">Validasi Kesiapan Integrasi PBI 1.3.1</h2>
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
                    <p class="small text-muted mb-3">
                        Rumus versi <code>practice-min-max-v1</code> menormalisasi skor ke rentang <strong>1–100</strong> (pembulatan <em>half-up</em>) per kategori dan keseluruhan. Setiap kategori wajib memiliki <strong>skor maksimum &gt; skor minimum</strong>.
                    </p>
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
@endsection
