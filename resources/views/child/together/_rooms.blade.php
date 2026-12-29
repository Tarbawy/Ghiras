@php use App\Services\Together; @endphp
@if($current)
<a href="{{ route($base . '.room', $current['id']) }}" class="g-card g-talk d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">{{ Together::GAMES[$current['game']][0] }}</span>
    <span class="flex-grow-1"><span class="fw-bold d-block">{{ Together::GAMES[$current['game']][1] }}</span><span class="small text-muted">{{ $current['status'] === 'playing' ? 'Permainan sedang berjalan. Cepat sambung!' : ($base === 'parent.play' ? 'Anda' : 'Kamu') . ' sedang menunggu di sini' }}</span></span>
    <span class="btn btn-gold btn-sm">Sambung</span>
</a>
@endif
@foreach($open as $r)
@continue(isset($r['players'][$me]))
<div class="g-card d-flex align-items-center gap-3">
    <span style="font-size:2rem">{{ Together::GAMES[$r['game']][0] }}</span>
    <div class="flex-grow-1 min-w-0">
        <div class="fw-bold">{{ $r['players'][$r['host_id']]['name'] }} mengajak {{ $base === 'parent.play' ? 'anda' : 'kamu' }} bermain</div>
        <div class="small text-muted">{{ Together::GAMES[$r['game']][1] }} · {{ Together::topicName($r) }}</div>
        <div>@foreach($r['players'] as $p)<span title="{{ $p['name'] }}">{{ $p['avatar'] ?: '🧒' }}</span> @endforeach</div>
    </div>
    @if(count($r['players']) >= Together::seats($r['game']))
    <span class="small text-muted">Penuh</span>
    @elseif(!$why && !$current)
    <form method="post" action="{{ route($base . '.join', $r['id']) }}">@csrf<button class="btn btn-gold">Sertai</button></form>
    @endif
</div>
@endforeach
