{{-- Pokok anak sebagai SVG. $level = tahap 1-8; pilihan: $bloom = Garden::bloom(), $threat = TreeThreat::from() --}}
@php
    $level = max(1, min(8, (int) $level));
    $dates = $bloom['dates'] ?? [];
    $near = ($threat['state'] ?? null) === 'near';
    $mask = 'gigit' . \Illuminate\Support\Str::random(6);
    // Tempat bunga: di tanah bagi pokok kecil (tahap 1-3), pada daun bagi pokok besar
    $slots = match (true) {
        $level <= 3 => [[34, 172], [168, 170], [6, 166], [194, 176], [56, 180], [146, 181], [-20, 178], [218, 166], [18, 184], [182, 185], [-42, 168], [240, 180], [76, 184], [124, 184]],
        $level === 4 => [[100, 66], [78, 84], [123, 82], [100, 96], [88, 72], [114, 69], [70, 98], [131, 98], [86, 107], [115, 108], [100, 82], [75, 72], [127, 70], [100, 112]],
        default => [[100, 42], [62, 72], [138, 70], [100, 88], [78, 52], [123, 50], [48, 94], [153, 93], [80, 106], [121, 106], [82, 76], [118, 74], [64, 112], [138, 113]],
    };
    $shift = $level === 8 ? 50 : 0;
