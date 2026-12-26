@extends('layouts.app', ['title' => 'Amalan'])
@section('content')
@php $isToday = $date === today_str(); @endphp
<div class="d-flex align-items-center justify-content-between mb-2">
    <h1 class="h4 mb-0">📋 Amalan {{ $isToday ? 'hari ini' : '' }}</h1>
    @if(count($dates) > 1)
        <div class="btn-group btn-group-sm">
            @foreach($dates as $d)
                <a href="?tarikh={{ $d }}" class="btn {{ $d === $date ? 'btn-primary' : 'btn-outline-primary' }}">{{ $d === today_str() ? 'Hari ini' : ($d === date('Y-m-d', strtotime('-1 day')) ? 'Semalam' : tarikh($d, false, true)) }}</a>
            @endforeach
        </div>
    @endif
</div>
<div class="small text-muted mb-3">{{ tarikh($date) }}</div>

<div class="g-card d-flex align-items-center gap-3">
    <div class="g-ring" data-day-pct style="--p: {{ $day['pct'] ?? 0 }}"><span>{{ $day['pct'] === null ? '–' : $day['pct'] . '%' }}</span></div>
    <div class="flex-grow-1">
        <div class="fw-bold">Selesai <span data-day-count>{{ $day['done'] }}/{{ $day['applicable'] }}</span></div>
        <div class="progress mt-1"><div class="progress-bar" data-day-bar style="width: {{ $day['pct'] ?? 0 }}%"></div></div>
    </div>
</div>

@include('partials.reading-today', ['hideEmpty' => false])
@include('partials.hadith-today', ['hideEmpty' => false])

<div class="g-card">
    @php $cur = null; @endphp
    <ul class="g-list">
    @forelse($day['items']['scheduled'] as $it)
        @if($cur !== $it['domain_id'])
            @php $cur = $it['domain_id']; @endphp
            <li class="g-domain-head">{{ $it['domain_icon'] }} {{ $it['domain_name'] }}</li>
        @endif
        @include('child._item', ['it' => $it, 'date' => $date])
    @empty
        <li class="g-empty"><div class="e">🌤️</div>Tiada amalan sasaran hari ini.</li>
    @endforelse
    </ul>
</div>

@if($day['items']['repeatable'])
<div class="g-card" id="kebaikan-tambahan">
    <div class="g-card-title">➕ Kebaikan tambahan</div>
    <p class="small text-muted mb-1">Lakukan kebaikan ini bila-bila masa. Setiap kali dilakukan, rekodkan di sini. Tersilap? Tekan <strong>Batalkan</strong> pada rekod itu.</p>
    <ul class="g-list">
    @foreach($day['items']['repeatable'] as $it)
        <li class="g-item" id="amalan-{{ $it['activity_id'] }}">
            <div class="emoji">{{ $it['icon'] ?: '📌' }}</div>
            <div class="body">
                <div class="name">{{ $it['name'] }}</div>
                <div class="meta">Hari ini: {{ $it['count'] }}{{ $it['unit_label'] ? ' × ' . $it['unit_label'] : ' kali' }}@if($it['pending']) · ⏳ {{ $it['pending'] }} menunggu @endif · +{{ $it['points'] }} XP{{ $it['per_unit'] ? '/' . $it['unit_label'] : '' }}</div>
                @foreach($it['logs'] as $l)
                    @php
                        $has = $l['details'] || $l['note'] || $l['photo_path'];
                        $canFix = $it['verification'] !== 'parent' && !\App\Services\Tracker::lockedForChild($l, \App\Support\Ctx::actorId());
                        $canUndo = $canFix && (int) $l['logged_by'] === \App\Support\Ctx::actorId();
                        $what = $it['name'] . ' pukul ' . date('g:i A', strtotime($l['created_at']));
                        $url = route('child.entry', ['activity' => $it['activity_id'], 'tarikh' => $date, 'log' => $l['id']]);
                    @endphp
                    <div class="g-log">
                        <div class="d-flex align-items-center flex-wrap gap-2 small">
                            <span title="{{ status_meta($l['status'])[0] }}">{{ status_meta($l['status'])[1] }} {{ date('g:i A', strtotime($l['created_at'])) }}@if($it['per_unit']) · {{ $l['quantity'] }} {{ $it['unit_label'] }}@endif</span>
                            @if($canFix)
                                <a href="{{ $url }}" class="g-note-link" aria-label="Ubah {{ $what }}">Ubah</a>
                            @elseif($has && $it['verification'] !== 'parent')
                                <a href="{{ $url }}" class="g-note-link" aria-label="Lihat {{ $what }}">Lihat</a>
                            @endif
                            @if($canUndo)
                            <form method="post" action="{{ route('child.record') }}" data-refresh="#kebaikan-tambahan" data-offline="{{ $it['name'] }}" @if($has) data-confirm="Batalkan rekod ini? Tulisan dan gambar akan hilang." @endif>
                                @csrf
                                <input type="hidden" name="activity_id" value="{{ $it['activity_id'] }}"><input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="mode" value="undo"><input type="hidden" name="log_id" value="{{ $l['id'] }}">
                                <button class="btn btn-sm btn-outline-danger" aria-label="Batalkan {{ $what }}">Batalkan</button>
                            </form>
                            @endif
                        </div>
                        @if($has)@include('partials.log-details', ['l' => $l, 'photoRoute' => 'child.photo'])@endif
                    </div>
                @endforeach
                @if($it['verification'] !== 'parent' && !\App\Services\ActivityForms::needsEntry($it))
                    <a href="{{ route('child.entry', ['activity' => $it['activity_id'], 'tarikh' => $date]) }}" class="g-note-link"><i class="bi bi-pencil"></i> {{ $it['photo_mode'] === 'off' ? 'Rekod dengan nota' : 'Rekod dengan nota atau gambar' }}</a>
                @endif
            </div>
            @if($it['verification'] !== 'parent' && \App\Services\ActivityForms::needsEntry($it))
            <a href="{{ route('child.entry', ['activity' => $it['activity_id'], 'tarikh' => $date]) }}" class="g-check g-check-open text-decoration-none" aria-label="Isi {{ $it['name'] }}"><i class="bi bi-pencil-fill"></i></a>
            @elseif($it['verification'] !== 'parent')
            <form method="post" action="{{ route('child.record') }}" data-refresh="#kebaikan-tambahan" data-offline="{{ $it['name'] }}" class="d-flex align-items-center gap-1">
                @csrf
                <input type="hidden" name="activity_id" value="{{ $it['activity_id'] }}"><input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="mode" value="done">
                @if($it['per_unit'])<input type="number" name="qty" min="1" max="99" value="1" class="form-control form-control-sm text-center" style="width:56px">@endif
                <button class="btn btn-primary rounded-4" data-add style="height:44px" aria-label="Rekod {{ $it['name'] }}"><i class="bi bi-plus-lg"></i></button>
            </form>
            @endif
        </li>
    @endforeach
    </ul>
</div>
@endif

<p class="g-principle mt-3">🤲 <strong>Amanah:</strong> tandakan hanya amalan yang benar-benar dilakukan. Allah Maha Melihat.</p>
@endsection
