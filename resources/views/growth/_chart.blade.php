{{-- $title, $unit, $points [[tarikh, nilai]], $ref [[tarikh, -2, median, +2]] (pilihan) --}}
@php
    $ref = $ref ?? [];
    [$W, $H, $L, $R, $T, $B] = [360, 210, 34, 14, 14, 24];
    $from = strtotime($points[0][0]); $to = strtotime(end($points)[0]); $span = max(1, $to - $from);
    $ys = array_merge(array_column($points, 1), array_column($ref, 1), array_column($ref, 3));
    $range = max(1, max($ys) - min($ys));
    $step = collect([1, 2, 5, 10, 20, 50])->first(fn ($s) => $range / $s <= 5, 50);
    $lo = floor((min($ys) - $step * .2) / $step) * $step; $hi = ceil((max($ys) + $step * .2) / $step) * $step;
    $x = fn ($d) => round($L + (strtotime($d) - $from) / $span * ($W - $L - $R), 1);
    $y = fn ($v) => round($T + ($hi - $v) / ($hi - $lo) * ($H - $T - $B), 1);
    $path = fn (array $pts) => 'M' . implode('L', array_map(fn ($p) => $x($p[0]) . ' ' . $y($p[1]), $pts));
    $bulan = fn ($d) => mb_substr(explode(' ', tarikh($d, false))[1], 0, 3) . ' ' . substr($d, 0, 4);
    $band = $ref ? $path(array_merge(array_map(fn ($r) => [$r[0], $r[3]], $ref), array_map(fn ($r) => [$r[0], $r[1]], array_reverse($ref)))) . 'Z' : '';
    $last = end($points);
@endphp
<div data-chart>
    <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-2"><div class="fw-bold">{{ $title }} ({{ $unit }})</div>
        <div class="g-chart-read" data-chart-read aria-live="polite">{{ $bulan($last[0]) }}: {{ $last[1] }} {{ $unit }}</div></div>
    <svg class="g-chart" viewBox="0 0 {{ $W }} {{ $H }}" role="group" aria-label="Carta {{ mb_strtolower($title) }}">
        @for($v = $lo; $v <= $hi + .001; $v += $step)
            <line class="grid" x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $y($v) }}" y2="{{ $y($v) }}"/><text x="{{ $L - 6 }}" y="{{ $y($v) + 4 }}" text-anchor="end">{{ $v }}</text>
        @endfor
        <text x="{{ $L }}" y="{{ $H - 6 }}">{{ $bulan($points[0][0]) }}</text>
        <text x="{{ $W - $R }}" y="{{ $H - 6 }}" text-anchor="end">{{ $bulan($last[0]) }}</text>
        @if($ref)
            <path class="band" d="{{ $band }}"/>
            <path class="median" d="{{ $path(array_map(fn ($r) => [$r[0], $r[2]], $ref)) }}"/>
        @endif
        <path class="line" d="{{ $path($points) }}"/>
        @foreach($points as $p)
            @php $tip = tarikh($p[0], false) . ': ' . $p[1] . ' ' . $unit; @endphp
            <g class="pt" tabindex="0" role="img" aria-label="{{ $tip }}" data-tip="{{ $tip }}"><circle class="dot" cx="{{ $x($p[0]) }}" cy="{{ $y($p[1]) }}" r="4.5"/><circle class="hit" cx="{{ $x($p[0]) }}" cy="{{ $y($p[1]) }}" r="13"/></g>
        @endforeach
    </svg>
    @if($ref)
        <div class="d-flex flex-wrap gap-3 small text-muted"><span><i class="g-key"></i>{{ $c['name'] }}</span><span><i class="g-key g-key-median"></i>Median WHO</span><span><i class="g-key g-key-band"></i>Julat biasa WHO</span></div>
    @endif
</div>
