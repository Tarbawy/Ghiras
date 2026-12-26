{{-- Keseimbangan domain. $domains = Reports::build()['domains'] (sekurang-kurangnya 3). Dalam PDF ($print) paksi bernombor kerana emoji tidak disokong. --}}
@php
    $ds = array_values($domains); $n = count($ds); [$cx, $cy, $r] = [150, 128, 96];
    $pt = fn ($i, $v) => round($cx + $r * $v / 100 * sin(2 * M_PI * $i / $n), 1) . ',' . round($cy - $r * $v / 100 * cos(2 * M_PI * $i / $n), 1);
    $poly = fn (callable $f) => implode(' ', array_map(fn ($i) => $pt($i, $f($i)), range(0, $n - 1)));
    $hasPrev = !array_filter($ds, fn ($d) => $d['prev'] === null);
@endphp
<svg xmlns="http://www.w3.org/2000/svg" class="g-chart g-radar" viewBox="0 0 300 256" width="300" height="256" role="img" aria-label="Carta keseimbangan domain: {{ implode(', ', array_map(fn ($d) => $d['name'] . ' ' . $d['pct'] . '%', $ds)) }}">
    @foreach([50, 100] as $v)<polygon class="grid" fill="none" stroke="#e5e7eb" points="{{ $poly(fn () => $v) }}"/>@endforeach
    @foreach($ds as $i => $d)
        @php [$ex, $ey] = explode(',', $pt($i, 100)); [$tx, $ty] = explode(',', $pt($i, 116)); @endphp
        <line class="grid" stroke="#e5e7eb" x1="{{ $cx }}" y1="{{ $cy }}" x2="{{ $ex }}" y2="{{ $ey }}"/>
        <text class="ax" x="{{ $tx }}" y="{{ $ty + 5 }}" text-anchor="middle" font-size="{{ isset($print) ? 11 : 15 }}" fill="#334155">{{ isset($print) ? $i + 1 : $d['icon'] }}@empty($print)<title>{{ $d['name'] }}</title>@endempty</text>
    @endforeach
    @if($hasPrev)<polygon class="was" fill="none" stroke="#94a3b8" stroke-width="1.5" stroke-dasharray="5 4" points="{{ $poly(fn ($i) => $ds[$i]['prev']) }}"/>@endif
    <polygon class="now" fill="#059669" fill-opacity="0.18" stroke="#059669" stroke-width="2" points="{{ $poly(fn ($i) => $ds[$i]['pct']) }}"/>
</svg>
