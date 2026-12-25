@extends('jobseeker.layouts.app')

@section('title', 'Tes Psikologi — siKERJA')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <h1 class="h2 mb-0">Tes Psikologi</h1>
                <a href="{{ route('jobseeker.psychological.result') }}" class="btn btn-outline-primary btn-sm">
                    Riwayat &amp; Hasil Tes
                </a>
            </div>

            @if (($activeAttempt ?? null) !== null)
                <section class="alert alert-primary mb-4" aria-labelledby="active-attempt-title">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <h2 class="h5 alert-heading mb-1" id="active-attempt-title">Sesi tes sedang berlangsung</h2>
                            <p class="mb-1">{{ $activeAttempt->test_title }}</p>
                            <div class="small">
                                Progres tersimpan: <strong>{{ $activeAttempt->answers_count }} dari {{ $activeAttempt->questions_count }} soal</strong>
                                &middot; Berakhir pada {{ $activeAttempt->expiresAt()->copy()->timezone('Asia/Jakarta')->format('H:i') }} WIB
                            </div>
                        </div>
                        <a class="btn btn-primary"
                           href="{{ route('jobseeker.psychological.test', ['attempt' => $activeAttempt->id]) }}">
                            Lanjutkan Sesi Tes
                        </a>
                    </div>
                </section>
            @endif

            @if ($latestSubmission !== null)
                <section class="alert alert-success mb-4" aria-labelledby="test-submission-title">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                        <div>
                            <h2 class="h5 alert-heading mb-1" id="test-submission-title">Tes sudah dikumpulkan</h2>
                            <p class="mb-1">{{ $latestSubmission->test_title }}</p>
                            @if ($latestSubmission->relationLoaded('result')
                                && $latestSubmission->result !== null
                                && $latestSubmission->result->psychological_test_id === $latestSubmission->psychological_test_id)
                                @php
                                    $latestScaleMax = $latestSubmission->result->scoring_snapshot['scale_max'] ?? 100;
                                @endphp
                                <div class="small">
                                    Skor terakhir: <strong>{{ $latestSubmission->result->total_score }} / {{ $latestScaleMax }}</strong>
                                    @if ($latestSubmission->result->passed_standard === true)
                                        &middot; <span class="fw-semibold text-success">Memenuhi Standar</span>
                                    @elseif ($latestSubmission->result->passed_standard === false)
                                        &middot; <span class="fw-semibold text-warning">Belum Memenuhi Standar</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-success btn-sm"
                               href="{{ route('jobseeker.psychological.result') }}">
                                Lihat Hasil &amp; Skor
                            </a>
                            <a class="btn btn-outline-success btn-sm"
                               href="{{ route('jobseeker.psychological.test', ['attempt' => $latestSubmission->id]) }}">
                                Lihat Konfirmasi Pengumpulan
                            </a>
                        </div>
                    </div>
                </section>
            @endif

            @if ($test === null)
                <p class="alert alert-info mb-0" role="status">Belum ada paket tes psikologi yang aktif.</p>
            @else
                <section class="card shadow-sm" aria-labelledby="test-title">
                    <div class="card-body p-4">
                        <h2 class="h4 mb-3" id="test-title">{{ $test->title }}</h2>

                        @if ($test->description)
                            <p class="text-body-secondary">{{ $test->description }}</p>
                        @endif

                        <dl class="row g-3 mb-4">
                            <div class="col-6 col-sm-3">
                                <dt class="small text-body-secondary">Jumlah soal</dt>
                                <dd class="fs-5 mb-0">{{ $test->question_count }} soal</dd>
                            </div>
                            <div class="col-6 col-sm-3">
                                <dt class="small text-body-secondary">Durasi</dt>
                                <dd class="fs-5 mb-0">{{ $test->duration_minutes }} menit</dd>
                            </div>
                            @if (($attemptPolicy ?? null) !== null)
                                <div class="col-6 col-sm-3">
                                    <dt class="small text-body-secondary">Batas percobaan</dt>
                                    <dd class="mb-0 fw-semibold">
                                        @if ($attemptPolicy['max_attempts'] !== null)
                                            {{ $attemptPolicy['completed_attempts'] }} / {{ $attemptPolicy['max_attempts'] }} kali
                                        @else
                                            Tidak dibatasi
                                        @endif
                                    </dd>
                                </div>
                                <div class="col-6 col-sm-3">
                                    <dt class="small text-body-secondary">Skor diakui</dt>
                                    <dd class="mb-0 fw-semibold">{{ $attemptPolicy['recognized_score_policy_label'] }}</dd>
                                    @if ($attemptPolicy['cooldown_days'] !== null)
                                        <div class="small text-body-secondary">Jeda {{ $attemptPolicy['cooldown_days'] }} hari</div>
                                    @endif
                                </div>
                            @endif
                        </dl>

                        @if ((int) $test->question_count === 0)
                            <p class="alert alert-warning mb-0" role="status">Paket tes aktif belum memiliki soal.</p>
                        @else
                            <div class="alert alert-info mb-0">
                                <h3 class="h6">Petunjuk Pengerjaan</h3>
                                <ol class="mb-0 ps-3">
                                    <li>Baca setiap soal dan pilihan jawaban dengan cermat.</li>
                                    <li>Pilih satu jawaban yang paling sesuai untuk setiap soal.</li>
                                    <li>Selesaikan semua soal dalam durasi yang ditetapkan.</li>
                                </ol>
                            </div>

                            @if (($configurationNotice ?? null) !== null)
                                <div class="alert alert-warning mt-3 mb-0 small" role="status">
                                    {{ $configurationNotice }}
                                </div>
                            @endif

                            @if (($attemptPolicy ?? null) !== null && ! $attemptPolicy['allowed'] && ($activeAttempt ?? null) === null)
                                <div class="alert alert-warning mt-3 mb-0 small" role="status">
                                    {{ $attemptPolicy['reason'] }}
                                </div>
                            @else
                                <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                                    <button type="button" class="btn btn-primary" disabled
                                            data-test-start="{{ route('jobseeker.psychological.attempts.store') }}">
                                        Mulai Tes
                                    </button>
                                    @if (($activeAttempt ?? null) !== null)
                                        <a href="{{ route('jobseeker.psychological.test', ['attempt' => $activeAttempt->id]) }}"
                                           class="btn btn-outline-primary">
                                            Buka Sesi Aktif
                                        </a>
                                    @endif
                                </div>
                                <p id="test-start-status" class="mt-2 mb-0 small text-danger" role="status"></p>
                                <noscript><p class="mt-2 mb-0">Aktifkan JavaScript untuk memulai tes.</p></noscript>
                            @endif
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/psychological-test.js') }}" defer></script>
@endpush
