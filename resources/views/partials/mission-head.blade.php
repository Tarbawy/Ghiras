{{-- Tajuk dan kemajuan keseluruhan satu misi. $u = unit Missions::board(); $forChild = id anak yang melihat (null = ibu bapa). --}}
@php
    $m = $u['mission']; $forChild ??= null; $left = $u['days_left'];
    $when = $m['starts_on'] > today_str() ? 'Bermula ' . tarikh($m['starts_on'], false, true)
        : ($left > 1 ? "$left hari lagi" : ($left === 1 ? 'Tamat esok' : ($left === 0 ? 'Hari terakhir' : 'Tamat ' . tarikh($m['ends_on'], false, true))));
@endphp
<div class="{{ ($first ?? true) ? '' : 'border-top pt-3 mt-3' }}">
    <div class="d-flex gap-3">
        <span style="font-size:2rem;line-height:1.1">{{ $m['icon'] }}</span>
        <div class="flex-grow-1 min-w-0">
            <div class="fw-bold">{{ $m['title'] }}</div>
            <div class="small text-muted">
                @if($u['child_id'] === null)👥 {{ $forChild ? 'Bersama' : 'Misi bersama' }}: {{ implode(', ', array_map(fn ($c) => $c['name'], array_filter($m['members'], fn ($c) => (int) $c['child_id'] !== $forChild))) }} ·
                @elseif(!$forChild){{ $u['child']['avatar'] }} {{ $u['child']['name'] }} · @endif
                {{ tarikh($m['starts_on'], false, true) }} – {{ tarikh($m['ends_on'], false, true) }}
            </div>
        </div>
        @if($m['bonus'])<span class="g-chip g-chip-purple align-self-start text-nowrap">+{{ $m['bonus'] }}</span>@endif
    </div>
    <div class="progress progress-purple mt-2" role="progressbar" aria-label="Kemajuan {{ $m['title'] }}" aria-valuenow="{{ $u['pct'] }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width: {{ $u['pct'] }}%"></div></div>
    <div class="d-flex justify-content-between small mt-1">
        <span class="fw-bold text-purple">{{ $u['pct'] }}%</span>
        @if($u['achieved'])<span class="g-chip g-chip-emerald">🎉 Misi cukup</span>@else<span class="text-muted">{{ $when }}</span>@endif
    </div>
</div>
