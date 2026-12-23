{{-- Kemajuan satu sasaran ganjaran. $u = unit Rewards::board(); $forChild = id anak yang melihat (null = ibu bapa). --}}
@php
    $g = $u['goal']; $group = $u['child_id'] === null; $forChild ??= null;
    $left = $u['days_left'];
    $when = $u['start'] > today_str() ? 'Bermula ' . tarikh($u['start'], false, true)
        : ($left > 0 ? "$left hari lagi" : ($left === 0 ? 'Hari terakhir' : 'Tamat ' . tarikh($u['end'], false, true)));
@endphp
<div class="{{ ($first ?? true) ? '' : 'border-top pt-3 mt-3' }}">
    <div class="d-flex gap-3">
        <span style="font-size:2rem;line-height:1.1">{{ $g['icon'] }}</span>
        <div class="flex-grow-1 min-w-0">
            <div class="fw-bold">{{ $g['title'] }}</div>
            <div class="small">Ganjaran: <strong>{{ $g['reward'] }}</strong></div>
            <div class="small text-muted">
                @if($group)👥 {{ $forChild ? 'Bersama' : 'Kumpulan' }}: {{ implode(', ', array_map(fn ($m) => $m['name'], array_filter($g['members'], fn ($m) => (int) $m['child_id'] !== $forChild))) }}
                @elseif(!$forChild){{ $u['child']['avatar'] }} {{ $u['child']['name'] }}
                @else👤 Sasaran saya @endif
                · {{ tarikh($u['start'], false, true) }} – {{ tarikh($u['end'], false, true) }}@if($g['is_recurring']) · 🔁 Berulang @endif
            </div>
        </div>
    </div>
    <div class="progress progress-gold mt-2" role="progressbar" aria-label="{{ $g['title'] }}" aria-valuenow="{{ $u['pct'] }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width: {{ $u['pct'] }}%"></div></div>
    <div class="d-flex justify-content-between small mt-1">
        <span class="fw-bold text-gold">🪙 {{ num($u['gp']) }} / {{ num($u['target']) }} GP</span>
        @if($u['achieved'])<span class="g-chip g-chip-emerald">🎉 Tercapai</span>@else<span class="text-muted">{{ $when }}</span>@endif
    </div>
    @if($group && $forChild)
        <div class="small mt-1">🌱 Sumbangan saya: <strong>{{ num($u['each'][$forChild]) }} GP</strong>@if($u['min']) @if(in_array($forChild, $u['short'], true))· {{ num($u['min'] - $u['each'][$forChild]) }} GP lagi untuk cukup bahagian saya @else· ✅ Bahagian saya sudah cukup @endif @endif</div>
        @if($u['gp'] >= $u['target'] && $u['short'] && !in_array($forChild, $u['short'], true))<div class="small text-muted">Jumlah sudah cukup! Bantu dan beri semangat kepada ahli kumpulan yang masih berusaha.</div>@endif
    @elseif($group)
        <div class="d-flex flex-wrap gap-1 mt-2">
            @foreach($u['each'] as $cid => $n)
                <span class="g-chip {{ $u['min'] && !in_array($cid, $u['short'], true) ? 'g-chip-emerald' : '' }}">{{ $g['members'][$cid]['avatar'] }} {{ $g['members'][$cid]['name'] }} {{ num($n) }}</span>
            @endforeach
        </div>
        @if($u['min'])<div class="small text-muted mt-1">Setiap anak perlu menyumbang sekurang-kurangnya {{ num($u['min']) }} GP.</div>@endif
    @endif
    @if($forChild && $u['achieved'])
        <div class="small text-emerald fw-bold mt-1">Alhamdulillah, tahniah! Tunggu ayah atau ibu menyerahkan ganjaran.</div>
    @elseif($g['note'])
        <div class="small text-muted mt-1">💌 {{ $g['note'] }}</div>
    @endif
</div>
