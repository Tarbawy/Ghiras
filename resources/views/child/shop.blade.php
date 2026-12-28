@extends('layouts.app', ['title' => 'Kedai GP'])
@section('content')
@php $bal = $shop['balance']; $states = \App\Services\Shop::STATES; $limits = \App\Services\Shop::LIMITS;
    $open = array_filter($shop['requests'], fn ($r) => in_array($r['state'], ['pending', 'approved'], true));
    $past = array_filter($shop['requests'], fn ($r) => !in_array($r['state'], ['pending', 'approved', 'cancelled'], true)); @endphp
<h1 class="h4 mb-3">🛍️ Kedai GP</h1>
<div class="g-hero mb-3">
    <div class="muted small">GP yang boleh kamu gunakan</div>
    <div class="fs-2 fw-bold">🪙 {{ num($bal['free']) }} GP</div>
    @if($bal['held'])<div class="muted small">{{ num($bal['held']) }} GP lagi disimpan untuk permohonan yang menunggu jawapan.</div>@endif
    <div class="muted small mt-1">Menebus ganjaran tidak mengurangkan ⭐ XP. Pokok kamu terus membesar.</div>
</div>

@if($open)
<div class="g-section-title">📨 Permohonan saya</div>
@foreach($open as $r)
<div class="g-card d-flex align-items-center gap-3">
    <span class="fs-2">{{ $r['icon'] }}</span>
    <div class="flex-grow-1 min-w-0">
        <div class="fw-bold">{{ $r['name'] }}</div>
        <span class="g-chip {{ $states[$r['state']][1] }}">{{ $states[$r['state']][0] }}</span>
        <span class="small text-muted text-nowrap">{{ num($r['price']) }} GP</span>
        @if($r['message'])<div class="small mt-1">💌 {{ $r['message'] }}</div>@endif
    </div>
    @if($r['state'] === 'pending')
    <form method="post" action="{{ route('child.shop.withdraw', $r['id']) }}" data-confirm="Tarik balik permohonan ini?">@csrf<button class="btn btn-sm btn-light border text-nowrap">Tarik balik</button></form>
    @endif
</div>
@endforeach
@endif

@if($games && $games['left'] > 0)
<a href="{{ route('child.games') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🎮</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">Sambung bermain</span><span class="small text-muted">Baki masa kamu {{ (int) ceil($games['left'] / 60) }} minit</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($together)
<a href="{{ route('child.together') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🤝</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">Main bersama adik-beradik</span><span class="small text-muted">Percuma. Bina masjid bersama atau berlawan kuiz</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

