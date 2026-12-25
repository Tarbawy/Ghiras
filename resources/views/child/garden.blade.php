@extends('layouts.app', ['title' => 'Kebunku'])
@section('content')
<h1 class="h4 mb-3">🌳 Kebunku</h1>
<div class="g-card g-garden text-center py-4" style="background: linear-gradient(180deg, #e0f2fe 0%, var(--g-card) 55%, var(--g-mint) 100%)">
    @include('partials.tree', ['icon' => $lvl['icon']])
    <div class="fw-bold fs-5 mt-3">Tahap {{ $lvl['level'] }} — {{ $lvl['name'] }}</div>
    <div class="d-flex justify-content-center gap-3 fw-bold my-2"><span class="text-purple">⭐ {{ num($tot['xp']) }} XP</span><span class="text-gold">🪙 {{ num($tot['gp']) }} GP</span><span>🔥 {{ $streak }}</span></div>
    @if($lvl['next'])
        <div class="px-3"><div class="progress progress-gold"><div class="progress-bar" style="width: {{ $lvl['pct'] }}%"></div></div></div>
        <div class="small text-muted mt-1">{{ num($lvl['to_next']) }} XP lagi untuk menjadi {{ $lvl['next']['icon'] }} {{ $lvl['next']['name'] }}</div>
    @else
        <div class="small text-emerald fw-bold">MasyaAllah! Kebun kebaikanmu telah sempurna.</div>
    @endif
</div>

@if($threat)
<a href="{{ route('child.recovery') }}" class="g-card {{ $threat['state'] === 'near' ? 'g-talk' : '' }} d-flex align-items-center gap-3 text-decoration-none text-body mt-3">
    <span style="font-size:2rem">{{ $threat['state'] === 'safe' ? '🦋' : $threat['icon'] }}</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $threat['text'] }}</span><span class="small text-muted">{{ match($threat['state']) {
        'near' => 'Jom selamatkan pokokmu: lihat apa yang perlu dibaiki',
        'leaving' => 'Ia akan pergi selepas ayah atau ibu menyemak tugasanmu',
        'safe' => 'Alhamdulillah, kamu telah membetulkannya',
    } }}</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

<div class="g-section-title">Perjalanan pokokku</div>
<div class="g-level-path">
    @foreach($lvl['all'] as $l)
        @php $reached = $tot['xp'] >= (int) $l['min_xp']; @endphp
        <div class="g-level {{ $reached ? 'reached' : 'locked' }} {{ (int) $l['level'] === $lvl['level'] ? 'current' : '' }}">
            <div class="i">{{ $l['icon'] }}</div>
            <div class="n">{{ $l['name'] }}</div>
            <div class="n">{{ num($l['min_xp']) }} XP</div>
        </div>
    @endforeach
</div>

<div class="g-card mt-3 small">
    <div class="fw-bold mb-1">🌱 Bagaimana pokokku membesar?</div>
    Setiap amalan yang kamu lakukan memberi <strong>⭐ XP</strong> yang menyuburkan pokok. XP tidak akan berkurang. <strong>🪙 GP</strong> pula membantu kamu mencapai <a href="{{ route('child.rewards') }}">sasaran ganjaran</a> yang ditetapkan ayah dan ibu, dan boleh ditebus di <a href="{{ route('child.shop') }}">kedai ganjaran</a>. Menebus GP tidak mengecilkan pokok.
    Seperti pokok, kebaikan perlu disiram setiap hari: sedikit tetapi berterusan.
</div>
@endsection
