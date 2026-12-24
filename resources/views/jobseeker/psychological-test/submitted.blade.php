@extends('jobseeker.layouts.app')

@section('title', 'Jawaban Tes Terkumpul — siKERJA')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <section class="card shadow-sm" aria-labelledby="submitted-title">
                <div class="card-body p-4">
                    <p class="small fw-semibold text-success mb-1">Terkumpul &amp; Terkunci</p>
                    <h1 class="h3 mb-2" id="submitted-title">Jawaban tes sudah dikumpulkan</h1>
                    <p class="mb-3">Seluruh jawaban untuk <strong>{{ $attempt->test_title }}</strong> telah diterima dan dikunci.</p>

                    @if ($attempt->submitted_at !== null)
                        <p class="small text-body-secondary mb-3">
                            Waktu pengumpulan:
                            <time datetime="{{ $attempt->submitted_at->toIso8601String() }}">
                                {{ $attempt->submitted_at->copy()->timezone('Asia/Jakarta')->locale('id')->isoFormat('D MMMM YYYY, HH:mm') }} WIB
                            </time>
                        </p>
                    @endif

                    @if (($assessmentAvailable ?? false) && ($practiceResult ?? null) !== null)
                        @php
                            $isConfigurable = $practiceResult->scoring_version === \App\Services\PsychologicalTestConfigurableScoring::VERSION;
                            $scaleMax = $practiceResult->scoring_snapshot['scale_max'] ?? 100;
                        @endphp
                        <div class="border rounded p-3 bg-light mb-4">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <span class="fw-semibold">{{ $isConfigurable ? ($practiceResult->scoring_snapshot['rule_label'] ?? 'Ringkasan Skor Penilaian') : 'Ringkasan Skor Latihan' }}</span>
                                <span class="fs-5 fw-bold text-primary">{{ $practiceResult->total_score }} / {{ $scaleMax }}</span>
                            </div>
                            @if ($isConfigurable)
                                <p class="small text-body-secondary mb-2">
                                    {{ $practiceResult->assessment_summary }}
                                </p>
                                @if ($practiceResult->passed_standard === true)
                                    <p class="small fw-semibold text-success mb-2">Status: Memenuhi Standar</p>
                                @elseif ($practiceResult->passed_standard === false)
                                    <p class="small fw-semibold text-warning mb-2">Status: Belum Memenuhi Standar</p>
                                @endif
                            @else
                                <p class="small text-body-secondary mb-2">
                                    Skor latihan internal siKERJA (skala 1–100). Skor ini belum divalidasi pemerintah sebagai hasil asesmen psikologi.
                                </p>
                            @endif
                            @if (is_array($practiceResult->category_scores) && count($practiceResult->category_scores) > 0)
                                <div class="row g-2 small">
                                    @foreach ($practiceResult->category_scores as $category => $score)
                                        <div class="col-sm-6">
                                            <div class="d-flex justify-content-between border rounded bg-white px-2 py-1">
                                                <span>{{ $category }}</span>
                                                <strong>{{ $score }} / {{ $scaleMax }}</strong>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('jobseeker.psychological.result') }}" class="btn btn-primary">
                            Lihat Riwayat &amp; Hasil Tes
                        </a>
                        <a href="{{ route('jobseeker.psychological.test') }}" class="btn btn-outline-primary">
                            Kembali ke Tes Psikologi
                        </a>
                        <a href="{{ route('jobseeker.profile.index') }}" class="btn btn-outline-secondary">
                            Kembali ke Profil
                        </a>
                    </div>
                </div>
            </section>
        </div>
    </div>
@endsection
