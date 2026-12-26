{{-- Langit, matahari, bulan dan bukit. Warna mengikut kelas is-fajar | is-siang | is-senja | is-malam pada .g-sky (kebun.js mengemaskininya). $button = boleh ditukar dengan sentuhan --}}
@php $moon = \App\Services\Garden::moon(); @endphp
<svg class="g-stars" viewBox="0 0 400 200" preserveAspectRatio="xMidYMin slice" aria-hidden="true">
    @foreach([[22, 30], [58, 74], [91, 22], [128, 58], [163, 18], [205, 44], [246, 20], [282, 66], [312, 30], [352, 82], [380, 24], [36, 112], [190, 88], [334, 118], [112, 98]] as $i => [$x, $y])<circle cx="{{ $x }}" cy="{{ $y }}" r="{{ [1.1, 1.7, 1.3][$i % 3] }}" style="animation-delay:{{ $i % 5 * .7 }}s"/>@endforeach
</svg>
<span class="g-cloud"></span><span class="g-cloud"></span>
@if($button ?? false)<button type="button" class="g-orb" data-orb aria-label="Tukar waktu di kebun">@else<span class="g-orb">@endif
    <svg class="g-sun" viewBox="-20 -20 40 40" aria-hidden="true"><circle r="17" fill="#fde047" opacity=".3"/><circle r="11" fill="#fbbf24"/></svg>
    <svg class="g-moon" viewBox="-14 -14 28 28" aria-hidden="true"><circle r="10" fill="#475569" opacity=".55"/><path d="{{ $moon['path'] }}" fill="#fef9c3"/></svg>
@if($button ?? false)</button>@else</span>@endif
<svg class="g-hills" viewBox="0 0 400 120" preserveAspectRatio="none" aria-hidden="true"><path class="h1" d="M0 60C60 20 120 24 190 52S330 20 400 48V120H0z"/><path class="h2" d="M0 86C80 58 150 66 220 80S340 66 400 78V120H0z"/><path class="h3" d="M0 102C110 88 270 88 400 101V120H0z"/></svg>
