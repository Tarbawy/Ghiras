@extends('layouts.app', ['title' => $id ? 'Sunting Soalan' : 'Tambah Soalan'])
@section('content')
@php use App\Services\QuizQuestions; $old = session()->hasOldInput(); @endphp
<a href="{{ route('parent.quiz') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Soalan kuiz</a>
<h1 class="h4 my-2">{{ $id || $from ? 'Sunting soalan' : 'Tambah soalan' }}</h1>
@if($from)<p class="small text-muted" style="max-width:680px">Ini soalan asal Ghiras. Versi anda akan disimpan sebagai soalan keluarga, dan soalan asal ditutup.</p>@endif
<form method="post" action="{{ $id ? route('parent.quiz.edit', $id) : route('parent.quiz.create') }}" class="g-card p-4" style="max-width:680px">
    @csrf
    @if($from)<input type="hidden" name="from" value="{{ $from }}">@endif
    @include('parent.quiz._place', ['topic' => $q['topic'], 'level' => $q['level']])
    <div class="mb-3"><label class="form-label fw-semibold" for="qz-q">Soalan</label>
        <textarea class="form-control" id="qz-q" name="question" rows="2" maxlength="{{ QuizQuestions::MAX_QUESTION }}" dir="auto" required>{{ old('question', $q['question'] ?? '') }}</textarea></div>
    <div class="mb-3"><label class="form-label fw-semibold" for="qz-a">✅ Jawapan betul</label>
        <input class="form-control" id="qz-a" name="answer" value="{{ old('answer', $q['answer'] ?? '') }}" maxlength="{{ QuizQuestions::MAX_OPTION }}" dir="auto" autocomplete="off" required></div>
    <fieldset class="mb-3"><legend class="form-label fw-semibold fs-6">❌ Pilihan lain (salah)</legend>
        @for($i = 0; $i < QuizQuestions::MAX_OTHERS; $i++)
        <input class="form-control mb-2" name="others[]" value="{{ old("others.$i", $q['others'][$i] ?? '') }}" maxlength="{{ QuizQuestions::MAX_OPTION }}" dir="auto" autocomplete="off" aria-label="Pilihan salah {{ $i + 1 }}" placeholder="{{ $i ? 'Pilihan' : 'Wajib' }}" @required($i === 0)>
        @endfor
        <div class="form-text">Isi satu hingga empat. Susunan pilihan diacak setiap kali, jadi elakkan “Semua di atas”.</div></fieldset>
    <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" id="qz-on" name="is_active" value="1" @checked($old ? old('is_active') : ($q['is_active'] ?? true))><label class="form-check-label" for="qz-on">Gunakan soalan ini dalam permainan</label></div>
    <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-primary btn-lg flex-grow-1">Simpan</button>
        @if(!$id && !$from)<button name="next" value="again" class="btn btn-outline-primary btn-lg">Simpan dan tambah lagi</button>@endif
    </div>
</form>
@if($id)
<form method="post" action="{{ route('parent.quiz.delete', $id) }}" class="text-center mt-3" style="max-width:680px" data-confirm="Buang soalan ini?">@csrf<button class="btn btn-link btn-sm text-danger">Buang soalan ini</button></form>
@endif
@endsection
