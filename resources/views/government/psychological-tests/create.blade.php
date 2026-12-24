@extends('government.layouts.app')

@section('title', 'Buat Paket Tes Psikologi - SIkERJA')

@section('content')
    <div class="mb-3">
        <a href="{{ route('government.psychological-tests.index') }}" class="btn btn-sm btn-outline-secondary">&larr; Kembali ke Daftar Paket Tes</a>
    </div>

    <div class="row justify-content-center">
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <h1 class="h5 mb-0">Buat Paket Tes Psikologi Standar Pemerintah</h1>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('government.psychological-tests.store') }}">
                        @csrf

                        <div class="mb-3">
                            <label for="test-title" class="form-label fw-semibold">Judul Paket Tes <span class="text-danger">*</span></label>
                            <input id="test-title" type="text" name="title" maxlength="255" value="{{ old('title') }}" class="form-control @error('title') is-invalid @enderror" placeholder="Contoh: Tes Psikologi Standar Kemnaker - Paket A" required>
                            @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="mb-3">
                            <label for="test-description" class="form-label fw-semibold">Deskripsi &amp; Petunjuk Ringkas</label>
                            <textarea id="test-description" name="description" rows="3" maxlength="5000" class="form-control @error('description') is-invalid @enderror" placeholder="Jelaskan tujuan paket tes psikologi standar ini untuk pencari kerja...">{{ old('description') }}</textarea>
                            @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-4">
                                <label for="test-duration" class="form-label fw-semibold">Durasi (Menit) <span class="text-danger">*</span></label>
                                <input id="test-duration" type="number" name="duration_minutes" min="1" max="1440" value="{{ old('duration_minutes', 30) }}" class="form-control @error('duration_minutes') is-invalid @enderror" required>
                                @error('duration_minutes') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>

                            <div class="col-12 col-md-8">
                                <label for="test-scoring-version" class="form-label fw-semibold">Versi Aturan Penilaian</label>
                                <select id="test-scoring-version" name="scoring_version" class="form-select @error('scoring_version') is-invalid @enderror">
                                    <option value="">-- Belum ditetapkan (paket belum dapat memulai sesi baru) --</option>
                                    @foreach ($supportedVersions as $versionKey => $versionLabel)
                                        <option value="{{ $versionKey }}" @selected(old('scoring_version') === $versionKey)>{{ $versionLabel }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Pilih aturan tetap atau pilih <code>admin-configurable-v1</code> untuk mengatur metode hitung, skala skor, dan ambang standar sendiri.</div>
                                @error('scoring_version') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>

                        @include('government.psychological-tests.partials.scoring-config-fields', [
                            'selectId' => 'test-scoring-version',
                            'panelId' => 'create-scoring-panel',
                            'currentVersion' => '',
                            'scoringConfig' => $scoringConfig,
                            'calculationModes' => $calculationModes,
                        ])

                        @include('government.psychological-tests.partials.attempt-policy-fields', [
                            'policyPrefix' => 'create-policy',
                            'durationInputId' => 'test-duration',
                            'package' => null,
                            'scorePolicies' => $scorePolicies,
                        ])

                        <div class="form-check form-switch mt-4 mb-4">
                            <input id="test-is-active" type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', false))>
                            <label for="test-is-active" class="form-check-label">Aktifkan paket tes ini</label>
                            <div class="form-text">Mengaktifkan paket tidak otomatis mengisi versi penilaian. Pastikan soal dan versi penilaian lengkap sebelum dipakai peserta.</div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Simpan Paket Tes</button>
                            <a href="{{ route('government.psychological-tests.index') }}" class="btn btn-outline-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