@endphp
<div class="g-scene is-l{{ $level }} {{ $level === 8 ? 'is-wide' : '' }} {{ $threat ?? null ? 'is-' . $threat['state'] : '' }}" @if($threat ?? null) role="img" aria-label="{{ $threat['text'] }}" @endif>
    <svg class="g-tree" viewBox="0 0 {{ $level === 8 ? 300 : 200 }} 190" aria-hidden="true">
        @if($near)
        <mask id="{{ $mask }}"><rect width="300" height="190" fill="#fff"/>
            @foreach($level <= 3 ? [[132, 118, 9], [140, 108, 7], [72, 106, 7]] : ($level === 4 ? [[142, 92, 9], [139, 78, 7], [62, 86, 7]] : [[167 + $shift, 84, 12], [161 + $shift, 66, 9], [36 + $shift, 80, 9]]) as [$x, $y, $r])<circle cx="{{ $x }}" cy="{{ $y }}" r="{{ $r }}" fill="#000"/>@endforeach
        </mask>
        @endif
        <ellipse cx="{{ 100 + $shift }}" cy="184" rx="{{ [0, 34, 34, 36, 40, 60, 60, 60, 128][$level] }}" ry="6" fill="#0b3b24" opacity=".22"/>
        <g class="g-sway" @if($near) mask="url(#{{ $mask }})" @endif>
        @if($level <= 3)
            <path d="M58 184c6-20 24-28 42-28s36 8 42 28z" fill="#8a5a34"/><path d="M66 180c8-13 20-19 34-19s14 2 20 5c-20-1-38 4-54 14z" fill="#a9734a"/>
            @if($level === 1)
                <g transform="rotate(-14 100 146)"><path d="M100 118c16 6 22 20 20 32-2 10-10 16-20 16s-18-6-20-16c-2-12 4-26 20-32z" fill="#7a4424"/><path d="M100 118c16 6 22 20 20 32-13-6-27-6-40 0-2-12 4-26 20-32z" fill="#b9783f"/><path d="M92 129c-4 4-6 9-6 14" stroke="#e8b47c" stroke-width="3" stroke-linecap="round" fill="none"/></g>
                <path d="M101 121c-1-8 2-13 7-16" stroke="#65a30d" stroke-width="4" stroke-linecap="round" fill="none"/><path d="M107 106c2-7 8-10 15-9-1 7-7 11-15 9z" fill="#84cc16"/>
            @elseif($level === 2)
                <path d="M100 162c-2-16 1-30 0-46" stroke="#4d9a2a" stroke-width="6" stroke-linecap="round" fill="none"/>
                <path d="M100 118c-4-18-20-27-39-24 2 17 19 28 39 24z" fill="#65b32e"/><path d="M100 118c4-21 21-31 42-27-3 19-21 31-42 27z" fill="#84cc3a"/>
                <path d="M98 116c-9-8-18-13-28-17M103 116c9-9 19-15 30-19" stroke="#3f7d1f" stroke-width="2" stroke-linecap="round" fill="none" opacity=".55"/>
            @else
                <path d="M100 162c-3-28 3-56 0-86" stroke="#4d8f2c" stroke-width="7" stroke-linecap="round" fill="none"/>
                <path d="M99 142c-5-15-20-22-37-19 3 14 18 23 37 19z" fill="#4f9d2f"/><path d="M101 128c5-17 21-25 40-21-3 16-20 26-40 21z" fill="#6bbd35"/>
                <path d="M99 106c-6-17-22-24-39-20 3 15 20 25 39 20z" fill="#65b32e"/><path d="M101 94c5-16 20-24 37-20-3 15-19 25-37 20z" fill="#84cc3a"/>
                <path d="M100 80c-12-12-12-28 0-41 12 13 12 29 0 41z" fill="#9bdc4d"/><path d="M100 76V50" stroke="#4d8f2c" stroke-width="2" stroke-linecap="round" opacity=".5"/>
            @endif
        @else
            @foreach($level === 8 ? [[-12, 74, .62], [186, 74, .62], [50, 0, 1]] : [[0, 0, 1]] as [$tx, $ty, $k])
            <g transform="translate({{ $tx }} {{ $ty }}) scale({{ $k }})">
                @if($level === 4)
                    <path d="M95 182c3-26 2-46 1-70h8c-1 24-2 44 2 70z" fill="#8a5a34"/><path d="M99 140c-6-10-12-15-20-20M102 134c5-9 11-13 18-17" stroke="#8a5a34" stroke-width="4" stroke-linecap="round" fill="none"/>
                    <g fill="#2f8f4e"><circle cx="78" cy="98" r="22"/><circle cx="123" cy="98" r="22"/><circle cx="100" cy="78" r="29"/><circle cx="100" cy="106" r="20"/></g>
                    <g fill="#43b063"><circle cx="77" cy="91" r="16"/><circle cx="119" cy="91" r="15"/><circle cx="97" cy="71" r="22"/></g>
                    <g fill="#74d186" opacity=".75"><circle cx="89" cy="62" r="9"/><circle cx="71" cy="85" r="6"/><circle cx="115" cy="84" r="6"/></g>
                @else
                    @php [$a, $b, $c] = $level === 6 ? ['#d9629a', '#f08fbb', '#fbc4dc'] : ['#1f7f45', '#35a45a', '#6acb7e']; @endphp
                    <path d="M84 184c8-20 8-44 5-74h22c-3 30-3 54 6 74-5-3-9-4-13-2-6-3-14-2-20 2z" fill="#7b4b2a"/><path d="M92 176c4-20 5-42 3-62h5c1 24 0 44-3 61z" fill="#a06a3f"/>
                    <path d="M93 132c-9-12-18-18-30-23M108 128c8-11 17-17 28-22" stroke="#7b4b2a" stroke-width="7" stroke-linecap="round" fill="none"/>
                    <g fill="{{ $a }}"><circle cx="54" cy="92" r="30"/><circle cx="147" cy="92" r="30"/><circle cx="72" cy="62" r="33"/><circle cx="130" cy="60" r="33"/><circle cx="100" cy="48" r="32"/><circle cx="82" cy="104" r="25"/><circle cx="119" cy="105" r="25"/></g>
                    <g fill="{{ $b }}"><circle cx="54" cy="84" r="22"/><circle cx="142" cy="83" r="22"/><circle cx="74" cy="56" r="25"/><circle cx="125" cy="54" r="25"/><circle cx="99" cy="42" r="24"/><circle cx="99" cy="80" r="27"/></g>
                    <g fill="{{ $c }}" opacity=".75"><circle cx="88" cy="32" r="10"/><circle cx="64" cy="48" r="8"/><circle cx="117" cy="43" r="8"/><circle cx="45" cy="77" r="7"/><circle cx="134" cy="74" r="7"/><circle cx="91" cy="69" r="8"/></g>
                    @if($level >= 7)
                    @foreach([[56, 104], [90, 60], [110, 118], [144, 100], [132, 38], [72, 86], [106, 24], [92, 112]] as [$x, $y])<g><circle cx="{{ $x }}" cy="{{ $y }}" r="7.5" fill="#dc2626"/><circle cx="{{ $x - 2.4 }}" cy="{{ $y - 2.6 }}" r="2" fill="#fecaca"/><path d="M{{ $x }} {{ $y - 6 }}q1-4 4-5" stroke="#5b3a1e" stroke-width="1.6" fill="none"/></g>@endforeach
                    @endif
                @endif
            </g>
            @endforeach
        @endif
        @if($level > 3)
            @include('partials.blooms', ['dates' => $dates, 'slots' => $slots, 'shift' => $shift, 'today' => $bloom['today'] ?? false, 'stem' => false])
        @endif
        </g>
        @if($level <= 3)
            @include('partials.blooms', ['dates' => $dates, 'slots' => $slots, 'shift' => 0, 'today' => $bloom['today'] ?? false, 'stem' => true])
        @endif
    </svg>
    @if(($threat['state'] ?? null) === 'safe')
        <span class="g-spark">✨</span><span class="g-spark">🦋</span>
    @elseif($threat ?? null)
        @for($i = 0; $i < $threat['count']; $i++)<span class="g-pest"><i>{{ $threat['icon'] }}</i></span>@endfor
    @endif
</div>
