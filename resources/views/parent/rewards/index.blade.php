@extends('layouts.app', ['title' => 'Ganjaran'])
@section('content')
<h1 class="h4 mb-1">🎁 Ganjaran (thawab)</h1>
<p class="small text-muted">Tetapkan sasaran GP bagi satu tempoh dan ganjaran yang dijanjikan. GP dan XP anak tidak ditolak apabila ganjaran diserahkan.</p>
<div class="d-flex flex-wrap gap-2 mb-3">
    <a href="{{ route('parent.rewards.create') }}" class="btn btn-primary"><i class="bi bi-person"></i> Sasaran perseorangan</a>
    <a href="{{ route('parent.rewards.create', ['jenis' => 'kumpulan']) }}" class="btn btn-outline-primary"><i class="bi bi-people"></i> Sasaran kumpulan</a>
</div>

@if($board['waiting'])
<div class="g-section-title">🎉 Tercapai, belum diserahkan ({{ count($board['waiting']) }})</div>
@foreach($board['waiting'] as $u)
<div class="g-card">
    @include('partials.reward-progress')
    <form method="post" action="{{ route('parent.rewards.give', $u['goal']['id']) }}" class="mt-3">
        @csrf
        @if($u['child_id'] !== null)<input type="hidden" name="child_id" value="{{ $u['child_id'] }}">@endif
        <input type="hidden" name="start" value="{{ $u['start'] }}">
        <label class="form-label small fw-semibold mb-1" for="m{{ $loop->index }}">Kata-kata penghargaan (pilihan)</label>
        <input class="form-control mb-2" id="m{{ $loop->index }}" name="message" maxlength="255" placeholder="cth. Ibu nampak kamu bangun Subuh sendiri setiap hari. Syabas!">
        <div class="d-flex gap-2">
            <button class="btn btn-gold flex-grow-1">🎁 Tandakan telah diserahkan</button>
            <a href="{{ route('parent.rewards.edit', $u['goal']['id']) }}" class="btn btn-outline-secondary" aria-label="Urus sasaran"><i class="bi bi-pencil"></i></a>
        </div>
    </form>
</div>
@endforeach
@endif

@foreach(['running' => '🎯 Sedang berjalan', 'upcoming' => '📅 Akan datang'] as $k => $label)
@if($board[$k])
<div class="g-section-title">{{ $label }}</div>
@foreach($board[$k] as $u)
<div class="g-card">
    @include('partials.reward-progress')
    <a href="{{ route('parent.rewards.edit', $u['goal']['id']) }}" class="small fw-bold d-inline-block mt-2"><i class="bi bi-pencil"></i> Urus sasaran</a>
</div>
@endforeach
@endif
@endforeach

@if(!$board['running'] && !$board['upcoming'] && !$board['waiting'])
<div class="g-card g-empty"><div class="e">🎁</div><div class="fw-bold">Belum ada sasaran ganjaran</div><p class="small mb-0">Mulakan dengan sasaran yang kecil dan dekat, contohnya seminggu, supaya anak cepat merasai kejayaan.</p></div>
@endif

@if($given)
<div class="g-section-title">🏆 Telah diserahkan</div>
<div class="g-card">
    @foreach($given as $w)
    <div class="d-flex align-items-center gap-2 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
        <span class="fs-4">{{ $w['icon'] }}</span>
        <div class="small flex-grow-1">
            <div class="fw-semibold">{{ $w['reward'] }}</div>
            <div class="text-muted">{{ $w['scope'] === 'group' ? '👥 Kumpulan' : $w['avatar'] . ' ' . $w['child'] }} · {{ $w['title'] }} · {{ num($w['gp']) }}/{{ num($w['target_gp']) }} GP · {{ tarikh(substr($w['created_at'], 0, 10), false, true) }}</div>
            @if($w['message'])<div>💌 {{ $w['message'] }}</div>@endif
        </div>
        <form method="post" action="{{ route('parent.rewards.ungive', $w['id']) }}" data-confirm="Batalkan penyerahan ini? Ganjaran akan kembali ke senarai menunggu.">@csrf<button class="btn btn-sm btn-light border">Batal</button></form>
    </div>
    @endforeach
</div>
@endif

@if($board['missed'])
<details class="g-card mt-3">
    <summary class="fw-bold">Tempoh yang belum tercapai ({{ count($board['missed']) }})</summary>
    <p class="small text-muted mt-2 mb-1">Hanya ibu bapa melihat senarai ini. Jika kerap berlaku, sasaran mungkin terlalu tinggi. Hargai usaha anak dan rendahkan sasaran seterusnya.</p>
    @foreach(array_slice($board['missed'], 0, 20) as $u)
    <div class="small border-top py-2">{{ $u['goal']['icon'] }} <strong>{{ $u['goal']['title'] }}</strong> · {{ $u['child_id'] === null ? '👥 Kumpulan' : $u['child']['avatar'] . ' ' . $u['child']['name'] }} · {{ tarikh($u['start'], false, true) }} – {{ tarikh($u['end'], false, true) }} · {{ num($u['gp']) }}/{{ num($u['target']) }} GP</div>
    @endforeach
</details>
@endif
@endsection
