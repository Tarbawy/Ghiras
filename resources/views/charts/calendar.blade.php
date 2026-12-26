{{-- Kalendar konsistensi sebulan. $days = [tarikh => peratus|null], $from, $to --}}
<div class="g-cal g-heat">
    @foreach(DAY_NAMES as $n)<div class="h">{{ $n }}</div>@endforeach
    @for($i = 1; $i < (int) date('N', strtotime($from)); $i++)<div></div>@endfor
    @for($d = $from; $d <= $to; $d = date('Y-m-d', strtotime("$d +1 day")))
        @php $p = $days[$d] ?? null; $tip = tarikh($d) . ': ' . ($d > today_str() ? 'akan datang' : ($p === null ? 'tiada kiraan' : $p . '%')); @endphp
        <div class="c {{ $p === null ? 'is-off' : ($p >= 90 ? 'l4' : ($p >= 70 ? 'l3' : ($p >= 40 ? 'l2' : ($p > 0 ? 'l1' : '')))) }} {{ $d === today_str() ? 'is-today' : '' }}" title="{{ $tip }}" role="img" aria-label="{{ $tip }}">{{ (int) substr($d, 8) }}</div>
    @endfor
</div>
<div class="d-flex flex-wrap align-items-center gap-2 small text-muted mt-2 g-heat-key"><span>Kurang</span><i></i><i class="l1"></i><i class="l2"></i><i class="l3"></i><i class="l4"></i><span>Lebih</span></div>
