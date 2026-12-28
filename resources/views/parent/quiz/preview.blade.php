@extends('layouts.app', ['title' => 'Semak Soalan'])
@section('content')
@php
    use App\Services\QuizBank; use App\Services\QuizQuestions;
    $bad = array_filter($items, fn ($i) => $i['error']);
    $good = array_filter($items, fn ($i) => !$i['error']);
    $dups = count(array_filter($good, fn ($i) => $i['dup']));
@endphp
<a href="{{ route('parent.quiz.import') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Pilih fail lain</a>
<h1 class="h4 my-2">Semak sebelum simpan</h1>
<p class="small text-muted">Format dikesan: {{ $format }}. {{ count($good) - $dups }} soalan baharu{{ $dups ? ", $dups sudah ada" : '' }}{{ $bad ? ', ' . count($bad) . ' bermasalah' : '' }}. Belum ada yang disimpan.</p>
@if($bad)
<div class="g-card mb-3" style="max-width:720px"><b>⚠️ Tidak dapat diimport</b>
    @foreach($bad as $i)
    <div class="small py-2 {{ $loop->first ? '' : 'border-top' }}" style="overflow-wrap:anywhere"><span class="text-muted">Baris {{ $i['line'] }}:</span> <bdi>{{ $i['q']['question'] ?: '(tiada teks soalan)' }}</bdi><span class="d-block text-danger">{{ $i['error'] }}</span></div>
    @endforeach
    <div class="form-text">Betulkan dalam fail anda dan import semula. Soalan yang sudah disimpan akan dilangkau.</div>
</div>
@endif
@if($good)
<form method="post" action="{{ route('parent.quiz.import.save') }}" class="g-card" style="max-width:720px">
    @csrf
    <div class="form-check"><input class="form-check-input" type="checkbox" id="qp-all" data-check-all=".qp" checked><label class="form-check-label fw-bold" for="qp-all">Tandakan semua</label></div>
    @foreach($good as $n => $i)
    @php $q = $i['q']; @endphp
    <div class="d-flex align-items-start gap-2 py-2 border-top">
        <input class="form-check-input flex-shrink-0 {{ $i['dup'] ? '' : 'qp' }}" type="checkbox" name="pick[]" value="{{ json_encode($q, JSON_UNESCAPED_UNICODE) }}" id="qp-{{ $n }}" @if($i['dup']) disabled @else checked @endif>
        <label class="small flex-grow-1 {{ $i['dup'] ? 'opacity-50' : '' }}" for="qp-{{ $n }}" style="min-width:0;overflow-wrap:anywhere"><b><bdi>{{ $q['question'] }}</bdi></b>
            <span class="d-block">✅ <bdi>{{ $q['answer'] }}</bdi></span>
            <span class="d-block text-muted">❌ @foreach($q['others'] as $o)<bdi>{{ $o }}</bdi>{{ $loop->last ? '' : ' · ' }}@endforeach</span>
            <span class="d-block text-muted">{{ QuizBank::TOPICS[$q['topic']][1] }}, {{ mb_strtolower(QuizQuestions::LEVELS[$q['level']]) }}{{ $i['dup'] ? ' · Sudah ada, dilangkau' : '' }}</span>
            @foreach($i['notes'] as $note)<span class="d-block text-warning-emphasis">⚠️ {{ $note }}</span>@endforeach
        </label>
    </div>
    @endforeach
    <button class="btn btn-primary btn-lg w-100 mt-2" @disabled(count($good) === $dups)>Simpan soalan yang ditanda</button>
</form>
@endif
@endsection
