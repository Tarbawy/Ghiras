@php use App\Support\Hijri; @endphp
<div class="g-card mt-2">
    <div class="g-card-title">🎂 Umur {{ $isParent ? $c['name'] : 'kamu' }}</div>
    @if($ages)
        @php $next = \App\Services\Growth::nextBirthdays($c); $left = fn ($d) => (int) (new DateTime('today'))->diff(new DateTime($d))->days; @endphp
        <div class="g-ages">
            <div><small>Masihi</small><div class="v">{{ umur($ages['masihi']) }}</div>
                <small>Lahir {{ tarikh($c['birth_date'], false) }}</small><small>Hari lahir {{ $left($next['masihi']) }} hari lagi</small></div>
            <div><small>Hijrah</small><div class="v">{{ umur($ages['hijri']) }}</div>
                <small>Lahir {{ Hijri::format($c['birth_date'], (int) $c['birth_hijri_adj']) }}</small><small>Hari lahir {{ $left($next['hijri']) }} hari lagi</small></div>
        </div>
        <div class="form-text">Setahun Hijrah lebih pendek kira-kira 11 hari, jadi umur Hijrah lebih cepat bertambah. Tarikh Hijrah mungkin berbeza sehari daripada takwim rasmi.
            @if($isParent)<a href="{{ route('parent.children.edit', $c['id']) }}">Laraskan tarikh lahir</a>@endif</div>
    @elseif($isParent)
        <p class="mb-2">Tarikh lahir belum diisi, jadi umur dan analisis belum dapat dikira.</p>
        <a class="btn btn-sm btn-primary" href="{{ route('parent.children.edit', $c['id']) }}">Isi tarikh lahir</a>
    @else
        <p class="mb-0">Minta ayah atau ibu mengisi tarikh lahir kamu untuk melihat umur dalam tahun Masihi dan Hijrah.</p>
    @endif
</div>
