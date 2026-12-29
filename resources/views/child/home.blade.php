@extends('layouts.app', ['title' => 'Utama'])
@section('content')
@php $lvl = $card['lvl']; $t = $card['today']; @endphp
<div class="g-hero mb-3">
    <div class="d-flex align-items-start gap-3">
        <div class="flex-grow-1">
            <div class="muted small">{{ tarikh(today_str()) }}</div>
            <h1 class="h4 mb-0">Assalamualaikum, {{ $c['name'] }}!</h1>
            <div class="muted">Jom lakukan kebaikan hari ini 🌱</div>
        </div>
        <a href="{{ route('child.garden') }}" class="g-home-garden" aria-label="Kebunku">@include('partials.garden-scene', ['lvl' => $lvl, 'bloom' => $card['bloom'], 'threat' => $card['threat'], 'small' => true])</a>
    </div>
    <div class="mt-3 fw-bold">Tahap {{ $lvl['level'] }} — {{ $lvl['name'] }}</div>
    <div class="d-flex gap-3 fw-bold my-1"><span>⭐ <span data-xp>{{ num($card['xp']) }}</span> XP</span><span>🪙 <span data-gp>{{ num($card['gp']) }}</span> GP</span><span>🔥 {{ $card['streak'] }} hari</span></div>
    <div class="progress mt-2" style="height:.8rem"><div class="progress-bar" style="width: {{ $lvl['pct'] }}%"></div></div>
    <div class="muted small mt-1">{{ $lvl['next'] ? num($lvl['to_next']) . ' XP lagi untuk menjadi ' . $lvl['next']['icon'] . ' ' . $lvl['next']['name'] : 'MasyaAllah! Kebun kebaikanmu telah lengkap 🌳🍎🌳' }}</div>
</div>

@includeWhen(!\App\Support\Ctx::viewing(), 'partials.notifikasi-ajak', ['kids' => true])
@if($badgeNews)
@php $nb = reset($badgeNews); $act = end($nb['events'])['action']; @endphp
<a href="{{ route('child.badges') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    @include('partials.badge', ['b' => $nb, 'plain' => true])
    <span class="flex-grow-1">
        <span class="fw-bold d-block">{{ match($act) { 'up' => 'Lencana kamu naik tahap!', 'revive' => 'Lencana kamu bersinar semula!', default => 'Kamu mendapat lencana!' } }}</span>
        <span class="small text-muted">{{ $nb['name'] }}{{ $nb['level'] > 1 ? ' ' . \App\Services\Badges::LEVELS[$nb['level']] : '' }}{{ count($badgeNews) > 1 ? ' dan ' . (count($badgeNews) - 1) . ' lagi' : '' }}. Lihat ceritanya</span>
    </span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($boarding)
