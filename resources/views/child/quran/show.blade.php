@extends('layouts.app', ['title' => $t['ref']])
@section('content')
@php use App\Services\Recordings; $done = $t['status'] === 'done'; $sent = $t['status'] === 'submitted'; $rec = $t['record_mode'] !== 'off'; @endphp
<a href="{{ route('child.quran') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Bacaan saya</a>
<h1 class="h4 my-2">📖 {{ $t['ref'] }}</h1>
@if($t['note'])<div class="g-principle g-pre mb-3">💌 {{ $t['note'] }}</div>@endif
@if($t['parent_comment'])<div class="g-card g-talk"><div class="fw-bold">💌 Ulasan ayah atau ibu</div><div class="g-pre">{{ $t['parent_comment'] }}</div></div>@endif
@if($done)
<div class="g-card text-center"><div style="font-size:2.5rem">🌟</div><div class="fw-bold">Alhamdulillah, bacaan kamu disahkan!</div>@if($t['points'])<div class="small text-muted">+{{ $t['points'] }} XP dan GP</div>@endif</div>
@elseif($later)
<div class="g-card small">🌙 Bacaan ini untuk <strong>{{ tarikh($t['read_on']) }}</strong>. Kamu boleh berlatih membacanya dahulu.</div>
@endif

<div class="g-card">
    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
        @unless($done || $later)<span class="small text-muted flex-grow-1">Berwuduk, duduk dengan tenang, dan mulakan dengan isti'azah.</span>@else<span class="flex-grow-1"></span>@endunless
        @if($translation)<a href="#" role="button" class="btn btn-sm btn-light border" data-quran-tr aria-pressed="false">Maksud ayat</a>@endif
        <span class="btn-group btn-group-sm"><a href="#" role="button" class="btn btn-light border" data-quran-size="-1" aria-label="Kecilkan tulisan">A−</a><a href="#" role="button" class="btn btn-light border" data-quran-size="1" aria-label="Besarkan tulisan">A+</a></span>
    </div>
    @include('partials.quran-passage')
</div>

@if($t['audio_path'])
<div class="g-card g-player"><div class="g-card-title justify-content-between"><span>🎙️ Rakaman yang dihantar</span><span class="small text-muted">{{ Recordings::duration($t['audio_secs']) }}</span></div>
    <audio controls preload="metadata" class="w-100" data-recording src="{{ route('child.quran.audio', $t['id'], false) }}?v={{ strtotime($t['submitted_at']) }}"></audio></div>
@endif

@unless($done || $later)
<form method="post" action="{{ route('child.quran.show', $t['id']) }}" enctype="multipart/form-data" class="g-sticky-actions g-recorder" data-recorder data-max="{{ Recordings::MAX_SECONDS }}" data-max-bytes="{{ Recordings::MAX_KB * 1024 - 65536 }}" data-need="{{ $t['record_mode'] === 'required' && !$sent ? 1 : 0 }}" data-done="{{ route('child.quran', [], false) }}">
    @csrf
    @if($rec)
    <div data-rec="idle">
        <button type="button" class="btn btn-danger btn-lg w-100 shadow" data-rec-start><i class="bi bi-mic-fill"></i> {{ $t['audio_path'] ? 'Rakam semula' : 'Mula rakam' }}</button>
    </div>
    <div data-rec="live" hidden>
        <div class="d-flex align-items-center gap-2">
            <span class="g-rec-dot" data-rec-dot></span><span class="g-rec-time" data-rec-time role="timer">0:00</span>
            <span class="g-rec-level flex-grow-1"><span data-rec-level></span></span>
            <button type="button" class="btn btn-light border" data-rec-pause aria-label="Jeda"><i class="bi bi-pause-fill"></i></button>
            <button type="button" class="btn btn-danger" data-rec-stop><i class="bi bi-stop-fill"></i> Selesai</button>
        </div>
    </div>
    <div data-rec="ready" hidden>
        <audio controls class="w-100 mb-2" data-rec-preview></audio>
        <div class="d-flex gap-2"><button type="button" class="btn btn-light border" data-rec-again><i class="bi bi-arrow-counterclockwise"></i> Rakam semula</button>
        <button class="btn btn-primary btn-lg flex-grow-1" data-rec-send>Hantar bacaan</button></div>
        <div class="small text-muted mt-1" data-rec-progress></div>
    </div>
    {{-- Tanpa mikrofon dalam pelayar: pilih rakaman daripada aplikasi perakam telefon --}}
    <div data-rec="file" hidden>
        <div class="small mb-2" data-rec-why></div>
        <input type="file" class="form-control mb-2" name="audio" accept="audio/*,.m4a,.mp3,.ogg,.webm,.aac" aria-label="Pilih fail rakaman">
        <button class="btn btn-primary w-100">Hantar bacaan</button>
    </div>
    <noscript><input type="file" name="audio" accept="audio/*"><button class="btn btn-primary">Hantar</button></noscript>
    @endif
    @if(!$rec || ($t['record_mode'] === 'optional' && !$sent))
        <button class="btn {{ $rec ? 'btn-link btn-sm' : 'btn-primary btn-lg shadow' }} w-100" data-rec-skip @disabled($sent)>{{ $sent ? 'Sudah dihantar' : ($rec ? 'Hantar tanpa rakaman' : 'Saya sudah baca') }}</button>
    @endif
</form>
@if($rec)<p class="small text-muted mt-3">🔒 Hanya kamu, ayah dan ibu boleh mendengar rakaman ini.</p>@endif
@endunless
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/bacaan.js') }}"></script>@endpush
