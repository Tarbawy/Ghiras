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
        @include('partials.quran-tools')
    </div>
    @include('partials.quran-passage')
</div>

@if($t['audio_path'])
<div class="g-card g-player"><div class="g-card-title justify-content-between"><span>🎙️ Rakaman yang dihantar</span><span class="small text-muted">{{ Recordings::duration($t['audio_secs']) }}</span></div>
    <audio controls preload="metadata" class="w-100" data-recording src="{{ rel_route('child.quran.audio', $t['id']) }}?v={{ strtotime($t['submitted_at']) }}"></audio></div>
@endif

@unless($done || $later)
@include('partials.recorder', ['action' => rel_route('child.quran.show', $t['id']), 'back' => rel_route('child.quran'), 'mode' => $t['record_mode'],
    'sent' => $sent, 'has' => (bool) $t['audio_path'], 'send' => 'Hantar bacaan', 'skip' => 'Saya sudah baca'])
@if($rec)<p class="small text-muted mt-3">🔒 Hanya kamu, ayah dan ibu boleh mendengar rakaman ini.</p>@endif
@endunless
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/bacaan.js') }}"></script>@endpush
