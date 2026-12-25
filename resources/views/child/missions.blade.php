@extends('layouts.app', ['title' => 'Misi saya'])
@section('content')
@php $me = (int) $c['id']; $active = array_merge($board['waiting'], $board['running']); @endphp
<div class="d-flex align-items-center justify-content-between mb-3">
    <h1 class="h4 mb-0">🎯 Misi saya</h1>
    @if($active && count($dates) > 1)
        <div class="btn-group btn-group-sm">
            @foreach($dates as $d)
                <a href="?tarikh={{ $d }}" class="btn {{ $d === $date ? 'btn-primary' : 'btn-outline-primary' }}">{{ $d === today_str() ? 'Hari ini' : ($d === date('Y-m-d', strtotime('-1 day')) ? 'Semalam' : tarikh($d, false, true)) }}</a>
            @endforeach
        </div>
    @endif
</div>

<div id="misi-aktif">
@forelse($active as $u)
@php $m = $u['mission']; $may = \App\Services\Missions::childMayTick($m, $date); @endphp
<div class="g-card g-quest">
    @include('partials.mission-head', ['forChild' => $me])
    @if($m['note'])<div class="small mt-2">💌 {{ $m['note'] }}</div>@endif
    @if($u['achieved'])<div class="small text-emerald fw-bold mt-2">Alhamdulillah, kamu berjaya! Tunggu ayah atau ibu mengesahkan misi ini.</div>@endif
    <ul class="g-list mt-2">
    @foreach($u['tasks'] as $id => $p)
        @php $t = $p['task']; $e = $p['each'][$me] ?? null; $r = $e['days'][$date] ?? null; $st = $r['status'] ?? null;
             $byParent = $r && $r['by'] && $r['by'] !== $me; $icon = ['done' => '✅', 'pending' => '⏳', 'partial' => '🟡', 'excused' => '⚪'][$st] ?? ''; @endphp
        @continue(!$e)
        <li class="g-item flex-wrap {{ $st === 'done' ? 'is-done' : '' }}" id="tugasan-{{ $id }}">
            <div class="emoji">{{ $t['icon'] }}</div>
            <div class="body">
                <div class="name">{{ $t['name'] }}</div>
                <div class="meta">@include('partials.mission-task', ['me' => $me])</div>
                @if($t['activity_id'] && $may && $st !== 'done')<a class="small fw-bold" href="{{ route('child.activities', $date === today_str() ? [] : ['tarikh' => $date]) }}#amalan-{{ $t['activity_id'] }}">Rekod di Amalan <i class="bi bi-arrow-right"></i></a>@endif
            </div>
            @if($t['activity_id'] || !$may || $byParent)
                @if($icon)<span class="g-check {{ $st === 'done' ? 'done' : '' }}" aria-label="{{ ['done' => 'Dibuat', 'pending' => 'Menunggu pengesahan', 'partial' => 'Sebahagian', 'excused' => 'Dikecualikan'][$st] }}">{{ $icon }}</span>@endif
            @elseif($t['measure'] === 'total')
                <form method="post" action="{{ route('child.missions') }}" data-refresh="#misi-aktif" class="d-flex align-items-center gap-1">
                    @csrf
                    <input type="hidden" name="task" value="{{ $id }}"><input type="hidden" name="date" value="{{ $date }}">
                    <input type="number" inputmode="numeric" name="qty" min="1" max="9999" value="{{ $r['qty'] ?: '' }}" required class="form-control form-control-sm text-center px-1" style="width:68px" placeholder="{{ $t['unit'] }}" aria-label="Jumlah {{ $t['unit'] }} pada hari ini">
                    <button class="btn btn-sm btn-primary" name="status" value="done">Simpan</button>
                    @if($st === 'done')<button class="btn btn-sm btn-light border" name="status" value="clear" formnovalidate aria-label="Buang rekod hari ini"><i class="bi bi-x-lg"></i></button>@endif
                </form>
            @elseif($t['measure'] === 'once' && $e['ok'] && $st !== 'done')
                <span class="g-check done" aria-label="Sudah siap">✅</span>
            @else
                <form method="post" action="{{ route('child.missions') }}" data-refresh="#misi-aktif">
                    @csrf
                    <input type="hidden" name="task" value="{{ $id }}"><input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="status" value="{{ $st === 'done' ? 'clear' : 'done' }}">
                    <button class="g-check {{ $st === 'done' ? 'done' : 'g-check-open' }}" aria-label="{{ $st === 'done' ? 'Buang tanda' : 'Tanda' }} {{ $t['name'] }}">{{ $icon }}</button>
                </form>
            @endif
        </li>
    @endforeach
    </ul>
    <details class="mt-2">
        <summary class="small fw-bold text-purple">Lihat kalendar misi</summary>
        @foreach($u['tasks'] as $p)
            @if(isset($p['each'][$me]) && $p['task']['measure'] !== 'once')
            <div class="small fw-bold mt-3 mb-1">{{ $p['task']['icon'] }} {{ $p['task']['name'] }}</div>
            @include('partials.mission-calendar', ['e' => $p['each'][$me], 'total' => $p['task']['measure'] === 'total'])
            @endif
        @endforeach
    </details>
</div>
@empty
<div class="g-card g-empty small"><div class="e">🎯</div>Tiada misi buat masa ini. Kamu boleh mencadangkan satu misi kepada ayah atau ibu!</div>
@endforelse
</div>

@if($board['upcoming'])
<div class="g-section-title">📅 Akan datang</div>
@foreach($board['upcoming'] as $u)
<div class="g-card g-quest">
    @include('partials.mission-head', ['forChild' => $me])
    @if($u['mission']['note'])<div class="small mt-2">💌 {{ $u['mission']['note'] }}</div>@endif
    <ul class="small mb-0 mt-2 ps-3">@foreach($u['mission']['tasks'] as $t)<li>{{ $t['name'] }} · {{ \App\Services\Missions::targetLabel($t) }}</li>@endforeach</ul>
</div>
@endforeach
@endif

@if($given)
<div class="g-section-title">🏆 Misi yang telah dijayakan</div>
<div class="g-card">
    @foreach($given as $w)
    <div class="d-flex gap-3 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
        <span class="fs-3">{{ $w['icon'] }}</span>
        <div class="small flex-grow-1">
            <div class="fw-bold">{{ $w['title'] }}</div>
            <div class="text-muted">{{ $w['scope'] === 'group' ? 'Bersama keluarga · ' : '' }}{{ $w['bonus'] ? '+' . $w['bonus'] . ' XP & GP · ' : '' }}{{ tarikh($w['completed_on'], false) }}</div>
            @if($w['message'])<div class="mt-1">💌 {{ $w['message'] }}</div>@endif
        </div>
    </div>
    @endforeach
</div>
@endif

@if($board['ended'])
<div class="g-section-title">🌱 Misi yang telah tamat</div>
<div class="g-card">
    @foreach($board['ended'] as $u)
    <div class="d-flex gap-3 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
        <span class="fs-3">{{ $u['mission']['icon'] }}</span>
        <div class="small flex-grow-1"><div class="fw-bold">{{ $u['mission']['title'] }}</div>
        @foreach($u['tasks'] as $p)<div class="text-muted">{{ $p['task']['name'] }}: @include('partials.mission-task', ['me' => $me])</div>@endforeach</div>
    </div>
    @endforeach
    <div class="small text-emerald fw-bold mt-2">Setiap usaha kamu tetap bernilai. Jom cuba lagi pada misi seterusnya!</div>
</div>
@endif
@endsection
