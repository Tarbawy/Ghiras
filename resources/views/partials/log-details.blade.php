{{-- Butiran satu rekod: borang khas, nota dan gambar. $l = activity_logs, $photoRoute; pilihan: $full, $canDelete --}}
@php
    use App\Services\ActivityForms;
    $det = ActivityForms::decode($l['details'] ?? null);
    $def = $det ? ActivityForms::type($det['type']) : null;
@endphp
@if($det && empty($full))
    <div class="g-det">{{ $def['icon'] }} <bdi @if($det['type'] === 'vocab') dir="ltr" @endif>{{ ActivityForms::summary($det) }}</bdi></div>
@elseif($det)
    <div class="g-det">
        @foreach($det['fields'] as $k => $v)
            <div><span class="text-muted">{{ rtrim(str_replace(' (pilihan)', '', $def['fields'][$k]['label'] ?? $k), '?') }}:</span> <bdi class="g-pre">{{ $v }}</bdi></div>
        @endforeach
        @if($det['rows'])<ul class="mb-0 ps-3">@foreach($det['rows'] as $r)<li>@if($det['type'] === 'vocab')<bdi class="fw-bold">{{ $r['perkataan'] }}</bdi> = <bdi>{{ $r['makna'] }}</bdi>@if(!empty($r['ayat']))<div class="text-muted"><bdi>{{ $r['ayat'] }}</bdi></div>@endif @else<bdi>{{ ActivityForms::rowText($det['type'], $r) }}</bdi>@endif</li>@endforeach</ul>@endif
    </div>
@endif
@if(!empty($l['note']))<div class="g-det">📝 <bdi>{{ $l['note'] }}</bdi></div>@endif
@if(!empty($l['photo_path']))
    <div class="d-flex align-items-center gap-2 mt-1">
        <a href="{{ route($photoRoute, $l['id']) }}" data-photo><img src="{{ rel_route($photoRoute, $l['id']) }}" alt="Gambar bukti" class="g-proof" loading="lazy"></a>
        @if(!empty($canDelete))<form method="post" action="{{ route('parent.photo.delete', $l['id']) }}" data-confirm="Padam gambar ini? Rekod amalan akan kekal.">@csrf<button class="btn btn-sm btn-link text-muted p-0">Padam gambar</button></form>@endif
    </div>
@endif
