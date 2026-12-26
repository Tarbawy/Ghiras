{{-- Perubahan dalam mata peratus. Bentuk dan tanda membawa makna, bukan warna sahaja. --}}
@if($v > 0)<span class="g-chip g-chip-emerald" title="Meningkat {{ $v }} mata peratus">▲ +{{ $v }}</span>@elseif($v < 0)<span class="g-chip g-chip-fire" title="Menurun {{ -$v }} mata peratus">▼ −{{ -$v }}</span>@else<span class="g-chip" title="Tiada perubahan">＝ 0</span>@endif
