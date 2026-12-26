@php use App\Services\QuranText; @endphp
@if($error)
    <div class="alert alert-warning mb-0">{{ $error }}</div>
@else
    <div class="g-card-title justify-content-between"><span>{{ QuranText::ref($passage['surah'], $passage['from'], $passage['to']) }}</span><span class="g-chip">{{ QuranText::sizeLabel($size) }}</span></div>
    @if($translation)<div class="mb-2">@include('partials.quran-tr-button')</div>@endif
    <div class="g-quran-scroll" tabindex="0">@include('partials.quran-passage')</div>
    @include('partials.quran-no-translation')
    @php $over = array_filter($plans, fn ($p) => $p['over']); @endphp
    @if($over)
        <div class="g-principle mt-3">
            <div class="fw-bold mb-1">⚠️ Petikan ini melebihi had satu sesi untuk {{ implode(', ', array_map(fn ($p) => $p['child']['name'], $over)) }}.</div>
            <div class="form-check"><input class="form-check-input" type="radio" name="split" value="1" id="sp1" checked><label class="form-check-label" for="sp1">Bahagikan, satu sesi sehari</label></div>
            <ul class="small mb-2">
                @foreach($over as $p)
                    @php $s = array_map(fn ($x) => $x[0] === $x[1] ? $x[0] : "$x[0]–$x[1]", $p['sessions']); @endphp
                    <li>{{ $p['child']['name'] }}: @if(count($s) === 1)satu sesi sahaja, kerana satu ayat tidak dipecahkan @else{{ count($s) }} sesi (ayat {{ implode(', ', array_slice($s, 0, 8)) }}{{ count($s) > 8 ? ' …' : '' }})@endif</li>
                @endforeach
            </ul>
            <div class="form-check"><input class="form-check-input" type="radio" name="split" value="0" id="sp0"><label class="form-check-label" for="sp0">Teruskan sebagai satu sesi</label></div>
        </div>
    @elseif($plans)
        <div class="small text-emerald fw-bold mt-2"><i class="bi bi-check-circle"></i> Sesuai untuk satu sesi.</div>
    @endif
@endif
