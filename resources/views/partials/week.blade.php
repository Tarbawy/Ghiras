{{-- Jalur 7 hari: $week = [tarikh => pct|null] --}}
<div class="g-week">
    @foreach($week as $d => $p)
        @php $lv = $p === null ? 'na' : ($p >= 90 ? 'l4' : ($p >= 70 ? 'l3' : ($p >= 40 ? 'l2' : ($p > 0 ? 'l1' : '')))); @endphp
        <div>
            <div class="d">{{ DAY_NAMES[(int) date('N', strtotime($d)) - 1] }}</div>
            <div class="c {{ $lv }}" title="{{ tarikh($d) }}: {{ $p === null ? 'tiada amalan' : $p . '%' }}">{{ $p === null ? '–' : $p }}</div>
        </div>
    @endforeach
</div>
