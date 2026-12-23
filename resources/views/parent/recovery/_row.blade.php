@php [$lbl, $ico, $cls] = \App\Services\Recovery::STATES[$r['state']]; @endphp
<a href="{{ route('parent.recovery.show', $r['tx_id']) }}" class="d-flex align-items-center gap-2 border-bottom py-2 text-decoration-none text-body">
    <span class="fs-4">{{ $r['avatar'] ?: '👦' }}</span>
    <span class="flex-grow-1 small" style="min-width:0">
        <span class="fw-semibold d-block">{{ $r['reason'] }}</span>
        <span class="text-muted d-block">{{ $r['child'] }} · {{ tarikh($r['deducted_at'], false, true) }} · {{ $r['gp'] }} GP</span>
        @if($r['task'])<span class="d-block">🔧 {{ $r['task'] }}</span>@endif
        <span class="g-chip {{ $cls }} mt-1">{{ $ico }} {{ $lbl }}</span>
    </span>
    <i class="bi bi-chevron-right text-muted"></i>
</a>
