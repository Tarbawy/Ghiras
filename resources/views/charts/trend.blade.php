{{-- Garis pencapaian 0-100%. $points = Reports::build()['points'], $threshold. Atribut warna digunakan dalam PDF; CSS app.css mengatasinya dalam pelayar. --}}
@php
    [$W, $H, $L, $R, $T, $B] = [360, 170, 34, 12, 12, 24];
    $n = count($points); $step = ($W - $L - $R) / max(1, $n); $each = $n > 12 ? 5 : 1;
    $x = fn ($i) => round($L + ($i + .5) * $step, 1);
    $y = fn ($v) => round($T + (100 - $v) / 100 * ($H - $T - $B), 1);
    $path = ''; $pen = 'M';
    foreach ($points as $i => $p) {
        if ($p['v'] === null) { $pen = 'M'; continue; }
        $path .= $pen . $x($i) . ' ' . $y($p['v']) . ' '; $pen = 'L';
    }
@endphp
<svg xmlns="http://www.w3.org/2000/svg" class="g-chart" viewBox="0 0 {{ $W }} {{ $H }}" width="{{ $W }}" height="{{ $H }}" role="group" aria-label="Carta trend pencapaian">
    @foreach([0, 50, 100] as $v)
        <line class="grid" stroke="#e5e7eb" x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $y($v) }}" y2="{{ $y($v) }}"/><text x="{{ $L - 6 }}" y="{{ $y($v) + 4 }}" text-anchor="end" font-size="{{ isset($print) ? 8 : 10 }}" fill="#64748b">{{ $v }}%</text>
    @endforeach
    <line class="median" stroke="#94a3b8" stroke-width="1.2" stroke-dasharray="5 4" x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ $y($threshold) }}" y2="{{ $y($threshold) }}"/>
    @if($path)<path class="line" fill="none" stroke="#059669" stroke-width="2" d="{{ trim($path) }}"/>@endif
    @foreach($points as $i => $p)
        @if(($i % $each === 0 && $n - 1 - $i >= $each / 2) || $i === $n - 1)<text x="{{ $x($i) }}" y="{{ $H - 6 }}" text-anchor="middle" font-size="{{ isset($print) ? 8 : 10 }}" fill="#64748b">{{ $p['x'] }}</text>@endif
        @if($p['v'] !== null)
            @php $tip = $p['name'] . ': ' . $p['v'] . '%'; @endphp
            <g class="pt" tabindex="0" role="img" aria-label="{{ $tip }}" data-tip="{{ $tip }}"><circle class="dot" fill="#059669" stroke="#ffffff" stroke-width="{{ $n > 12 ? 1 : 2 }}" cx="{{ $x($i) }}" cy="{{ $y($p['v']) }}" r="{{ $n > 12 ? 3 : 4.5 }}"/>@empty($print)<rect class="hit" x="{{ round($L + $i * $step, 1) }}" y="{{ $T }}" width="{{ round($step, 1) }}" height="{{ $H - $T - $B }}"/>@endempty</g>
        @endif
    @endforeach
</svg>
