@php
    $selectedVersion = old('scoring_version', $currentVersion ?? '');
    $isConfigurableSelected = $selectedVersion === \App\Services\PsychologicalTestConfigurableScoring::VERSION;
    $cfg = $scoringConfig ?? \App\Services\PsychologicalTestConfigurableScoring::defaults();
    $panelId = $panelId ?? 'custom-scoring-panel';
    $selectId = $selectId ?? 'test-scoring-version';
    $categories = $categories ?? [];
@endphp

<div id="{{ $panelId }}" class="border rounded p-3 bg-light mt-3 {{ $isConfigurableSelected ? '' : 'd-none' }}">
    <div class="fw-semibold small mb-1">Pengaturan Aturan Penilaian Kustom</div>
    <p class="small text-muted mb-3">
        Admin dapat menyesuaikan nama aturan, metode perhitungan, rentang skala skor, ambang batas standar (opsional), serta bobot antar-kategori. Perubahan hanya berlaku untuk sesi baru.
    </p>

    <div class="row g-3">
        <div class="col-12 col-md-6">
            <label for="{{ $panelId }}-label" class="form-label">Nama / Label Aturan Penilaian</label>
            <input
                id="{{ $panelId }}-label"
                type="text"
                name="scoring_rule_label"
                maxlength="120"
                value="{{ old('scoring_rule_label', $cfg['rule_label'] ?? 'Aturan Penilaian Kustom Admin') }}"
                class="form-control form-control-sm @error('scoring_rule_label') is-invalid @enderror"
                placeholder="Contoh: Standar Penilaian Kemnaker 2026"
            >
            @error('scoring_rule_label') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-12 col-md-6">
            <label for="{{ $panelId }}-mode" class="form-label">Metode Perhitungan Skor</label>
            <select
                id="{{ $panelId }}-mode"
                name="scoring_calculation_mode"
                class="form-select form-select-sm @error('scoring_calculation_mode') is-invalid @enderror"
            >
                @foreach ($calculationModes as $modeKey => $modeLabel)
                    <option value="{{ $modeKey }}" @selected(old('scoring_calculation_mode', $cfg['calculation_mode'] ?? 'min_max') === $modeKey)>
                        {{ $modeLabel }}
                    </option>
                @endforeach
            </select>
            @error('scoring_calculation_mode') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-6 col-md-4">
            <label for="{{ $panelId }}-min" class="form-label">Skala Skor Minimum</label>
            <input
                id="{{ $panelId }}-min"
                type="number"
                name="scoring_scale_min"
                min="0"
                max="9999"
                step="1"
                value="{{ old('scoring_scale_min', $cfg['scale_min'] ?? 1) }}"
                class="form-control form-control-sm @error('scoring_scale_min') is-invalid @enderror"
            >
            @error('scoring_scale_min') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-6 col-md-4">
            <label for="{{ $panelId }}-max" class="form-label">Skala Skor Maksimum</label>
            <input
                id="{{ $panelId }}-max"
                type="number"
                name="scoring_scale_max"
                min="1"
                max="10000"
                step="1"
                value="{{ old('scoring_scale_max', $cfg['scale_max'] ?? 100) }}"
                class="form-control form-control-sm @error('scoring_scale_max') is-invalid @enderror"
            >
            @error('scoring_scale_max') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-12 col-md-4">
            <label for="{{ $panelId }}-passing" class="form-label">Ambang Standar (Opsional)</label>
            <input
                id="{{ $panelId }}-passing"
                type="number"
                name="scoring_passing_score"
                min="0"
                max="10000"
                step="1"
                value="{{ old('scoring_passing_score', $cfg['passing_score'] ?? '') }}"
                class="form-control form-control-sm @error('scoring_passing_score') is-invalid @enderror"
                placeholder="Kosongkan jika tanpa ambang"
            >
            @error('scoring_passing_score') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        @if (! empty($categories))
            <div class="col-12">
                <div class="form-label mb-1">Bobot Relatif per Kategori (Opsional, 1–100)</div>
                <div class="form-text mt-0 mb-2">
                    Jika diisi, skor total dihitung dari rata-rata tertimbang antar-kategori. Biarkan kosong untuk bobot seimbang (1).
                </div>
                <div class="row g-2">
                    @foreach ($categories as $catName)
                        @php
                            $existingWeight = old('scoring_category_weights.'.$catName, $cfg['category_weights'][$catName] ?? '');
                        @endphp
                        <div class="col-12 col-sm-6 col-md-4">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text text-truncate" style="max-width: 68%;" title="{{ $catName }}">{{ $catName }}</span>
                                <input
                                    type="number"
                                    name="scoring_category_weights[{{ $catName }}]"
                                    min="1"
                                    max="100"
                                    step="1"
                                    value="{{ $existingWeight }}"
                                    class="form-control"
                                    placeholder="1"
                                    aria-label="Bobot kategori {{ $catName }}"
                                >
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selectEl = document.getElementById('{{ $selectId }}');
    const panelEl = document.getElementById('{{ $panelId }}');
    const targetVersion = '{{ \App\Services\PsychologicalTestConfigurableScoring::VERSION }}';

    if (selectEl && panelEl) {
        const syncVisibility = function () {
            panelEl.classList.toggle('d-none', selectEl.value !== targetVersion);
        };
        selectEl.addEventListener('change', syncVisibility);
        syncVisibility();
    }
});
</script>
@endpush
