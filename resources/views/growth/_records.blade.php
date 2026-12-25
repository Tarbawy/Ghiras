@php use App\Services\Growth; @endphp
<div class="g-card">
    <div class="g-card-title">🗓️ Rekod ukuran</div>
    @forelse($records as $r)
        <div class="border-bottom py-2 d-flex gap-2">
            <div class="flex-grow-1" style="min-width:0">
                <div class="fw-bold">{{ tarikh($r['measured_on'], false) }}</div>
                <div class="d-flex flex-wrap gap-1 my-1">
                    @foreach(Growth::NUMBERS as $k => [$label, $unit, , , $icon])
                        @if($r[$k] !== null)<span class="g-chip" title="{{ $label }}">{{ $icon }} {{ in_array($k, ['height_cm', 'weight_kg'], true) ? '' : $label }} {{ (float) $r[$k] }} {{ $unit }}</span>@endif
                    @endforeach
                    @foreach(Growth::TEXTS as $k => [$label, , , $icon])
                        @if($r[$k] !== null)<span class="g-chip">{{ $icon }} {{ $label }} <bdi>{{ $r[$k] }}</bdi></span>@endif
                    @endforeach
                </div>
                <div class="small text-muted">@if($at = Growth::ages($c, $r['measured_on'])){{ umur($at['masihi']) }} · {{ umur($at['hijri']) }} Hijrah · @endif Direkod oleh {{ (int) $r['recorded_by'] === \App\Support\Ctx::actorId() ? ($isParent ? 'anda' : 'kamu') : ($r['recorder'] ?? 'pengguna lama') }}</div>
                @if($r['note'])<div class="small g-pre"><bdi>{{ $r['note'] }}</bdi></div>@endif
            </div>
            @if(Growth::canEdit($r, \App\Support\Ctx::actorId(), $isParent))
                <div class="d-flex gap-1 align-items-start">
                    <a href="{{ $url('growth', ['ubah' => $r['id']]) }}#ukur" class="btn btn-sm btn-light border" title="Betulkan" aria-label="Betulkan rekod {{ tarikh($r['measured_on'], false) }}"><i class="bi bi-pencil"></i></a>
                    <form method="post" action="{{ $url('growth.delete', ['record' => $r['id']]) }}" data-confirm="Padam rekod ukuran ini?">@csrf<button class="btn btn-sm btn-light border text-danger" title="Padam" aria-label="Padam rekod {{ tarikh($r['measured_on'], false) }}"><i class="bi bi-trash"></i></button></form>
                </div>
            @endif
        </div>
    @empty
        <div class="g-empty small"><div class="e">📏</div>Belum ada ukuran. Mulakan dengan tinggi dan berat hari ini.</div>
    @endforelse
</div>
