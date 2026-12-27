{{-- Kebun bersama bulan ini. $garden = Garden::family(). Semua pokok sama besar dan bunga tidak dinamakan, supaya adik-beradik tidak dibandingkan. --}}
@php
    $open = array_column(array_filter($garden['gifts'], fn ($g) => $g['open']), 'code');
    $kids = $garden['children'];
    $shown = min(160, $garden['flowers']);
@endphp
<div class="g-card g-garden p-0">
    <div class="g-sky g-sky-family is-{{ \App\Services\Garden::phase() }}" data-sky>
        @include('partials.sky', ['button' => true])
        <svg class="g-family" viewBox="0 0 400 300" role="img" aria-label="Kebun keluarga dengan {{ $garden['flowers'] }} kuntum bunga">
            @if(in_array('pelangi', $open, true))<g class="g-rainbow" fill="none" stroke-width="6" opacity=".6">@foreach(['#ef4444', '#f59e0b', '#fde047', '#22c55e', '#3b82f6', '#8b5cf6'] as $i => $col)<path d="M{{ 40 + $i * 6 }} 150a{{ 160 - $i * 6 }} {{ 130 - $i * 6 }} 0 0 1 {{ 320 - $i * 12 }} 0" stroke="{{ $col }}"/>@endforeach</g>@endif
            <path class="g-mound" d="M-20 190Q200 66 420 190V300H-20z"/>
            <g transform="translate(200 130)"><path d="M-30 0v-26h60V0z" fill="#fef3c7"/><path d="M-37-24L0-52l37 28z" fill="#b45309"/><path d="M-6 0v-16a6 6 0 0 1 12 0V0z" fill="#7c2d12"/><g class="g-window"><rect x="-23" y="-19" width="11" height="10" rx="1.5"/><rect x="12" y="-19" width="11" height="10" rx="1.5"/></g></g>
            @if(in_array('kolam', $open, true))<g transform="translate(200 268)"><ellipse rx="56" ry="17" fill="#a8a29e"/><ellipse rx="50" ry="13.5" fill="#38bdf8"/><ellipse class="g-ripple" rx="22" ry="5" fill="none" stroke="#fff" stroke-opacity=".7"/><g class="g-fish"><path d="M-9 0q8-6 16 0l6-4v8l-6-4q-8 6-16 0z" fill="#fb923c"/></g></g>@endif
            @foreach($kids as $c)
                @php
                    [$leaf, $fruit] = \App\Services\Garden::KINDS[$loop->index % count(\App\Services\Garden::KINDS)];
                    // Lebih daripada empat anak: pokok berselang-seli ke belakang dan ke hadapan supaya nama tidak terlindung
                    $many = count($kids) > 4;
                    $x = round(400 / count($kids) * ($loop->index + .5));
                    $y = $many ? [172, 226][$loop->index % 2] : 196;
                    $k = $many ? round(min(.74, 5.2 / count($kids)), 2) : .92;
                @endphp
                <g transform="translate({{ $x }} {{ $y }}) scale({{ $k }})">
                    <ellipse rx="26" ry="4" fill="#0b3b24" opacity=".22"/>
                    <g class="g-sway" style="animation-delay:-{{ $loop->index * .9 }}s"><path d="M-5 1c3-12 3-24 1-38h8c-2 14-2 26 2 38z" fill="#7b4b2a"/>
                        <g fill="{{ $leaf }}"><circle cx="-17" cy="-46" r="17"/><circle cx="17" cy="-46" r="17"/><circle cy="-62" r="21"/><circle cy="-42" r="16"/></g>
                        <g fill="#fff" opacity=".2"><circle cx="-7" cy="-69" r="9"/><circle cx="-20" cy="-51" r="7"/><circle cx="13" cy="-52" r="7"/></g>
                        <g fill="{{ $fruit }}">@foreach([[-19, -40], [-3, -56], [15, -58], [6, -38], [21, -42], [-12, -66]] as [$fx, $fy])<circle cx="{{ $fx }}" cy="{{ $fy }}" r="3.4"/>@endforeach</g></g>
                    <text y="{{ $many ? 19 : 17 }}" text-anchor="middle" @if($many) style="font-size:16px" @endif>{{ \Illuminate\Support\Str::limit($c['name'], $many ? 8 : 11, '…') }}</text>
                </g>
            @endforeach
            @for($i = 0; $i < $shown; $i++)
                @php
                    // Taburan tetap: bunga lama kekal di tempatnya apabila bunga baharu tumbuh, dan kolam tidak ditindih
                    $try = $i;
                    do {
                        $fx = 8 + fmod(abs(sin($try * 12.9898 + 1) * 43758.5453), 1) * 384;
                        $fy = 250 + fmod(abs(sin($try * 78.233 + 2) * 24634.6345), 1) * 42;
                        $try += 1000;
                    } while (abs($fx - 200) < 66 && abs($fy - 268) < 26);
                    $new = $i >= $garden['flowers'] - $garden['today'];
                @endphp
                <g transform="translate({{ round($fx, 1) }} {{ round($fy, 1) }})"><path d="M0 0v7" stroke="#2f7d32" stroke-width="1.5"/><g class="g-bloom {{ $new ? 'is-new' : '' }}"><path transform="scale(.62)" d="M0-7.6a3.9 3.9 0 0 1 3.6 5.4a3.9 3.9 0 1 1 .9 7a3.9 3.9 0 0 1-9 0a3.9 3.9 0 1 1 .9-7A3.9 3.9 0 0 1 0-7.6z" fill="{{ ['#fff', '#fde68a', '#fbcfe8', '#ddd6fe', '#fecaca'][$i % 5] }}"/><circle r="1.7" fill="#f59e0b"/></g></g>
            @endfor
        </svg>
        @if(in_array('burung', $open, true))<span class="g-guest is-burung" aria-hidden="true">🐦</span>@endif
        @if(in_array('rama', $open, true))<span class="g-guest is-rama" aria-hidden="true">🦋</span>@endif
        <span class="g-flies" aria-hidden="true">@for($i = 0; $i < 6; $i++)<i></i>@endfor</span>
    </div>
    <div class="p-3 text-center">
        <div class="fw-bold fs-5">{{ $garden['flowers'] ? num($garden['flowers']) . ' kuntum bunga bulan ini' : 'Kebun baharu menunggu bunga pertama' }}</div>
        <div class="small text-muted">{{ $garden['today'] ? "🌼 {$garden['today']} mekar hari ini. " : '' }}{{ $garden['before'] ? 'Bulan lepas: ' . num($garden['before']) . ' kuntum.' : '' }}</div>
        @if($garden['next'])
            <div class="progress progress-gold mt-3"><div class="progress-bar" style="width: {{ (int) floor($garden['flowers'] / $garden['next']['need'] * 100) }}%"></div></div>
            <div class="small text-muted mt-1">{{ $garden['next']['left'] }} kuntum lagi untuk membuka {{ $garden['next']['icon'] }} {{ $garden['next']['name'] }}</div>
        @else
            <div class="small text-emerald fw-bold mt-2">MasyaAllah! Kebun keluarga lengkap bulan ini.</div>
        @endif
    </div>
</div>
<div class="g-gifts mt-3">
    @foreach($garden['gifts'] as $g)
        <div class="g-level {{ $g['open'] ? 'reached' : 'locked' }}"><div class="i">{{ $g['icon'] }}</div><div class="n">{{ ucfirst($g['name']) }}</div><div class="n">{{ $g['need'] }} bunga</div></div>
    @endforeach
</div>
