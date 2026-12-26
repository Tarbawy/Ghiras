@extends('layouts.app', ['title' => 'Muhasabah'])
@section('content')
@php
    use App\Services\Feelings; use App\Services\Muhasabah;
    $today = $date === today_str(); $hidden = isset($cur['masked']);
    $share = old('share', $cur ? (string) (int) $cur['is_shared'] : ($lastShared === null ? '' : (string) (int) $lastShared));
@endphp
<h1 class="h4 mb-1">🌙 Muhasabah {{ $today ? 'hari ini' : 'semalam' }}</h1>
<p class="small text-muted mb-3">{{ tarikh($date) }}@if($canYesterday) · <a href="{{ route('child.reflections', $today ? ['tarikh' => date('Y-m-d', strtotime('-1 day'))] : []) }}">{{ $today ? 'Tulis untuk semalam' : 'Tulis untuk hari ini' }}</a>@endif</p>

@if($cur && !$hidden && $cur['is_shared'] && $cur['parent_reply'])
    <div class="g-card g-talk mb-3"><div class="fw-bold">💌 Balasan {{ $cur['replier'] ?? 'ayah atau ibu' }}</div><div class="g-pre" dir="auto">{{ $cur['parent_reply'] }}</div></div>
@endif

@if($hidden)
    <div class="g-card g-empty"><div class="e">🔒</div><div class="fw-bold">Muhasabah {{ $today ? 'hari ini' : 'semalam' }} disimpan untuk diri sendiri</div><div class="small">Isinya tidak dipaparkan kepada ibu bapa.</div></div>
@else
<form method="post" action="{{ route('child.reflections') }}" class="g-card">
    @csrf <input type="hidden" name="date" value="{{ $date }}">
    @if($day['applicable'])<div class="g-principle mb-3">{{ $today ? 'Hari ini' : 'Semalam' }} kamu telah menyelesaikan {{ $day['done'] }} amalan. Alhamdulillah untuk setiap satu.</div>@endif

    @if($today && !$feeling)
        <div class="fw-semibold mb-1">Bagaimana perasaan kamu hari ini?</div>
        <div class="g-moods g-moods-5 mb-1">
            @foreach(['sedih', 'penat', 'biasa', 'tenang', 'gembira'] as $k)
                <label><input type="radio" name="mood" value="{{ $k }}" @checked(old('mood') === $k)><span><i>{{ Feelings::MOODS[$k][0] }}</i>{{ Feelings::MOODS[$k][1] }}</span></label>
            @endforeach
        </div>
        <div class="small text-muted mb-3">Pilihan. Perasaan ini boleh dibaca oleh ayah dan ibu. <a href="{{ route('child.feelings') }}">Lihat perasaan lain</a></div>
    @elseif($feeling)
        <div class="d-flex align-items-center gap-2 mb-3"><span style="font-size:1.8rem">{{ Feelings::MOODS[$feeling['mood']][0] ?? '💗' }}</span><span class="small">{{ $today ? 'Hari ini' : 'Semalam' }} kamu berasa {{ mb_strtolower(Feelings::MOODS[$feeling['mood']][1] ?? '') }}.</span></div>
    @endif

    @if($last)
        <fieldset class="g-ask mb-3">
            <legend class="fw-semibold fs-6 mb-1">Azam kamu pada {{ tarikh($last['reflect_date'], false, true) }}: <span class="fw-normal" dir="auto">“{{ $last['resolve'] }}”</span></legend>
            <div class="small text-muted mb-1">Adakah kamu berjaya melakukannya?</div>
            <div class="g-moods g-moods-3">
                @foreach(Muhasabah::KEPT as $k => [$face, $label])<label><input type="radio" name="kept" value="{{ $k }}" @checked(old('kept', $cur['kept'] ?? '') === $k)><span><i>{{ $face }}</i>{{ $label }}</span></label>@endforeach
            </div>
            @if($cur && $cur['kept'])<div class="small mt-1">{{ Muhasabah::KEPT[$cur['kept']][2] }}</div>@endif
        </fieldset>
    @endif

    @foreach(Muhasabah::QUESTIONS as $k => [$ico, $ask, $eg])
        <label class="form-label fw-semibold" for="m-{{ $k }}">{{ $ico }} {{ $ask }}</label>
        <textarea class="form-control mb-3" id="m-{{ $k }}" name="{{ $k }}" rows="2" maxlength="500" dir="auto" placeholder="{{ $eg }}">{{ old($k, $cur[$k] ?? '') }}</textarea>
    @endforeach

    <fieldset>
        <legend class="fw-semibold fs-6 mb-1">Siapa yang boleh membaca catatan ini?</legend>
        <div class="g-form-types">
            <label><input type="radio" name="share" value="1" required @checked($share === '1')><span><b>👀 Ayah dan ibu</b><small>Mereka boleh membaca dan membalasnya</small></span></label>
            <label><input type="radio" name="share" value="0" required @checked($share === '0')><span><b>🔒 Saya sahaja</b><small>Tidak dipaparkan kepada ayah dan ibu dalam app</small></span></label>
        </div>
    </fieldset>
    <button class="btn btn-primary btn-lg w-100 mt-3">Simpan muhasabah</button>
    <div class="small text-muted mt-2">Jika ada sesuatu yang merisaukan atau menyakiti kamu, beritahu ayah, ibu atau orang dewasa yang kamu percaya. Kamu tidak perlu menanggungnya seorang diri.</div>
</form>
@endif

@if($past)
<div class="g-section-title">Muhasabah sebelum ini</div>
@include('partials.muhasabah-list', ['items' => $past])
@endif
@endsection
