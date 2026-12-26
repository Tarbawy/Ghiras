{{-- Matan, terjemahan dan rujukan hadith. $h: hadith atau tugasannya. $hafal (pilihan): perkataan boleh disembunyikan; 'all' = mula tanpa teks. --}}
@php $hafal ??= null; @endphp
<div class="g-quran g-hadith {{ $h['translation'] ? 'with-tr' : '' }}" data-quran>
    @if($hafal)
    <div class="g-hafal-bar" data-hafal-bar data-start="{{ $hafal === 'all' ? 4 : 0 }}" hidden>
        <button type="button" class="btn btn-sm btn-light border" data-hafal="-1"><i class="bi bi-eye"></i> Tunjuk</button>
        <span class="g-hafal-level" data-hafal-level aria-live="polite"></span>
        <button type="button" class="btn btn-sm btn-primary" data-hafal="1"><i class="bi bi-eye-slash"></i> Sembunyi</button>
    </div>
    @endif
    <div class="g-matn" lang="ar" dir="rtl" @if($hafal) data-hafal-text @endif>@foreach(\App\Services\Hadiths::words($h['matn']) as $w){{ $loop->first ? '' : ' ' }}<span class="g-w">{{ $w }}</span>@endforeach</div>
    @if($h['translation'])<div class="g-ayah-tr g-pre">{{ $h['translation'] }}</div>@endif
</div>
<div class="small text-muted mt-2">📚 {{ \App\Services\Hadiths::reference($h) }}{{ $h['is_excerpt'] ? ' · petikan daripada hadith yang lebih panjang' : '' }}</div>
