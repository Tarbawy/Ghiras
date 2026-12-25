{{-- Kalendar satu tugasan bagi seorang anak. $e = kemajuan taskProgress(); $total = tugasan berjumlah; $pick = boleh tekan hari untuk membetulkan --}}
@php $pick ??= false; $lead = (int) date('N', strtotime(array_key_first($e['days']))) - 1; @endphp
<div class="g-cal">
    @foreach(DAY_NAMES as $n)<div class="h">{{ $n }}</div>@endforeach
    @for($i = 0; $i < $lead; $i++)<div></div>@endfor
    @foreach($e['days'] as $d => $r)
        @php
            $future = $d > today_str();
            $label = ['done' => 'dibuat', 'pending' => 'menunggu pengesahan', 'partial' => 'sebahagian', 'excused' => 'uzur', 'off' => 'tidak dijadualkan'][$r['status']] ?? ($future ? 'akan datang' : 'belum dibuat');
            $cls = 'c ' . ($r['status'] ? 'is-' . $r['status'] : ($future ? 'is-future' : '')) . ($d === today_str() ? ' is-today' : '');
            $mark = $total && $r['qty'] ? num($r['qty']) : (['done' => '✓', 'pending' => '⏳', 'partial' => '½', 'excused' => 'uzur'][$r['status']] ?? '');
            $aria = tarikh($d) . ': ' . $label;
        @endphp
        @if($pick && !$future)
            <button type="button" class="{{ $cls }}" data-pick="{{ $d }}" title="{{ $aria }}" aria-label="{{ $aria }}">{{ (int) substr($d, 8) }}<small>{{ $mark }}</small></button>
        @else
            <div class="{{ $cls }}" title="{{ $aria }}" role="img" aria-label="{{ $aria }}">{{ (int) substr($d, 8) }}<small>{{ $mark }}</small></div>
        @endif
    @endforeach
</div>