<div class="g-section-title">🎁 Pilih ganjaran</div>
@forelse($shop['items'] as $i)
<div class="g-card" id="ganjaran-{{ $i['id'] }}">
    <div class="d-flex align-items-center gap-3">
        <span class="fs-1 lh-1">{{ $i['icon'] }}</span>
        <div class="flex-grow-1 min-w-0">
            <div class="fw-bold">{{ $i['name'] }}@if($i['game']) <span class="small" title="Permainan">🎮</span>@endif</div>
            @if($i['game'])<div class="small text-muted">{{ $i['minutes'] }} minit bermain</div>@endif
            @if($i['note'])<div class="small">{{ $i['note'] }}</div>@endif
            @if($i['limit_per'])<div class="small text-muted">{{ $limits[$i['limit_per']] }}</div>@endif
        </div>
        <span class="g-chip g-chip-gold text-nowrap">🪙 {{ num($i['price']) }}</span>
    </div>
    @if($i['game'] && $i['state'] === 'open')
    <form method="post" action="{{ route('child.games') }}" class="mt-2" data-confirm="Tebus {{ $i['name'] }} {{ $i['minutes'] }} minit dengan {{ num($i['price']) }} GP?">
        @csrf <input type="hidden" name="item" value="{{ $i['id'] }}">
        <button class="btn btn-gold w-100">Tebus dan main</button>
    </form>
    @elseif($i['state'] === 'play')
    <a href="{{ route('child.games.play', $i['game']) }}" class="btn btn-primary w-100 mt-2">Main sekarang</a>
    @elseif($i['state'] === 'saved')
    <div class="small text-muted mt-2">Baki masa kamu disimpan. {{ \App\Services\Games::hours($i) }}</div>
    @elseif($i['state'] === 'busy')
    <div class="small text-muted mt-2">Habiskan baki masa bermain kamu dahulu.</div>
    @elseif($i['state'] === 'closed')
    <div class="small text-muted mt-2">🌙 {{ \App\Services\Games::hours($i) }}</div>
    @elseif($i['state'] === 'daily' && $i['minutes'] > $games['daily'])
    <div class="small text-muted mt-2">Permainan ini lebih lama daripada masa bermain kamu sehari ({{ $games['daily'] }} minit). Beritahu ayah atau ibu.</div>
    @elseif($i['state'] === 'daily')
    <div class="small text-muted mt-2">🌿 {{ $games['room'] >= 60 ? 'Masa bermain kamu hari ini tinggal ' . intdiv($games['room'], 60) . ' minit.' : 'Cukup bermain untuk hari ini.' }} Jumpa lagi esok, in sya Allah.</div>
    @elseif($i['state'] === 'open')
    <details class="mt-2" @if((int) old('item') === (int) $i['id']) open @endif>
        <summary class="btn btn-gold w-100">Tebus</summary>
        <form method="post" action="{{ route('child.shop') }}" class="mt-2">
            @csrf <input type="hidden" name="item" value="{{ $i['id'] }}">
            <label class="form-label small fw-semibold mb-1" for="n{{ $i['id'] }}">Pesanan kepada ayah atau ibu (pilihan)</label>
            <input class="form-control mb-2" id="n{{ $i['id'] }}" name="note" maxlength="255" placeholder="cth. Boleh tak hari Sabtu ini?">
            <button class="btn btn-primary w-100">Hantar permohonan</button>
            <div class="small text-muted mt-1">{{ num($i['price']) }} GP hanya ditolak selepas ayah atau ibu meluluskan. Baki kamu nanti {{ num($bal['free'] - $i['price']) }} GP.</div>
        </form>
    </details>
    @elseif($i['state'] === 'short')
    <div class="progress progress-gold mt-2" role="progressbar" aria-label="GP untuk {{ $i['name'] }}" aria-valuenow="{{ $i['pct'] }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width: {{ $i['pct'] }}%"></div></div>
    <div class="small text-muted mt-1">Kumpul {{ num($i['short']) }} GP lagi. Kamu boleh!</div>
    @elseif($i['state'] === 'pending')
    <div class="small text-muted mt-2">⏳ Sedang menunggu jawapan ayah atau ibu.</div>
    @else
    <div class="small text-muted mt-2">✅ Sudah kamu tebus. {{ $i['again_on'] ? 'Boleh dimohon lagi mulai ' . tarikh($i['again_on']) . '.' : '' }}</div>
    @endif
</div>
@empty
<div class="g-card g-empty small"><div class="e">🛍️</div>Kedai masih kosong. Cadangkan kepada ayah atau ibu ganjaran yang kamu suka!</div>
@endforelse

@if($past)
<div class="g-section-title">🧾 Sebelum ini</div>
<div class="g-card">
    @foreach($past as $r)
    <div class="d-flex gap-3 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
        <span class="fs-3">{{ $r['icon'] }}</span>
        <div class="small flex-grow-1">
            <div class="fw-bold">{{ $r['name'] }}</div>
            <div class="text-muted">{{ $states[$r['state']][0] }} · {{ $r['state'] === 'given' ? num($r['price']) . ' GP' : 'Tiada GP ditolak' }} · {{ tarikh(substr($r['given_at'] ?? $r['decided_at'], 0, 10), false) }}</div>
            @if($r['message'])<div class="mt-1">💌 {{ $r['message'] }}</div>@endif
        </div>
    </div>
    @endforeach
</div>
@endif
<p class="g-principle mt-3">Berjimat dan bersabar juga satu kebaikan. Ganjaran yang paling besar ialah reda Allah. 🤲</p>
@endsection
