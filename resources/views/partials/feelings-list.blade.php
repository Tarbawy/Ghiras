{{-- Senarai perasaan. $items; pilihan: $replyChild (id anak) untuk borang balasan ibu bapa --}}
<ul class="g-list">
@foreach($items as $r)
    @php $m = \App\Services\Feelings::MOODS[$r['mood']] ?? ['❔', $r['mood']]; @endphp
    <li class="g-item align-items-start">
        <div class="emoji">{{ $m[0] }}</div>
        <div class="body">
            <div class="name">{{ $m[1] }} @if($r['wants_talk'])<span class="g-chip g-chip-fire">🤗 Mahu berbual</span>@endif</div>
            <div class="meta">{{ tarikh($r['feel_date']) }}</div>
            @if($r['note'])<div class="g-pre mt-1"><bdi>{{ $r['note'] }}</bdi></div>@endif
            @if($r['parent_reply'])<div class="g-det">💌 {{ $r['replier'] ? $r['replier'] . ': ' : '' }}<bdi>{{ $r['parent_reply'] }}</bdi></div>
            @elseif(!empty($replyChild))
                <form method="post" action="{{ route('parent.children.feelings.reply', [$replyChild, $r['id']]) }}" class="d-flex gap-2 mt-2">@csrf
                    <input class="form-control form-control-sm" name="reply" maxlength="255" required placeholder="Balas dengan kata-kata baik…" aria-label="Balasan"><button class="btn btn-sm btn-primary" aria-label="Hantar"><i class="bi bi-send"></i></button></form>
            @endif
        </div>
    </li>
@endforeach
</ul>
