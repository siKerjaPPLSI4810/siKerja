@extends('jobseeker.layouts.app')

@section('title', 'Tes Psikologi — siKERJA')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <h1 class="h2 mb-4">Tes Psikologi</h1>

            @if ($latestSubmission !== null)
                <section class="alert alert-success mb-4" aria-labelledby="test-submission-title">
                    <h2 class="h5 alert-heading" id="test-submission-title">Tes sudah dikumpulkan</h2>
                    <p>{{ $latestSubmission->test_title }}</p>
                    <a class="btn btn-outline-success"
                       href="{{ route('jobseeker.psychological.test', ['attempt' => $latestSubmission->id]) }}">
                        Lihat Konfirmasi Pengumpulan
                    </a>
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
                            <div class="col-6">
                                <dt class="small text-body-secondary">Jumlah soal</dt>
                                <dd class="fs-5 mb-0">{{ $test->question_count }} soal</dd>
                            </div>
                            <div class="col-6">
                                <dt class="small text-body-secondary">Durasi</dt>
                                <dd class="fs-5 mb-0">{{ $test->duration_minutes }} menit</dd>
                            </div>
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
                        @endif
                        @if ((int) $test->question_count > 0)
                            <button type="button" class="btn btn-primary mt-3" disabled
                                    data-test-start="{{ route('jobseeker.psychological.attempts.store') }}">
                                Mulai Tes
                            </button>
                            <p id="test-start-status" class="mt-2 mb-0" role="status"></p>
                            <noscript><p class="mt-2 mb-0">Aktifkan JavaScript untuk memulai tes.</p></noscript>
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
