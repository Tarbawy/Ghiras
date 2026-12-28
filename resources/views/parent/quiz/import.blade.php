@extends('layouts.app', ['title' => 'Import Soalan'])
@section('content')
@php use App\Services\QuizFiles; @endphp
<a href="{{ route('parent.quiz') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Soalan kuiz</a>
<h1 class="h4 my-2">Import soalan</h1>
<form method="post" action="{{ route('parent.quiz.import') }}" enctype="multipart/form-data" class="g-card p-4" style="max-width:680px">
    @csrf
    <div class="mb-3"><label class="form-label fw-semibold" for="qi-file">Pilih fail</label>
        <input type="file" class="form-control" id="qi-file" name="file" accept=".txt,.gift,.csv,.tsv,.xlsx">
        <div class="form-text">Aiken, GIFT, Excel atau CSV. Format dikesan sendiri, paling banyak {{ QuizFiles::MAX_ITEMS }} soalan.</div></div>
    <div class="mb-3"><label class="form-label fw-semibold" for="qi-text">Atau tampal soalan di sini</label>
        <textarea class="form-control font-monospace small" id="qi-text" name="text" rows="8" maxlength="200000" dir="auto" placeholder="Apakah ibu negara Malaysia?&#10;A. Shah Alam&#10;B. Kuala Lumpur&#10;C. Melaka&#10;ANSWER: B">{{ old('text') }}</textarea></div>
    @include('parent.quiz._place', ['topic' => 'umum', 'level' => 0])
    <div class="form-text mb-3">Topik dan umur ini digunakan jika fail tidak menyatakannya. Format Aiken tidak pernah menyatakannya.</div>
    <button class="btn btn-primary btn-lg w-100">Semak soalan</button>
    <div class="form-text">Anda akan melihat senarai soalan dahulu sebelum apa-apa disimpan.</div>
</form>
<div class="g-section-title">Fail contoh</div>
<div class="g-card d-flex flex-wrap gap-2" style="max-width:680px">
    @foreach(QuizFiles::FORMATS as $f => $name)<a href="{{ route('parent.quiz.sample', $f) }}" class="btn btn-outline-primary"><i class="bi bi-download"></i> {{ $name }}</a>@endforeach
    <p class="small text-muted w-100 mb-0">Paling mudah: isi fail contoh Excel, kemudian muat naik semula.</p>
</div>
@endsection
