{{-- Satu item amalan dijadualkan untuk anak. $it, $date --}}
@php
    $st = $it['status'];
    [$lbl, $ico] = status_meta($st);
    $locked = $it['verification'] === 'parent' || in_array($st, ['excused', 'na', 'not_done'], true) || ($it['log'] && (int) $it['log']['logged_by'] !== auth()->id() && $st !== 'rejected');
    $checkIcon = ['done' => '✅', 'partial' => '🟡', 'pending' => '⏳', 'rejected' => '↩️', 'excused' => '⚪', 'na' => '➖', 'not_done' => '❌'][$st] ?? '';
    $mode = $st && $st !== 'rejected' ? 'undo' : 'done';
@endphp
<li class="g-item {{ $st === 'done' ? 'is-done' : '' }} {{ in_array($st, ['excused', 'na'], true) ? 'is-muted' : '' }}">
    <div class="emoji">{{ $it['icon'] ?: '📌' }}</div>
    <div class="body">
        <div class="name">{{ $it['name'] }}</div>
        <div class="meta">
            @if($it['per_unit']) Sasaran {{ $it['target_qty'] }} {{ $it['unit_label'] }} · {{ $it['points'] }} XP/{{ $it['unit_label'] }} @else +{{ $it['points'] }} XP @endif
            @if($st) · <span data-status-label>{{ $lbl }}</span>@endif
            @if($it['verification'] === 'parent' && !$st) · direkod oleh ayah/ibu @endif
            @if($it['verification'] === 'approval' && !$st) · perlu disahkan @endif
        </div>
    </div>
    @if($locked)
        <span class="g-check {{ $st === 'done' ? 'done' : '' }}" aria-label="{{ $lbl }}">{{ $checkIcon ?: '🔒' }}</span>
    @else
        <form method="post" action="{{ route('child.record') }}" data-ajax data-default-mode="done" class="d-flex align-items-center gap-1">
            @csrf
            <input type="hidden" name="activity_id" value="{{ $it['activity_id'] }}">
            <input type="hidden" name="date" value="{{ $date }}">
            <input type="hidden" name="mode" value="{{ $mode }}">
            @if($it['per_unit'] && !$st)
                <input type="number" name="qty" min="1" max="999" value="{{ $it['target_qty'] }}" class="form-control form-control-sm text-center" style="width:62px" aria-label="Kuantiti {{ $it['unit_label'] }}">
            @endif
            <button class="g-check {{ ['done' => 'done', 'partial' => 'partial', 'pending' => 'pending', 'rejected' => 'rejected'][$st] ?? '' }}" aria-label="Tanda {{ $it['name'] }}">{{ $checkIcon }}</button>
        </form>
    @endif
</li>