<a href="{{ route('child.boarding') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🏫</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $boarding['waiting'] ? 'Ada ' . $boarding['waiting'] . ' borang asrama untuk diimbas' : 'Borang asrama' }}</span><span class="small text-muted">{{ $boarding['waiting'] ? 'Rekod usaha kamu di asrama' : 'Sehingga ' . tarikh($boarding['period']['ends_on'], false) }}</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($playGift)
<a href="{{ route('child.together') }}" class="g-card g-talk d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🎁</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">Kamu mendapat {{ $playGift['minutes'] }} minit masa main bersama!</span><span class="small text-muted">Kerana: {{ $playGift['reason'] }}</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif
@if($invite)
<a href="{{ route('child.together') }}" class="g-card g-talk d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🎮</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $invite }} mengajak kamu bermain!</span><span class="small text-muted">Sertai sebelum permainan bermula</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($letters)
<a href="{{ route('child.messages') }}" class="g-card g-talk d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">💌</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">Ada {{ $letters > 1 ? $letters . ' pesanan' : 'pesanan' }} baharu untuk kamu!</span><span class="small text-muted">Baca pesanan daripada ayah atau ibu</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($muhasabah)
<a href="{{ route('child.reflections') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🌙</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ $muhasabah === 'reply' ? 'Muhasabah kamu dibalas' : 'Muhasabah hari ini' }}</span><span class="small text-muted">{{ $muhasabah === 'reply' ? 'Baca kata-kata ayah atau ibu' : 'Tiga soalan ringkas sebelum tidur' }}</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($recoveries)
{{-- Sebab potongan tidak dipaparkan di sini supaya adik-beradik yang melihat skrin tidak mengetahuinya. --}}
@php $n = array_count_values(array_column($recoveries, 'state')); $todo = ($n['assigned'] ?? 0) + ($n['returned'] ?? 0); @endphp
<a href="{{ route('child.recovery') }}" class="g-card {{ $todo || isset($n['none']) ? 'g-talk' : '' }} d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">{{ $todo || isset($n['none']) ? $card['threat']['icon'] : (isset($n['submitted']) ? '⏳' : '🌱') }}</span>
    <span class="flex-grow-1">
        @if($todo)
            <span class="fw-bold d-block">Ada {{ $todo }} tugasan untuk memulihkan GP</span><span class="small text-muted">{{ $card['threat']['text'] }} Jom selamatkan pokokmu</span>
        @elseif(isset($n['none']))
            <span class="fw-bold d-block">Ada GP yang ditolak</span><span class="small text-muted">{{ $card['threat']['text'] }} Lihat sebabnya, kemudian berbincang dengan ayah atau ibu</span>
        @elseif(isset($n['submitted']))
            <span class="fw-bold d-block">Tugasan pemulihan sudah dihantar</span><span class="small text-muted">{{ $card['threat']['text'] }} Menunggu semakan ayah atau ibu</span>
        @else
            <span class="fw-bold d-block">Alhamdulillah, pemulihan kamu disahkan!</span><span class="small text-muted">{{ $card['threat']['text'] }} Lihat kata-kata ayah atau ibu</span>
        @endif
    </span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

<a href="{{ route('child.activities') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <div class="g-ring" data-day-pct style="--p: {{ $t['pct'] ?? 0 }}; --s: 72px"><span>{{ $t['pct'] === null ? '–' : $t['pct'] . '%' }}</span></div>
    <div class="flex-grow-1">
        <div class="fw-bold fs-5">Amalan hari ini — <span data-day-count>{{ $t['done'] }}/{{ $t['applicable'] }}</span></div>
        @if($t['pending'])<div class="small text-muted">⏳ {{ $t['pending'] }} menunggu pengesahan</div>@endif
        <div class="small text-emerald fw-bold">Rekod amalan <i class="bi bi-arrow-right"></i></div>
    </div>
</a>

@include('partials.reading-today', ['hideEmpty' => true])
@include('partials.hadith-today', ['hideEmpty' => true])

@php $quests = array_merge($missions['running'], $missions['waiting']); @endphp
@if($quests)
<div class="g-card g-quest">
    <div class="g-card-title justify-content-between"><span>🎯 Misi saya</span><a href="{{ route('child.missions') }}" class="small">Buka misi</a></div>
    @foreach(array_slice($quests, 0, 2) as $u)
        @include('partials.mission-head', ['forChild' => (int) $c['id'], 'first' => $loop->first])
    @endforeach
</div>
@endif

@php $goals = array_merge($rewards['waiting'], $rewards['running']); @endphp
@if($goals)
<div class="g-card">
    <div class="g-card-title justify-content-between"><span>🎁 Sasaran ganjaran</span><a href="{{ route('child.rewards') }}" class="small">Lihat semua</a></div>
    @foreach(array_slice($goals, 0, 2) as $u)
        @include('partials.reward-progress', ['u' => $u, 'forChild' => (int) $c['id'], 'first' => $loop->first])
    @endforeach
</div>
@endif

