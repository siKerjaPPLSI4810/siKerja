@extends('jobseeker.layouts.app')

@section('title', 'Jawaban Tes Terkumpul — siKERJA')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <section class="card shadow-sm" aria-labelledby="submitted-title">
                <div class="card-body p-4">
                    <h1 class="h3" id="submitted-title">Jawaban tes sudah dikumpulkan</h1>
                    <p>Seluruh jawaban untuk {{ $attempt->test_title }} telah diterima dan dikunci.</p>
                    <a href="{{ route('jobseeker.profile.index') }}" class="btn btn-primary">Kembali ke Profil</a>
                </div>
            </section>
        </div>
    </div>
@endsection
