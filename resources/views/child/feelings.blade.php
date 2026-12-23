@extends('layouts.app', ['title' => 'Perasaan saya'])
@section('content')
@php use App\Services\Feelings; $sel = old('mood', isset(Feelings::MOODS[$pick]) ? $pick : ($today['mood'] ?? '')); @endphp
<h1 class="h4 mb-1">💗 Perasaan saya hari ini</h1>
<p class="small text-muted mb-3">{{ tarikh(today_str()) }}. Semua perasaan boleh diceritakan, tiada jawapan yang salah.</p>

@if($today && $today['parent_reply'])
    <div class="g-card g-talk mb-3"><div class="fw-bold">💌 Balasan ayah atau ibu</div><div class="g-pre">{{ $today['parent_reply'] }}</div></div>
@endif

<form method="post" action="{{ route('child.feelings') }}" class="g-card">
    @csrf
    <div class="g-moods" data-moods>
        @foreach(Feelings::MOODS as $k => [$face, $label, $hard, $tip])
            <label><input type="radio" name="mood" value="{{ $k }}" data-tip="{{ $tip }}" @checked($sel === $k) required><span><i>{{ $face }}</i>{{ $label }}</span></label>
        @endforeach
    </div>
    <div class="g-principle my-3" data-mood-tip aria-live="polite">{{ Feelings::MOODS[$sel][3] ?? 'Pilih wajah yang paling sesuai.' }}</div>
    <label class="form-label fw-semibold" for="note">Mahu ceritakan sedikit? (pilihan)</label>
    <textarea class="form-control" id="note" name="note" rows="3" maxlength="500" dir="auto" placeholder="Saya berasa begini kerana…">{{ old('note', $today['note'] ?? '') }}</textarea>
    <div class="form-check form-switch my-3">
        <input class="form-check-input" type="checkbox" role="switch" id="wt" name="wants_talk" value="1" @checked(old('wants_talk', $today['wants_talk'] ?? false))>
        <label class="form-check-label fw-semibold" for="wt">🤗 Saya mahu berbual dengan ayah atau ibu</label>
    </div>
    <button class="btn btn-primary btn-lg w-100">Simpan</button>
    <div class="small text-muted mt-2">👀 Ayah dan ibu boleh membaca catatan ini supaya mereka dapat memahami dan membantu kamu.</div>
</form>

@php $past = array_filter($recent, fn ($r) => $r['feel_date'] !== today_str()); @endphp
@if($past)
<div class="g-section-title">Hari-hari sebelum ini</div>
<div class="g-card">@include('partials.feelings-list', ['items' => $past])</div>
@endif
@endsection
