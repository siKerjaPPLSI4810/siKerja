@extends('government.layouts.app')

@section('title', 'Ubah Soal Tes Psikologi - SIkERJA')

@section('content')
    <div class="mb-3">
        <a href="{{ route('government.psychological-tests.show', ['psychologicalTest' => $test->id]) }}" class="btn btn-sm btn-outline-secondary">&larr; Kembali ke Paket: {{ $test->title }}</a>
    </div>

    <div class="row justify-content-center">
        <div class="col-12 col-lg-9">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white">
                    <span class="badge bg-primary-subtle text-primary mb-1">PBI 3.3.3</span>
                    <h1 class="h5 mb-0">Ubah Butir Soal &amp; Bobot Penilaian</h1>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('government.psychological-tests.questions.update', ['psychologicalTest' => $test->id, 'question' => $question->id]) }}" class="row g-3">
                        @csrf
                        @method('PUT')

                        <div class="col-12">
                            <label for="edit-question-text" class="form-label fw-semibold">Teks Pertanyaan / Pernyataan Soal <span class="text-danger">*</span></label>
                            <textarea id="edit-question-text" name="question_text" rows="3" maxlength="5000" class="form-control @error('question_text') is-invalid @enderror" required>{{ old('question_text', $question->question_text) }}</textarea>
                            @error('question_text') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-12 col-md-8">
                            <label for="edit-question-category" class="form-label fw-semibold">Kategori Penilaian <span class="text-danger">*</span></label>
                            <input id="edit-question-category" type="text" name="category" list="edit-category-list" maxlength="50" value="{{ old('category', $question->category) }}" class="form-control @error('category') is-invalid @enderror" required>
                            <datalist id="edit-category-list">
                                @foreach ($categorySuggestions as $catSuggestion)
                                    <option value="{{ $catSuggestion }}"></option>
                                @endforeach
                            </datalist>
                            @error('category') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="edit-question-order" class="form-label fw-semibold">Nomor Urut Soal <span class="text-danger">*</span></label>
                            <input id="edit-question-order" type="number" name="question_order" value="{{ old('question_order', $question->question_order) }}" class="form-control @error('question_order') is-invalid @enderror" required>
                            @error('question_order') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        @foreach (['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D'] as $key => $label)
                            <div class="col-12 col-md-9">
                                <label for="edit-option-{{ $key }}" class="form-label">Pilihan {{ $label }} <span class="text-danger">*</span></label>
                                <input id="edit-option-{{ $key }}" type="text" name="option_{{ $key }}" maxlength="255" value="{{ old('option_'.$key, $question->{"option_{$key}"}) }}" class="form-control @error('option_'.$key) is-invalid @enderror" required>
                                @error('option_'.$key) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 col-md-3">
                                <label for="edit-score-{{ $key }}" class="form-label">Bobot Skor {{ $label }} <span class="text-danger">*</span></label>
                                <input id="edit-score-{{ $key }}" type="number" name="score_{{ $key }}" step="1" value="{{ old('score_'.$key, $question->{"score_{$key}"}) }}" class="form-control @error('score_'.$key) is-invalid @enderror" required>
                                @error('score_'.$key) <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        @endforeach

                        <div class="col-12 d-flex gap-2 pt-2">
                            <button type="submit" class="btn btn-primary">Simpan Perubahan Soal</button>
                            <a href="{{ route('government.psychological-tests.show', ['psychologicalTest' => $test->id]) }}" class="btn btn-outline-secondary">Batal</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
