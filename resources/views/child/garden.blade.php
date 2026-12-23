@extends('layouts.app', ['title' => 'Kebunku'])
@section('content')
<h1 class="h4 mb-3">🌳 Kebunku</h1>
<div class="g-card text-center py-4" style="background: linear-gradient(180deg, #e0f2fe 0%, var(--g-card) 55%, var(--g-mint) 100%)">
    <div class="g-tree">{{ $lvl['icon'] }}</div>
    <div class="fw-bold fs-5 mt-3">Tahap {{ $lvl['level'] }} — {{ $lvl['name'] }}</div>
    <div class="d-flex justify-content-center gap-3 fw-bold my-2"><span class="text-purple">⭐ {{ num($tot['xp']) }} XP</span><span class="text-gold">🪙 {{ num($tot['gp']) }} GP</span><span>🔥 {{ $streak }}</span></div>
    @if($lvl['next'])
        <div class="px-3"><div class="progress progress-gold"><div class="progress-bar" style="width: {{ $lvl['pct'] }}%"></div></div></div>
        <div class="small text-muted mt-1">{{ num($lvl['to_next']) }} XP lagi untuk menjadi {{ $lvl['next']['icon'] }} {{ $lvl['next']['name'] }}</div>
    @else
        <div class="small text-emerald fw-bold">MasyaAllah! Kebun kebaikanmu telah sempurna.</div>
    @endif
</div>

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
    Setiap amalan yang kamu lakukan memberi <strong>⭐ XP</strong> yang menyuburkan pokok. XP tidak akan berkurang. <strong>🪙 GP</strong> pula membantu kamu mencapai <a href="{{ route('child.rewards') }}">sasaran ganjaran</a> yang ditetapkan ayah dan ibu.
    Seperti pokok, kebaikan perlu disiram setiap hari: sedikit tetapi berterusan.
</div>
@endsection
