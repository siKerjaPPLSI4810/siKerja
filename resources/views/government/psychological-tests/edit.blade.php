@extends('government.layouts.app')

@section('title', 'Ubah Konfigurasi Paket Tes - SIkERJA')

@section('content')
    <div class="mb-3">
        <a href="{{ route('government.psychological-tests.show', ['psychologicalTest' => $test->id]) }}" class="btn btn-sm btn-outline-secondary">&larr; Kembali ke Detail Paket Tes</a>
    </div>

    <div class="row justify-content-center">
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h1 class="h5 mb-0">Ubah Konfigurasi &amp; Aturan Penilaian Paket Tes</h1>
                </div>
                <div class="card-body">
                    <div class="alert alert-info small">
                        Perubahan konfigurasi hanya berlaku untuk <strong>sesi tes baru</strong>. Sesi yang sedang dikerjakan maupun hasil terdahulu tetap aman dan tidak berubah.
                    </div>

                    <form method="POST" action="{{ route('government.psychological-tests.update', ['psychologicalTest' => $test->id]) }}">
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <label for="test-title" class="form-label fw-semibold">Judul Paket Tes <span class="text-danger">*</span></label>
                            <input id="test-title" type="text" name="title" maxlength="255" value="{{ old('title', $test->title) }}" class="form-control @error('title') is-invalid @enderror" required>
                            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="test-description" class="form-label fw-semibold">Deskripsi &amp; Petunjuk Ringkas</label>
                            <textarea id="test-description" name="description" rows="3" maxlength="5000" class="form-control @error('description') is-invalid @enderror">{{ old('description', $test->description) }}</textarea>
                            @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-4">
                                <label for="test-duration" class="form-label fw-semibold">Durasi (Menit) <span class="text-danger">*</span></label>
                                <input id="test-duration" type="number" name="duration_minutes" min="1" max="1440" value="{{ old('duration_minutes', $test->duration_minutes) }}" class="form-control @error('duration_minutes') is-invalid @enderror" required>
                                @error('duration_minutes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="col-12 col-md-8">
                                <label for="test-scoring-version" class="form-label fw-semibold">Versi Aturan Penilaian</label>
                                <select id="test-scoring-version" name="scoring_version" class="form-select @error('scoring_version') is-invalid @enderror">
                                    <option value="">-- Belum ditetapkan (tolak sesi baru) --</option>
                                    @foreach ($supportedVersions as $versionKey => $versionLabel)
                                        <option value="{{ $versionKey }}" @selected(old('scoring_version', $test->scoring_version) === $versionKey)>{{ $versionLabel }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Anda dapat mengganti aturan penilaian atau mengatur parameter kustom untuk sesi baru.</div>
                                @error('scoring_version') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        @include('government.psychological-tests.partials.scoring-config-fields', [
                            'selectId' => 'test-scoring-version',
                            'panelId' => 'edit-scoring-panel',
                            'currentVersion' => $test->scoring_version,
                            'scoringConfig' => $scoringConfig,
                            'calculationModes' => $calculationModes,
                        ])

                        @include('government.psychological-tests.partials.attempt-policy-fields', [
                            'policyPrefix' => 'edit-policy',
                            'durationInputId' => 'test-duration',
                            'package' => $test,
                            'scorePolicies' => $scorePolicies,
                        ])

                        <div class="form-check form-switch mt-4 mb-4">
                            <input id="test-is-active" type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $test->is_active))>
                            <label for="test-is-active" class="form-check-label">Aktifkan paket untuk peserta tes</label>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                            <a href="{{ route('government.psychological-tests.show', ['psychologicalTest' => $test->id]) }}" class="btn btn-outline-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
