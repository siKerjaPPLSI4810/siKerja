@extends('jobseeker.layouts.app')

@section('title', 'Pengerjaan Tes Psikologi — siKERJA')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8" id="test-attempt"
             data-questions-url="{{ route('jobseeker.psychological.attempts.questions', $attempt) }}"
             data-answer-url="{{ route('jobseeker.psychological.attempts.answers.update', [$attempt, 'QUESTION_ID']) }}"
             data-submit-url="{{ route('jobseeker.psychological.attempts.submit', $attempt) }}"
             data-expires-at="{{ $attempt->expiresAt()->getTimestampMs() }}"
             data-server-time="{{ now()->getTimestampMs() }}">
            <a href="{{ route('jobseeker.psychological.test') }}" class="d-inline-block mb-3">&larr; Petunjuk tes</a>
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
                <h1 class="h2 mb-0">{{ $attempt->test_title }}</h1>
                <div class="bg-primary text-white rounded px-3 py-2 text-center">
                    <div class="small">Sisa waktu</div>
                    <div class="fw-bold font-monospace" id="test-time" role="timer" aria-live="off">--:--</div>
                </div>
            </div>

            <p id="test-status" role="status" class="mb-3">Memuat soal…</p>
            <button type="button" class="btn btn-outline-primary mb-3" id="test-reload" hidden>Coba Muat Lagi</button>
            <noscript><p>Aktifkan JavaScript untuk mengerjakan tes.</p></noscript>

            <section class="card shadow-sm" id="test-question-card" hidden aria-labelledby="test-question-text">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
                        <span class="fw-semibold" id="test-question-number"></span>
                        <span class="text-body-secondary" id="test-progress-text"></span>
                    </div>
                    <progress class="w-100 mb-3" id="test-progress" aria-label="Progres jawaban tersimpan"></progress>

                    <div id="test-question-nav" class="d-flex flex-wrap gap-1 mb-4" aria-label="Navigasi nomor soal"></div>

                    <fieldset id="test-choices" class="mb-4">
                        <legend id="test-question-text" class="h5" tabindex="-1"></legend>
                        <p id="test-category" class="small text-body-secondary"></p>
                        <div id="test-options"></div>
                    </fieldset>
                    <div class="d-flex justify-content-between gap-2">
                        <button type="button" class="btn btn-outline-primary" id="test-previous">Sebelumnya</button>
                        <button type="button" class="btn btn-primary" id="test-next">Selanjutnya</button>
                        <button type="button" class="btn btn-primary" id="test-submit" hidden>Selesaikan Tes</button>
                    </div>
                </div>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/psychological-test.js') }}" defer></script>
@endpush
