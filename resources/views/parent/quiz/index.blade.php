@extends('layouts.app', ['title' => 'Soalan Kuiz'])
@section('content')
@php use App\Services\QuizBank; use App\Services\QuizFiles; use App\Services\QuizQuestions; $own = array_sum(array_map('count', $groups)); @endphp
<a href="{{ route('parent.together') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Main bersama</a>
<div class="d-flex flex-wrap align-items-center gap-2 my-2">
    <h1 class="h4 mb-0 flex-grow-1">❓ Soalan kuiz</h1>
    <a href="{{ route('parent.quiz.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Tambah soalan</a>
    <a href="{{ route('parent.quiz.import') }}" class="btn btn-outline-primary"><i class="bi bi-upload"></i> Import</a>
</div>
<p class="small text-muted">Soalan ini digunakan dalam Kuiz Pantas dan Bina Masjid, mengikut umur setiap anak. Topik {{ implode(', ', array_map(fn ($t) => QuizBank::TOPICS[$t][1], QuizBank::OWN_TOPICS)) }} muncul kepada anak apabila ada sekurang-kurangnya {{ QuizBank::MIN_TOPIC }} soalan yang sesuai dengan umurnya.</p>

@if($own)
<form method="post" action="{{ route('parent.quiz') }}">
    @csrf
    @foreach($groups as $topic => $list)
    <details class="g-card mb-2" @if($own <= 40) open @endif>
        <summary class="fw-bold">{{ QuizBank::TOPICS[$topic][0] }} {{ QuizBank::TOPICS[$topic][1] }} ({{ count($list) }})</summary>
        <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="qa-{{ $topic }}" data-check-all=".qz-{{ $topic }}"><label class="form-check-label small text-muted" for="qa-{{ $topic }}">Tandakan semua</label></div>
        @foreach($list as $q)
        <div class="d-flex align-items-start gap-2 py-2 border-top">
            <input class="form-check-input flex-shrink-0 qz-{{ $topic }}" type="checkbox" name="ids[]" value="{{ $q['id'] }}" id="qq-{{ $q['id'] }}">
            <label class="flex-grow-1 small {{ $q['is_active'] ? '' : 'opacity-50' }}" for="qq-{{ $q['id'] }}" style="min-width:0;overflow-wrap:anywhere"><bdi>{{ $q['question'] }}</bdi> <b><bdi>{{ $q['answer'] }}</bdi></b>
                <span class="d-block text-muted">{{ QuizQuestions::LEVELS[$q['level']] }}{{ $q['is_active'] ? '' : ' · Ditutup' }}</span></label>
            <a href="{{ route('parent.quiz.edit', $q['id']) }}" class="btn btn-sm btn-light border flex-shrink-0">Sunting</a>
        </div>
        @endforeach
    </details>
    @endforeach
    <div class="d-flex flex-wrap align-items-center gap-2 my-3"><span class="small text-muted">Soalan yang ditanda:</span>
        <button name="do" value="open" class="btn btn-sm btn-light border">Buka</button>
        <button name="do" value="close" class="btn btn-sm btn-light border">Tutup</button>
        <button name="do" value="delete" class="btn btn-sm btn-outline-danger" onclick="return confirm('Buang semua soalan yang ditanda?')">Buang</button></div>
</form>
@else
<div class="g-card g-empty small"><div class="e">❓</div>Belum ada soalan keluarga. Tambah satu demi satu, atau import banyak soalan sekali gus daripada fail Aiken, GIFT atau Excel.</div>
@endif

<details class="g-card mt-3" @if(!$own || $closed) open @endif>
    <summary class="fw-bold">🕌 Semak soalan sirah asal ({{ count($sirah) - count($closed) }} dibuka)</summary>
    <p class="small text-muted mt-2">Buang tanda pada soalan yang tidak sesuai, kemudian simpan. Tekan Sunting untuk menggantikannya dengan versi anda.</p>
    <form method="post" action="{{ route('parent.quiz.sirah') }}">
        @csrf
        @foreach(array_slice(QuizQuestions::LEVELS, 1, null, true) as $level => $label)
        <div class="small fw-bold text-muted mt-3">{{ $label }}</div>
        @foreach(array_filter($sirah, fn ($s) => $s[0] === $level) as $code => [, $q, $right])
        <div class="d-flex align-items-start gap-2 py-1"><input class="form-check-input flex-shrink-0" type="checkbox" name="open[]" value="{{ $code }}" id="sq-{{ $code }}" @checked(!in_array($code, $closed, true))>
            <label class="flex-grow-1 small" for="sq-{{ $code }}">{{ $q }} <b>{{ $right }}</b></label>
            <a href="{{ route('parent.quiz.create', ['asal' => $code]) }}" class="small flex-shrink-0" aria-label="Sunting: {{ $q }}">Sunting</a></div>
        @endforeach
        @endforeach
        <button class="btn btn-primary w-100 mt-3">Simpan pilihan soalan</button>
    </form>
</details>

<div class="g-section-title">Eksport soalan</div>
<form method="get" action="{{ route('parent.quiz.export') }}" class="g-card" style="max-width:680px">
    <div class="row g-2">
        <div class="col-sm-6"><label class="form-label fw-semibold" for="qe-f">Format</label><select class="form-select" id="qe-f" name="format">@foreach(QuizFiles::FORMATS as $f => $name)<option value="{{ $f }}">{{ $name }}</option>@endforeach</select></div>
        <div class="col-sm-6"><label class="form-label fw-semibold" for="qe-t">Topik</label><select class="form-select" id="qe-t" name="topic"><option value="">Semua topik</option>@foreach(QuizQuestions::topics() as $t => $name)<option value="{{ $t }}">{{ $name }}</option>@endforeach</select></div>
    </div>
    <div class="form-check my-3"><input class="form-check-input" type="checkbox" name="sirah" value="1" id="qe-s" @checked(!$own)><label class="form-check-label" for="qe-s">Sertakan soalan sirah asal yang dibuka</label></div>
    <button class="btn btn-outline-primary w-100"><i class="bi bi-download"></i> Muat turun</button>
    <div class="form-text">Aiken tidak menyimpan topik dan umur. Untuk salinan penuh, pilih Excel atau GIFT. Soalan kira-kira dan perkataan dijana oleh Ghiras, jadi tidak disertakan.</div>
</form>
@endsection
