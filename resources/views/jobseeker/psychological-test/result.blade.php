@extends('jobseeker.layouts.app')

@section('title', 'Hasil Tes Psikologi — siKERJA')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <h1 class="h2 mb-4">Hasil Tes Psikologi</h1>

            @if ($submissions === null || $submissions->total() === 0)
                <div class="card shadow-sm">
                    <div class="card-body p-4">
                        <p class="mb-3">Anda belum mengumpulkan tes psikologi.</p>
                        <a class="btn btn-primary" href="{{ route('jobseeker.psychological.test') }}">Buka Tes Psikologi</a>
                    </div>
                </div>
            @elseif ($submissions->isEmpty())
                <p>Halaman riwayat ini tidak tersedia.</p>
                <a href="{{ route('jobseeker.psychological.result') }}">Kembali ke awal riwayat</a>
            @else
                @foreach ($submissions as $submission)
                    <section class="card shadow-sm mb-3" aria-labelledby="result-package-{{ $submission->id }}">
                        <div class="card-body p-4">
                            @php
                                $isRecognizedAttempt = isset($recognizedAttemptIds[$submission->psychological_test_id])
                                    && $recognizedAttemptIds[$submission->psychological_test_id] === $submission->id;
                                $scorePolicyLabel = \App\Services\PsychologicalTestPolicyService::policyLabel(
                                    $submission->relationLoaded('test') ? $submission->test?->recognized_score_policy : null
                                );
                            @endphp
                            <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-3">
                                <h2 class="h4 mb-0" id="result-package-{{ $submission->id }}">{{ $submission->test_title }}</h2>
                                @if ($isRecognizedAttempt)
                                    <span class="small fw-semibold text-primary">Skor Diakui ({{ $scorePolicyLabel }})</span>
                                @endif
                            </div>
                            <dl class="mb-3">
                                <dt class="small text-body-secondary">Waktu pengumpulan</dt>
                                <dd class="mb-0">
                                    <time datetime="{{ $submission->submitted_at->toIso8601String() }}">
                                        {{ $submission->submitted_at->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMMM YYYY, HH:mm') }} WIB
                                    </time>
                                </dd>
                            </dl>
                            @if ($submission->assessment_available)
                                <p class="text-success">Hasil penilaian tersedia.</p>
                                @if (in_array($submission->scoring_version, [
                                        \App\Services\PsychologicalTestPracticeScoring::VERSION,
                                        \App\Services\PsychologicalTestConfigurableScoring::VERSION,
                                    ], true)
                                    && $submission->relationLoaded('result')
                                    && $submission->result?->psychological_test_id === $submission->psychological_test_id)
                                    @php
                                        $isConfigurable = $submission->scoring_version === \App\Services\PsychologicalTestConfigurableScoring::VERSION;
                                        $scaleMax = $submission->result->scoring_snapshot['scale_max'] ?? 100;
                                    @endphp
                                    @if ($isConfigurable)
                                        <p class="small text-body-secondary mb-1">
                                            {{ $submission->result->assessment_summary ?? 'Penilaian berdasarkan aturan konfigurasi admin pemerintah.' }}
                                        </p>
                                        @if ($submission->result->passed_standard === true)
                                            <p class="small fw-semibold text-success mb-2">Status: Memenuhi Standar</p>
                                        @elseif ($submission->result->passed_standard === false)
                                            <p class="small fw-semibold text-warning mb-2">Status: Belum Memenuhi Standar</p>
                                        @endif
                                    @else
                                        <p class="small text-body-secondary">Skor latihan internal siKERJA (skala 1–100).</p>
                                        <p class="small text-body-secondary">Skor ini belum divalidasi pemerintah sebagai hasil asesmen psikologi.</p>
                                    @endif
                                    <dl>
                                        <dt>Skor total</dt>
                                        <dd>{{ $submission->result->total_score }} / {{ $scaleMax }}</dd>
                                        @foreach ($submission->result->category_scores ?? [] as $category => $score)
                                            <dt>{{ $category }}</dt>
                                            <dd>{{ $score }} / {{ $scaleMax }}</dd>
                                        @endforeach
                                    </dl>
                                @endif
                            @else
                                <p class="text-body-secondary">Hasil penilaian belum tersedia.</p>
                            @endif
                            <a class="btn btn-outline-primary"
                               href="{{ route('jobseeker.psychological.test', ['attempt' => $submission->id]) }}">
                                Lihat Konfirmasi Pengumpulan
                            </a>
                        </div>
                    </section>
                @endforeach

                {{ $submissions->links('pagination::bootstrap-5') }}
            @endif
        </div>
    </div>
@endsection
