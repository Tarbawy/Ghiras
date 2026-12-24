{{-- Gambar tahap pokok bersama haiwan yang mengganggunya. $icon = ikon tahap, $threat = TreeThreat::from() atau null --}}
<div class="g-scene {{ mb_strlen($icon) > 2 ? 'is-wide' : '' }} {{ $threat ? 'is-' . $threat['state'] : '' }}" @if($threat) role="img" aria-label="{{ $threat['text'] }}" @endif>
    <div class="g-tree">{{ $icon }}</div>
    @if($threat && $threat['state'] === 'safe')
        <span class="g-spark">✨</span><span class="g-spark">🦋</span>
    @elseif($threat)
        @for($i = 0; $i < $threat['count']; $i++)<span class="g-pest"><i>{{ $threat['icon'] }}</i></span>@endfor
    @endif
</div>
