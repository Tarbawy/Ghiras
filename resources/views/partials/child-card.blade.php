{{-- Kad ringkasan anak untuk ibu bapa. $c = Progress::card() --}}
@php $pct = $c['today']['pct']; @endphp
<a href="{{ route('parent.children.show', $c['id']) }}" class="g-card g-child-card d-block {{ $c['is_active'] ? '' : 'opacity-50' }}">
    <div class="d-flex align-items-center gap-3">
        <div class="g-avatar">{{ $c['avatar'] ?: '👦' }}</div>
        <div class="flex-grow-1 min-w-0">
            <div class="fw-bold">{{ $c['name'] }} @if(age($c['birth_date']) !== null)<span class="text-muted fw-normal small">· {{ age($c['birth_date']) }} tahun</span>@endif</div>
            <div class="small text-muted">{{ $c['lvl']['icon'] }} Tahap {{ $c['lvl']['level'] }} — {{ $c['lvl']['name'] }}</div>
        </div>
        <div class="g-ring" style="--p: {{ $pct ?? 0 }}; --s: 56px"><span>{{ $pct === null ? '–' : $pct . '%' }}</span></div>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-2">
        <span class="g-chip g-chip-purple">⭐ {{ num($c['xp']) }} XP</span>
        <span class="g-chip g-chip-gold">🪙 {{ num($c['gp']) }} GP</span>
        <span class="g-chip g-chip-fire">🔥 {{ $c['streak'] }} hari</span>
        <span class="g-chip">✅ {{ $c['today']['done'] }}/{{ $c['today']['applicable'] }}</span>
        @if($c['boarding'] ?? null)<span class="g-chip g-chip-emerald">🏫 Di asrama</span>@endif
        @if($c['feeling'] ?? null)@php $m = \App\Services\Feelings::MOODS[$c['feeling']['mood']]; @endphp<span class="g-chip">{{ $m[0] }} {{ $m[1] }}</span>@endif
        @if(in_array($c['threat']['state'] ?? null, ['near', 'leaving'], true))<span class="g-chip g-chip-fire">{{ $c['threat']['icon'] }} {{ $c['threat']['state'] === 'near' ? 'Pokok diganggu ' . $c['threat']['name'] : ucfirst($c['threat']['name']) . ' mula beredar' }}</span>@endif
        @if($c['today']['pending'])<span class="g-chip g-chip-gold">⏳ {{ $c['today']['pending'] }}</span>@endif
    </div>
</a>
