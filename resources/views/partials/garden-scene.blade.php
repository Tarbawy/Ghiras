{{-- Kebun seorang anak: langit, pokok, bunga dan tetamu. $lvl, $bloom, $threat; $small = gambar kecil --}}
@php $small ??= false; $guests = $bloom['guests']; @endphp
<div class="g-sky is-{{ \App\Services\Garden::phase() }} {{ $small ? 'is-sm' : '' }}" data-sky>
    @include('partials.sky', ['button' => !$small])
    @include('partials.tree', ['level' => $lvl['level'], 'bloom' => $bloom, 'threat' => $threat])
    @unless($small)
        @if(in_array('burung', $guests, true))<span class="g-guest is-burung" aria-hidden="true">🐦</span>@endif
        @if(in_array('rama', $guests, true))<span class="g-guest is-rama" aria-hidden="true">🦋</span>@endif
        @if(in_array('lebah', $guests, true))<span class="g-guest is-lebah" aria-hidden="true">🐝</span>@endif
        <span class="g-flies" aria-hidden="true">@for($i = 0; $i < 6; $i++)<i></i>@endfor</span>
    @endunless
</div>
