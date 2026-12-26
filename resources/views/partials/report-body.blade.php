{{-- Carta dan domain satu laporan. $r = Reports::build(); $kid = paparan anak (bahasa lebih lembut, tanpa nombor penurunan) --}}
@php
    use App\Services\Reports;
    $kid ??= false; [$unit, $prevName] = Reports::TYPES[$r['type']];
    $last = array_filter($r['points'], fn ($p) => $p['v'] !== null); $last = end($last);
@endphp
<div class="d-flex align-items-center justify-content-between gap-2 my-3">
    <a class="btn btn-sm btn-outline-secondary" href="?jenis={{ $r['type'] }}&tarikh={{ $r['before'] }}" aria-label="{{ $r['prev_label'] }}"><i class="bi bi-chevron-left"></i></a>
    <div class="fw-bold text-center">{{ $r['label'] }}@if($r['running'])<div class="small text-muted fw-normal">masih berjalan</div>@endif</div>
    @if($r['after'])<a class="btn btn-sm btn-outline-secondary" href="?jenis={{ $r['type'] }}&tarikh={{ $r['after'] }}" aria-label="Tempoh seterusnya"><i class="bi bi-chevron-right"></i></a>@else<span style="width:38px"></span>@endif
</div>

@if($r['pct'] === null)
    <div class="g-card g-empty"><div class="e">🌱</div><div class="fw-bold">Belum ada rekod untuk {{ $r['label'] }}</div><div class="small">{{ $kid ? Reports::cheer($r) : 'Carta muncul apabila ada amalan yang dijadualkan dan direkod dalam tempoh ini.' }}</div></div>
@else
<div class="g-card">
    <div class="d-flex align-items-center gap-3">
        <div class="g-ring" style="--p: {{ $r['pct'] }}; --s: 84px"><span>{{ $r['pct'] }}%</span></div>
        <div class="flex-grow-1">
            <div class="fw-bold">Purata pencapaian {{ mb_strtolower($unit) }} ini</div>
            @if($kid)
                <div class="small">{{ Reports::cheer($r) }}</div>
            @elseif($r['delta'] !== null)
                <div class="small">@include('partials.delta', ['v' => $r['delta']]) <span class="text-muted">berbanding {{ $r['prev_label'] }} ({{ $r['prev'] }}%)</span></div>
            @else
                <div class="small text-muted">Tiada rekod {{ mb_strtolower($prevName) }} untuk dibandingkan.</div>
            @endif
        </div>
    </div>
    <div class="g-figs mt-3">
        <div><b>{{ $r['hit'] }}</b>hari mencapai {{ $r['threshold'] }}%</div>
        <div><b>{{ $r['best'] }}</b>hari berturut-turut terbaik</div>
        <div><b>{{ num($r['gp']) }}</b>GP diperoleh</div>
    </div>
</div>

<div class="g-card" data-chart>
    <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-2"><div class="fw-bold">📈 {{ $r['type'] === 'tahun' ? 'Purata setiap bulan' : 'Pencapaian setiap hari' }}</div>
        <div class="g-chart-read" data-chart-read aria-live="polite">{{ $last ? $last['name'] . ': ' . $last['v'] . '%' : '' }}</div></div>
    @include('charts.trend', ['points' => $r['points'], 'threshold' => $r['threshold']])
    <div class="small text-muted"><i class="g-key g-key-median"></i>Sasaran istiqamah {{ $r['threshold'] }}%</div>
</div>

@if($r['type'] === 'bulan')
<div class="g-card"><div class="g-card-title">📅 Kalendar istiqamah</div>@include('charts.calendar', ['days' => $r['days'], 'from' => $r['from'], 'to' => $r['to']])</div>
@endif

<div class="g-card">
    <div class="g-card-title">⚖️ Keseimbangan domain</div>
    <div class="row g-3 align-items-center">
        @if(count($r['domains']) >= 3)
        <div class="col-md-5">
            @include('charts.radar', ['domains' => $r['domains']])
            <div class="d-flex justify-content-center flex-wrap gap-3 small text-muted"><span><i class="g-key"></i>{{ $unit }} ini</span>@if(!array_filter($r['domains'], fn ($d) => $d['prev'] === null))<span><i class="g-key g-key-median"></i>{{ $prevName }}</span>@endif</div>
        </div>
        @endif
        <div class="col">
            @foreach($r['domains'] as $d)
                <div class="d-flex justify-content-between gap-2 small fw-semibold {{ $loop->first ? '' : 'mt-2' }}"><span>{{ $d['icon'] }} {{ $d['name'] }}</span>
                    <span class="text-nowrap">@if($d['delta'] !== null && (!$kid || $d['delta'] > 0))@include('partials.delta', ['v' => $d['delta']]) @endif{{ $d['pct'] }}%</span></div>
                <div class="progress mt-1" style="height:.5rem"><div class="progress-bar" style="width: {{ $d['pct'] }}%"></div></div>
            @endforeach
        </div>
    </div>
</div>
@endif
