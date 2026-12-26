{{-- Senarai muhasabah. $items; pilihan: $replyChild (id anak) untuk borang balasan ibu bapa --}}
@php use App\Services\Muhasabah; @endphp
@foreach($items as $r)
<div class="g-card">
    <div class="d-flex justify-content-between small text-muted"><span>{{ tarikh($r['reflect_date']) }}</span>@if(!$r['is_shared'])<span>🔒 Untuk diri sendiri</span>@elseif(empty($replyChild))<span>👀 Dikongsi</span>@endif</div>
    @if(isset($r['masked']))
        <div class="small mt-1">Catatan ini disimpan untuk diri sendiri dan tidak dipaparkan kepada ibu bapa.</div>
    @else
        @if($r['kept'])<div class="small mt-1">Azam sebelumnya: {{ Muhasabah::KEPT[$r['kept']][0] }} {{ Muhasabah::KEPT[$r['kept']][1] }}</div>@endif
        @foreach(Muhasabah::QUESTIONS as $k => [$ico, $ask])
            @if($r[$k])<div class="mt-2"><div class="small text-muted">{{ $ico }} {{ ['grateful' => 'Disyukuri', 'improve' => 'Ingin diperbaiki', 'resolve' => 'Azam'][$k] }}</div><div class="g-pre" dir="auto">{{ $r[$k] }}</div></div>@endif
        @endforeach
        @if($r['parent_reply'] && $r['is_shared'])<div class="g-det mt-2">💌 {{ $r['replier'] ? $r['replier'] . ': ' : '' }}<bdi>{{ $r['parent_reply'] }}</bdi></div>
        @elseif(!empty($replyChild))
            <form method="post" action="{{ route('parent.children.reflections.reply', [$replyChild, $r['id']]) }}" class="d-flex gap-2 mt-2">@csrf
                <input class="form-control form-control-sm" name="reply" maxlength="500" required placeholder="Hargai kejujuran dan usahanya…" aria-label="Balasan"><button class="btn btn-sm btn-primary" aria-label="Hantar"><i class="bi bi-send"></i></button></form>
        @endif
    @endif
</div>
@endforeach