@if($together && !$invite)
<a href="{{ route('child.together') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🤝</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">Main bersama</span><span class="small text-muted">Bina masjid, kuiz, dam atau catur dengan adik-beradik, ayah atau ibu</span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($shop)
<a href="{{ route('child.shop') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🛍️</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">Kedai GP</span><span class="small text-muted">
        @if($shop['owed'])🎉 {{ $shop['owed'] }} ganjaran diluluskan! Tunggu ayah atau ibu menyerahkannya
        @elseif($shop['pending'])⏳ {{ $shop['pending'] }} permohonan menunggu jawapan
        @elseif($shop['rejected'])💌 Ada pesanan ayah atau ibu tentang permohonan kamu
        @elseif($shop['open'])Kamu boleh menebus {{ $shop['open'] }} ganjaran dengan GP kamu
        @else Kumpul GP untuk ganjaran pilihan kamu @endif
    </span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@if($games && $games['left'] > 0)
<a href="{{ route('child.games') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🎮</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">Permainan</span><span class="small text-muted">
        Baki masa kamu {{ (int) ceil($games['left'] / 60) }} minit
    </span></span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
@endif

@php $feel = $card['feeling']; $moods = \App\Services\Feelings::MOODS; @endphp
<div class="g-card">
    <div class="g-card-title justify-content-between"><span>💗 Perasaan saya hari ini</span>@if($feel)<a href="{{ route('child.feelings') }}" class="small">Lihat atau ubah</a>@endif</div>
    @if($feel)
        <div class="d-flex align-items-center gap-3">
            <span class="g-mood-face">{{ $moods[$feel['mood']][0] }}</span>
            <div><div class="fw-bold">{{ $moods[$feel['mood']][1] }}</div>
            @if($feel['parent_reply'])<div class="small">💌 {{ $feel['parent_reply'] }}</div>@endif</div>
        </div>
    @else
        <div class="g-mood-strip">
            @foreach(['gembira', 'tenang', 'penat', 'sedih', 'marah'] as $k)
                <a href="{{ route('child.feelings', ['pilih' => $k]) }}"><span>{{ $moods[$k][0] }}</span>{{ $moods[$k][1] }}</a>
            @endforeach
            <a href="{{ route('child.feelings') }}"><span><i class="bi bi-three-dots"></i></span>Lain-lain</a>
        </div>
    @endif
</div>

@php $next = array_values(array_filter($t['items']['scheduled'], fn($i) => $i['status'] === null || $i['status'] === 'rejected')); @endphp
@if($next)
<div class="g-card">
    <div class="g-card-title">⬜ Belum dilakukan</div>
    <ul class="g-list">
        @foreach(array_slice($next, 0, 5) as $it)
            @include('child._item', ['it' => $it, 'date' => today_str()])
        @endforeach
    </ul>
    @if(count($next) > 5)<a href="{{ route('child.activities') }}" class="small fw-bold">Lihat semua ({{ count($next) }})</a>@endif
</div>
@elseif($t['applicable'])
<div class="g-card text-center">
    <div style="font-size:2.5rem">🎉</div>
    <div class="fw-bold">Alhamdulillah! Semua amalan sasaran hari ini telah direkod.</div>
    <div class="small text-muted">Teruskan istiqamah, sedikit tetapi berterusan.</div>
</div>
@endif

<div class="g-card">
    <div class="g-card-title justify-content-between"><span>📅 Minggu ini</span><a href="{{ route('child.progress') }}" class="small">Prestasi saya</a></div>
    @include('partials.week', ['week' => $week])
</div>

@if($c['daily_note'])
<div class="g-card"><div class="g-card-title">📌 Fokus daripada ayah & ibu</div><div>{{ $c['daily_note'] }}</div></div>
@endif

<p class="g-principle mt-3">Lakukan kebaikan kerana Allah. Mata di sini hanyalah tanda usaha kamu, ganjaran sebenar ada di sisi-Nya. 🤲</p>
@include('partials.parents-can-view')
@endsection
