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
                            <h2 class="h4 mb-3" id="result-package-{{ $submission->id }}">{{ $submission->test_title }}</h2>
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
                                @if ($submission->scoring_version === \App\Services\PsychologicalTestPracticeScoring::VERSION
                                    && $submission->relationLoaded('result')
                                    && $submission->result?->psychological_test_id === $submission->psychological_test_id)
                                    <p class="small text-body-secondary">Skor latihan internal siKERJA (skala 1–100).</p>
                                    <p class="small text-body-secondary">Skor ini belum divalidasi pemerintah sebagai hasil asesmen psikologi.</p>
                                    <dl>
                                        <dt>Skor total</dt>
                                        <dd>{{ $submission->result->total_score }} / 100</dd>
                                        @foreach ($submission->result->category_scores ?? [] as $category => $score)
                                            <dt>{{ $category }}</dt>
                                            <dd>{{ $score }} / 100</dd>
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
