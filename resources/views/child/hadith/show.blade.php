@extends('layouts.app', ['title' => $t['title']])
@section('content')
@php
    use App\Services\Hadiths;
    use App\Services\Recordings;
    $c = $t['current'];
    $stage = $c['stage'] ?? null;
    $open = $c && in_array($t['place'], ['now', 'sent'], true) && !$t['stopped_at'];
    $sent = $open && $c['status'] === 'submitted';
    $answer = collect($t['steps'])->firstWhere('stage', 'understand')['answer'] ?? null;
    // Hafazan boleh dilatih mulai peringkat hafal, dan bila-bila masa selepas itu
    $hafal = $stage === 'memorise' ? 'some' : ($t['memorised'] ? ($open ? 'all' : 'some') : null);
    $guide = [
        'read' => ['📖 Peringkat 1: Baca', 'Baca matan hadith ini beberapa kali dengan perlahan. Apabila sudah lancar, rakam bacaan kamu.'],
        'understand' => ['💡 Peringkat 2: Faham', 'Baca maksud dan pengajarannya. Kemudian tulis satu cara kamu akan mengamalkannya.'],
        'memorise' => ['🧠 Peringkat 3: Hafal', 'Tekan Sembunyi untuk menyembunyikan perkataan sedikit demi sedikit. Tekan ruang kosong jika terlupa. Apabila sudah ingat, rakam tanpa melihat teks.'],
        'revise' => ['🔁 Masa untuk mengulang', 'Masih ingat? Cuba sebut dahulu tanpa melihat teks. Kalau terlupa, tekan Tunjuk dan berlatih semula.'],
    ];
@endphp
<a href="{{ route('child.hadith') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Hadith saya</a>
<h1 class="h4 my-2">{{ $t['icon'] ?: '📜' }} {{ $t['title'] }}</h1>
@unless($t['memorised'])@include('partials.hadith-steps')@endunless
@if($t['note'] && !$t['memorised'])<div class="g-principle g-pre mb-3">💌 {{ $t['note'] }}</div>@endif

@if($t['stopped_at'] && !$t['memorised'])
<div class="g-card small">🌙 Ayah atau ibu menghentikan latihan ini buat sementara waktu.</div>
@elseif($open)
<div class="g-card"><div class="fw-bold">{{ $guide[$stage][0] }}</div><div class="small text-muted">{{ $guide[$stage][1] }}</div></div>
@elseif($t['memorised'])
<div class="g-card text-center"><div style="font-size:2.5rem">🌟</div><div class="fw-bold">Hadith ini dalam koleksi kamu!</div><div class="small text-muted">Dihafal pada {{ tarikh($t['memorised'], false) }}.@if($t['place'] === 'later') Kita ulang bersama pada {{ tarikh($c['due_on'], false) }}.@endif</div></div>
@elseif($c)
<div class="g-card small">🌙 Hadith ini untuk <strong>{{ tarikh($c['due_on']) }}</strong>. Kamu boleh membacanya dahulu.</div>
@endif
@if($open && $c['status'] === 'returned' && $c['parent_comment'])<div class="g-card g-talk"><div class="fw-bold">💌 Pesanan ayah atau ibu</div><div class="g-pre">{{ $c['parent_comment'] }}</div></div>@endif

<div class="g-card">
    <div class="d-flex flex-wrap justify-content-end gap-2 mb-2">@include('partials.hadith-tools', ['h' => $t])</div>
    @include('partials.hadith-text', ['h' => $t, 'hafal' => $hafal])
</div>

@if($t['lesson'] && ($stage !== 'read' || $t['memorised']))
<div class="g-card"><div class="g-card-title">💡 Pengajaran</div><div class="g-pre">{{ $t['lesson'] }}</div>
    @if($answer && $stage !== 'understand')<div class="g-principle g-pre mt-3"><div class="small fw-bold">🌱 Cara saya mengamalkannya</div>{{ $answer }}</div>@endif
</div>
@endif

@if($open && $c['audio_path'])
<div class="g-card g-player"><div class="g-card-title justify-content-between"><span>🎙️ Rakaman yang dihantar</span><span class="small text-muted">{{ Recordings::duration($c['audio_secs']) }}</span></div>
    <audio controls preload="metadata" class="w-100" data-recording src="{{ rel_route('child.hadith.audio', $c['id']) }}?v={{ strtotime($c['submitted_at']) }}"></audio></div>
@endif

@if($open && $stage === 'understand')
<form method="post" action="{{ rel_route('child.hadith.submit', $c['id']) }}" class="g-card">
    @csrf
    <label class="form-label fw-semibold" for="h-ans">🌱 Satu cara saya akan mengamalkan hadith ini</label>
    <textarea class="form-control mb-2" id="h-ans" name="answer" rows="3" maxlength="500" required placeholder="cth. Hari ini saya akan …">{{ old('answer', $c['answer']) }}</textarea>
    <button class="btn btn-primary btn-lg w-100">{{ $sent ? 'Hantar semula' : 'Hantar' }}</button>
</form>
@elseif($open)
@include('partials.recorder', ['action' => rel_route('child.hadith.submit', $c['id']), 'back' => rel_route('child.hadith'), 'mode' => $t['record_mode'],
    'sent' => $sent, 'has' => (bool) $c['audio_path'], 'send' => $stage === 'read' ? 'Hantar bacaan' : 'Hantar hafazan', 'skip' => $stage === 'read' ? 'Saya sudah baca' : 'Saya sudah hafal'])
@if($t['record_mode'] !== 'off')<p class="small text-muted mt-3">🔒 Hanya kamu, ayah dan ibu boleh mendengar rakaman ini.</p>@endif
@endif

@php $notes = array_filter($t['steps'], fn ($s) => $s['status'] === 'done' && $s['parent_comment']); @endphp
@if($notes)
<div class="g-card"><div class="g-card-title">💌 Ulasan ayah dan ibu</div>
    @foreach($notes as $s)<div class="g-pre small {{ $loop->last ? '' : 'mb-2' }}"><strong>{{ Hadiths::STAGES[$s['stage']][1] }}:</strong> {{ $s['parent_comment'] }}</div>@endforeach
</div>
@endif
@endsection
@push('scripts')<script src="{{ asset_v('assets/js/bacaan.js') }}"></script>@endpush
