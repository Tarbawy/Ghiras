{{-- $passage: QuranText::passage(). $translation (pilihan): nombor ayat => terjemahan. Teks Tanzil dipaparkan tanpa ubahan. --}}
@php $tr = $translation ?? []; @endphp
<div class="g-quran" data-quran>
    @if($passage['bismillah'])<div class="g-bismillah" lang="ar" dir="rtl">{{ $passage['bismillah'] }}</div>@endif
    <div class="g-ayat" lang="ar" dir="rtl">
        @foreach($passage['ayat'] as $n => $text)<span class="g-ayah"><span>{!! \App\Services\QuranText::html($text) !!}</span> <span class="g-ayah-no" aria-label="Ayat {{ $n }}">&#x06DD;{{ \App\Services\QuranText::digits($n) }}</span> @isset($tr[$n])<span class="g-ayah-tr" lang="ms" dir="ltr">{{ $n }}. {{ $tr[$n] }}</span>@endisset</span>
        @endforeach
    </div>
</div>
<div class="small text-muted mt-2">Teks: <a href="https://tanzil.net" target="_blank" rel="noopener">Tanzil Project</a>{{ $tr ? ' · Terjemahan: Abdullah Muhammad Basmeih' : '' }}</div>
