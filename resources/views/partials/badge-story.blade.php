{{-- Sejarah satu lencana, terbaharu dahulu. $events --}}
@foreach($events as $e)
<div class="py-2 small {{ $loop->last ? '' : 'border-bottom' }}">
    <div class="fw-bold">{{ ['give' => '🏅', 'up' => '⬆️', 'dim' => '🌙', 'revive' => '✨', 'auto' => '🎉'][$e['action']] }} {{ \App\Services\Badges::ACTIONS[$e['action']] }} · {{ \App\Services\Badges::LEVELS[$e['level']] }}</div>
    @if($e['note'])<div class="g-pre">{{ $e['note'] }}</div>@endif
    <div class="text-muted">{{ tarikh(substr($e['created_at'], 0, 10), false) }}{{ $e['by_name'] ? ' · ' . $e['by_name'] : '' }}</div>
</div>
@endforeach
