@extends('layouts.app', ['title' => $m['title']])
@section('content')
@php $cid = (int) $child['child_id']; $last = min(today_str(), $m['ends_on']); $started = $m['starts_on'] <= today_str(); @endphp
<a href="{{ route('parent.missions') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Misi khas</a>
<h1 class="h4 my-2">{{ $m['icon'] }} {{ $m['title'] }}</h1>
@if($m['scope'] === 'group')
<div class="g-tabs mb-3">@foreach($m['members'] as $id => $c)<a href="{{ route('parent.missions.show', [$m['id'], $id]) }}" class="{{ $id === $cid ? 'active' : '' }}">{{ $c['avatar'] }} {{ $c['name'] }}</a>@endforeach</div>
@endif
<p class="small text-muted">{{ $child['avatar'] }} {{ $child['name'] }} · {{ tarikh($m['starts_on'], false) }} hingga {{ tarikh($m['ends_on'], false) }}. Hari uzur tidak dituntut dan tidak memutuskan hari berturut-turut.</p>
@if($awarded)<div class="alert alert-success small">Misi ini telah disahkan. Batalkan pengesahan di halaman Misi khas jika rekodnya perlu dibetulkan.</div>@endif

@foreach($u['tasks'] as $id => $p)
@php $t = $p['task']; $e = $p['each'][$cid]; $edit = !$t['activity_id'] && !$awarded && $started; @endphp
<div class="g-card" id="tugasan-{{ $id }}">
    <div class="g-card-title justify-content-between"><span>{{ $t['icon'] }} {{ $t['name'] }}</span><span class="g-chip g-chip-purple">@if($t['measure'] === 'total'){{ num($e['have']) }}{{ $m['scope'] === 'group' ? '' : ' / ' . num($t['target']) }} {{ $t['unit'] }}@else @include('partials.mission-task')@endif</span></div>
    @include('partials.mission-calendar', ['total' => $t['measure'] === 'total', 'pick' => $edit])
    @if($t['activity_id'])
        <div class="small text-muted mt-2">Dikira daripada rekod amalan. <a href="{{ route('parent.children.show', $cid) }}">Betulkan di rekod amalan {{ $child['name'] }}</a></div>
    @elseif($edit)
        <form method="post" action="{{ route('parent.missions.show', [$m['id'], $cid]) }}" class="mt-3 border-top pt-3">
            @csrf <input type="hidden" name="task" value="{{ $id }}">
            <div class="small fw-bold mb-2">Betulkan satu hari <span class="fw-normal text-muted">(tekan hari pada kalendar)</span></div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <input type="date" class="form-control" style="width:auto" name="date" value="{{ $last }}" min="{{ $m['starts_on'] }}" max="{{ $last }}" required aria-label="Tarikh">
                @if($t['measure'] === 'total')<input type="number" class="form-control" style="width:7rem" name="qty" min="1" max="9999" placeholder="{{ $t['unit'] }}" aria-label="Jumlah {{ $t['unit'] }}">@endif
                <button class="btn btn-outline-primary" name="status" value="done">✅ Dibuat</button>
                <button class="btn btn-outline-secondary" name="status" value="excused">⚪ Uzur</button>
                <button class="btn btn-light border" name="status" value="clear">Kosongkan</button>
            </div>
        </form>
    @endif
</div>
@endforeach
@endsection
@push('scripts')
<script>
document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-pick]');
    if (!b) return;
    const input = b.closest('.g-card').querySelector('input[name="date"]');
    input.value = b.dataset.pick;
    input.focus({ preventScroll: true });
});
</script>
@endpush
