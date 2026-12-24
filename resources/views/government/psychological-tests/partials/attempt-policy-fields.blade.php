@php
    $policyPrefix = $policyPrefix ?? 'policy';
    $pkg = $package ?? null;
    $durationInputId = $durationInputId ?? null;
    $currentMaxAttempts = old('max_attempts', $pkg?->max_attempts ?? '');
    $currentCooldown = old('cooldown_days', $pkg?->cooldown_days ?? '');
    $currentScorePolicy = old('recognized_score_policy', $pkg?->recognized_score_policy ?? \App\Services\PsychologicalTestPolicyService::SCORE_POLICY_LATEST);
    $currentMinQ = old('min_questions_per_package', $pkg?->min_questions_per_package ?? '');
    $currentMaxQ = old('max_questions_per_package', $pkg?->max_questions_per_package ?? '');
    $currentMinPerCat = old('min_questions_per_category', $pkg?->min_questions_per_category ?? '');
@endphp

<div class="border rounded p-3 bg-light mt-3" id="{{ $policyPrefix }}-section">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <div class="fw-semibold small">Pengaturan Target Soal, Batas Percobaan &amp; Skor Diakui</div>
            <p class="small text-muted mb-0">
                Seluruh batas di bawah dapat Anda atur bebas sesuai kebutuhan paket (kosongkan jika tidak ingin membatasi).
            </p>
        </div>
        <div class="d-flex flex-wrap gap-1">
            <button type="button" class="btn btn-sm btn-outline-secondary {{ $policyPrefix }}-preset-btn"
                    data-preset="standard">
                Isi Standar (24–36 soal)
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary {{ $policyPrefix }}-preset-btn"
                    data-preset="demo">
                Isi Demo (6–12 soal)
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary {{ $policyPrefix }}-preset-btn"
                    data-preset="free">
                Kosongkan Batas
            </button>
        </div>
    </div>

    <div class="row g-3 mt-1">
        <div class="col-6 col-md-4">
            <label for="{{ $policyPrefix }}-min-q" class="form-label">Min. Soal per Paket</label>
            <input
                id="{{ $policyPrefix }}-min-q"
                type="number"
                name="min_questions_per_package"
                min="1"
                max="500"
                step="1"
                value="{{ $currentMinQ }}"
                class="form-control form-control-sm @error('min_questions_per_package') is-invalid @enderror"
                placeholder="Misal: 24 atau 6"
            >
            @error('min_questions_per_package') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-6 col-md-4">
            <label for="{{ $policyPrefix }}-max-q" class="form-label">Maks. Soal per Paket</label>
            <input
                id="{{ $policyPrefix }}-max-q"
                type="number"
                name="max_questions_per_package"
                min="1"
                max="500"
                step="1"
                value="{{ $currentMaxQ }}"
                class="form-control form-control-sm @error('max_questions_per_package') is-invalid @enderror"
                placeholder="Misal: 36 atau 12"
            >
            @error('max_questions_per_package') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-12 col-md-4">
            <label for="{{ $policyPrefix }}-min-cat" class="form-label">Min. Soal per Kategori</label>
            <input
                id="{{ $policyPrefix }}-min-cat"
                type="number"
                name="min_questions_per_category"
                min="1"
                max="200"
                step="1"
                value="{{ $currentMinPerCat }}"
                class="form-control form-control-sm @error('min_questions_per_category') is-invalid @enderror"
                placeholder="Misal: 4 atau 2"
            >
            @error('min_questions_per_category') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-6 col-md-4">
            <label for="{{ $policyPrefix }}-max-attempts" class="form-label">Batas Percobaan / Peserta</label>
            <input
                id="{{ $policyPrefix }}-max-attempts"
                type="number"
                name="max_attempts"
                min="1"
                max="100"
                step="1"
                value="{{ $currentMaxAttempts }}"
                class="form-control form-control-sm @error('max_attempts') is-invalid @enderror"
                placeholder="Kosong = tanpa batas"
            >
            <div class="form-text">Disarankan 2–3 kali per paket.</div>
            @error('max_attempts') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-6 col-md-4">
            <label for="{{ $policyPrefix }}-cooldown" class="form-label">Masa Tunggu / Cooldown (Hari)</label>
            <input
                id="{{ $policyPrefix }}-cooldown"
                type="number"
                name="cooldown_days"
                min="0"
                max="365"
                step="1"
                value="{{ $currentCooldown }}"
                class="form-control form-control-sm @error('cooldown_days') is-invalid @enderror"
                placeholder="0 / kosong = tanpa jeda"
            >
            <div class="form-text">Disarankan 7–30 hari antar-percobaan.</div>
            @error('cooldown_days') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>

        <div class="col-12 col-md-4">
            <label for="{{ $policyPrefix }}-score-policy" class="form-label">Skor yang Diakui</label>
            <select
                id="{{ $policyPrefix }}-score-policy"
                name="recognized_score_policy"
                class="form-select form-select-sm @error('recognized_score_policy') is-invalid @enderror"
            >
                @foreach ($scorePolicies as $policyKey => $policyLabel)
                    <option value="{{ $policyKey }}" @selected($currentScorePolicy === $policyKey)>
                        {{ $policyLabel }}
                    </option>
                @endforeach
            </select>
            @error('recognized_score_policy') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const prefix = '{{ $policyPrefix }}';
    const durationId = '{{ $durationInputId ?? '' }}';
    const presets = {
        standard: { minQ: 24, maxQ: 36, minCat: 4, maxAttempts: 3, cooldown: 14, policy: 'latest', duration: 30 },
        demo: { minQ: 6, maxQ: 12, minCat: 2, maxAttempts: 3, cooldown: 7, policy: 'latest', duration: 15 },
        free: { minQ: '', maxQ: '', minCat: '', maxAttempts: '', cooldown: '', policy: 'latest', duration: null }
    };

    document.querySelectorAll('.' + prefix + '-preset-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const p = presets[btn.dataset.preset];
            if (!p) return;

            const setVal = function (id, value) {
                const el = document.getElementById(id);
                if (el && value !== null) el.value = value;
            };

            setVal(prefix + '-min-q', p.minQ);
            setVal(prefix + '-max-q', p.maxQ);
            setVal(prefix + '-min-cat', p.minCat);
            setVal(prefix + '-max-attempts', p.maxAttempts);
            setVal(prefix + '-cooldown', p.cooldown);
            setVal(prefix + '-score-policy', p.policy);
            if (durationId && p.duration !== null) {
                setVal(durationId, p.duration);
            }
        });
    });
});
</script>
@endpush
