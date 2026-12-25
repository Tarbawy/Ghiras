@extends('layouts.app', ['title' => 'Misi khas'])
@section('content')
<h1 class="h4 mb-1">🎯 Misi khas</h1>
<p class="small text-muted">Cabaran bertempoh untuk seorang anak atau dijayakan bersama. Apabila misi cukup, anda mengesahkannya dan anak menerima bonus XP dan GP.</p>
<a href="{{ route('parent.missions.create') }}" class="btn btn-primary mb-3"><i class="bi bi-plus-lg"></i> Cipta misi</a>

@foreach(['waiting' => '🎉 Cukup, menunggu pengesahan anda', 'running' => '🎯 Sedang berjalan', 'upcoming' => '📅 Akan datang'] as $k => $label)
@if($board[$k])
<div class="g-section-title">{{ $label }}{{ $k === 'waiting' ? ' (' . count($board[$k]) . ')' : '' }}</div>
@foreach($board[$k] as $u)
@php $m = $u['mission']; @endphp
<div class="g-card g-quest">
    @include('partials.mission-head')
    <div class="mt-2">
    @foreach($u['tasks'] as $p)
        <div class="small d-flex gap-2 py-1"><span>{{ $p['ok'] && $k !== 'upcoming' ? '✅' : $p['task']['icon'] }}</span><span class="flex-grow-1">{{ $p['task']['name'] }}</span>
            <span class="text-muted text-end text-nowrap">@if($k === 'upcoming'){{ \App\Services\Missions::targetLabel($p['task']) }}@else @include('partials.mission-task')@endif</span></div>
        @if($p['shared'] && $k !== 'upcoming')
        <div class="d-flex flex-wrap gap-1 mb-1">@foreach($p['each'] as $cid => $e)<span class="g-chip">{{ $m['members'][$cid]['avatar'] }} {{ $m['members'][$cid]['name'] }} {{ num($e['have']) }}</span>@endforeach</div>
        @endif
    @endforeach
    </div>
    @if($k === 'waiting')
    <form method="post" action="{{ route('parent.missions.confirm', $m['id']) }}" class="mt-2">
        @csrf
        @if($u['child_id'] !== null)<input type="hidden" name="child_id" value="{{ $u['child_id'] }}">@endif
        <label class="form-label small fw-semibold mb-1" for="mm{{ $loop->index }}">Kata-kata penghargaan (pilihan)</label>
        <input class="form-control mb-2" id="mm{{ $loop->index }}" name="message" maxlength="255" placeholder="cth. Ayah bangga melihat kamu bersungguh-sungguh sampai akhir.">
        <button class="btn btn-gold w-100">🎉 Sahkan misi{{ $m['bonus'] ? ' dan beri +' . $m['bonus'] . ' XP & GP' : '' }}</button>
    </form>
    @endif
    <div class="d-flex flex-wrap gap-3 small fw-bold mt-2">
        @if($k !== 'upcoming')
            @foreach($u['child_id'] !== null ? [$u['child_id'] => $u['child']] : $m['members'] as $cid => $c)
            <a href="{{ route('parent.missions.show', [$m['id'], $cid]) }}"><i class="bi bi-calendar3"></i> {{ $u['child_id'] !== null ? 'Kalendar dan pembetulan' : $c['name'] }}</a>
            @endforeach
        @endif
        <a href="{{ route('parent.missions.edit', $m['id']) }}"><i class="bi bi-pencil"></i> Urus misi</a>
    </div>
</div>
@endforeach
@endif
@endforeach

@if(!$board['waiting'] && !$board['running'] && !$board['upcoming'])
<div class="g-card g-empty"><div class="e">🎯</div><div class="fw-bold">Belum ada misi</div><p class="small mb-0">Mulakan dengan misi yang pendek, contohnya seminggu, supaya anak cepat merasai kejayaan.</p></div>
@endif

<div class="g-section-title">💡 Mulakan daripada contoh</div>
<div class="g-ideas">
    @foreach($ideas as $key => $i)<a href="{{ route('parent.missions.create', ['contoh' => $key]) }}"><span>{{ $i['icon'] }}</span>{{ $i['title'] }}</a>@endforeach
</div>

@if($given)
<div class="g-section-title">🏆 Telah dijayakan</div>
<div class="g-card">
    @foreach($given as $w)
    <div class="d-flex align-items-center gap-2 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
        <span class="fs-4">{{ $w['icon'] }}</span>
        <div class="small flex-grow-1">
            <div class="fw-semibold">{{ $w['title'] }}</div>
            <div class="text-muted">{{ $w['scope'] === 'group' ? '👥 ' : $w['avatar'] . ' ' }}{{ implode(', ', $w['names']) }} · {{ tarikh($w['completed_on'], false, true) }}{{ $w['bonus'] ? ' · +' . $w['bonus'] : '' }}</div>
            @if($w['message'])<div>💌 {{ $w['message'] }}</div>@endif
            <a href="{{ route('parent.missions.create', ['salin' => $w['mission_id']]) }}">Salin misi</a>
        </div>
        <form method="post" action="{{ route('parent.missions.unconfirm', $w['mission_id']) }}" data-confirm="Batalkan pengesahan ini? Bonus XP dan GP akan ditarik balik dan misi kembali menunggu.">@csrf<input type="hidden" name="child_id" value="{{ $w['child_id'] }}"><button class="btn btn-sm btn-light border">Batal</button></form>
    </div>
    @endforeach
</div>
@endif

@if($board['ended'])
<details class="g-card mt-3">
    <summary class="fw-bold">Tamat tanpa mencukupi sasaran ({{ count($board['ended']) }})</summary>
    <p class="small text-muted mt-2 mb-1">Tiada mata ditolak. Jika ada hari yang terlupa ditanda atau uzur, betulkan di kalendar dan misi boleh disahkan. Jika tidak, hargai usahanya dan salin misi ini dengan sasaran yang lebih ringan.</p>
    @foreach($board['ended'] as $u)
    <div class="small border-top py-2">{{ $u['mission']['icon'] }} <strong>{{ $u['mission']['title'] }}</strong> · {{ $u['child_id'] === null ? '👥 Bersama' : $u['child']['avatar'] . ' ' . $u['child']['name'] }} · {{ $u['pct'] }}%
        <div class="d-flex flex-wrap gap-3 fw-bold">
            @foreach($u['child_id'] !== null ? [$u['child_id'] => $u['child']] : $u['mission']['members'] as $cid => $c)<a href="{{ route('parent.missions.show', [$u['mission']['id'], $cid]) }}">Kalendar {{ $c['name'] }}</a>@endforeach
            <a href="{{ route('parent.missions.create', ['salin' => $u['mission']['id']]) }}">Salin misi</a>
        </div></div>
    @endforeach
</details>
@endif
@endsection
