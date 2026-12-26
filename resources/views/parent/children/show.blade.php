@extends('layouts.app', ['title' => $child['name']])
@section('content')
@php
    $prev = date('Y-m-d', strtotime($date . ' -1 day'));
    $next = date('Y-m-d', strtotime($date . ' +1 day'));
    $isToday = $date === today_str();
    $statusButtons = ['done' => '✅', 'partial' => '🟡', 'not_done' => '❌', 'excused' => '⚪', 'na' => '➖'];
@endphp
<a href="{{ route('parent.children') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Anak-anak</a>

<div class="g-card mt-2">
    <div class="d-flex align-items-center gap-3">
        <div class="g-avatar g-avatar-lg">{{ $child['avatar'] ?: '👦' }}</div>
        <div class="flex-grow-1">
            <h1 class="h4 mb-0">{{ $child['name'] }}</h1>
            <div class="small text-muted">@ {{ $child['username'] }}@if($ages = \App\Services\Growth::ages($child)) · {{ $ages['masihi'][0] }} tahun ({{ $ages['hijri'][0] }} tahun Hijrah)@endif</div>
            <div class="small">{{ $card['lvl']['icon'] }} Tahap {{ $card['lvl']['level'] }} — {{ $card['lvl']['name'] }}</div>
        </div>
        <div class="d-flex flex-column gap-1">
            <a href="{{ route('parent.children.edit', $child['id']) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil"></i> Profil</a>
            <a href="{{ route('parent.children.assignments', $child['id']) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-list-check"></i> Amalan</a>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-3">
        <span class="g-chip g-chip-purple">⭐ <span data-xp>{{ num($card['xp']) }}</span> XP</span>
        <span class="g-chip g-chip-gold">🪙 <span data-gp>{{ num($card['gp']) }}</span> GP</span>
        <span class="g-chip g-chip-fire">🔥 {{ $card['streak'] }} hari istiqamah</span>
    </div>
    @if($card['lvl']['next'])
        <div class="mt-2 small text-muted">{{ num($card['lvl']['to_next']) }} XP lagi ke {{ $card['lvl']['next']['icon'] }} {{ $card['lvl']['next']['name'] }}</div>
        <div class="progress progress-gold mt-1"><div class="progress-bar" style="width: {{ $card['lvl']['pct'] }}%"></div></div>
    @endif
    @if($child['daily_note'])<div class="g-principle mt-3">🎯 {{ $child['daily_note'] }}</div>@endif
    @include('partials.view-child', ['id' => $child['id']])
</div>

@php $feel = $card['feeling']; @endphp
<a href="{{ route('parent.reports.show', $child['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mt-3">
    <span style="font-size:2rem">📊</span><span class="flex-grow-1"><span class="fw-bold d-block">Laporan perkembangan</span><span class="small text-muted">Carta mingguan, bulanan dan tahunan, PDF dan Excel</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
@if($card['boarding'])
<a href="{{ route('parent.boarding.show', $card['boarding']['id']) }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mt-3">
    <span style="font-size:2rem">🏫</span><span class="flex-grow-1"><span class="fw-bold d-block">Di asrama sehingga {{ tarikh($card['boarding']['ends_on'], false) }}</span><span class="small text-muted">Hanya amalan pada borang dikira. Hari yang belum diisi tidak dikira tertinggal</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
@endif
<div class="g-tiles g-tiles-6 my-3">
    <a href="{{ route('parent.children.feelings', $child['id']) }}"><span>{{ $feel ? \App\Services\Feelings::MOODS[$feel['mood']][0] : '💗' }}</span>Perasaan<small>{{ $feel ? \App\Services\Feelings::MOODS[$feel['mood']][1] : 'Belum dicatat' }}</small></a>
    <a href="{{ route('parent.children.reflections', $child['id']) }}"><span>🌙</span>Muhasabah<small>Syukur dan azam</small></a>
    <a href="{{ route('parent.messages', ['anak' => $child['id']]) }}"><span>💌</span>Pesanan<small>Hantar kata-kata</small></a>
    <a href="{{ route('parent.children.about', $child['id']) }}"><span>🪪</span>Profil diri<small>Cita-cita, hobi</small></a>
    <a href="{{ route('parent.children.journal', $child['id']) }}"><span>📔</span>Jurnal<small>Kosa kata, bacaan</small></a>
    <a href="{{ route('parent.children.growth', $child['id']) }}"><span>📏</span>Tumbesaran<small>Umur, tinggi, berat</small></a>
</div>

<div class="g-card mb-3">
    <div class="g-card-title justify-content-between"><span>🏅 Lencana</span><a href="{{ route('parent.badges.give', ['anak' => $child['id']]) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-plus-lg"></i> Beri lencana</a></div>
    @include('partials.badge-row', ['badges' => $badges, 'childId' => $child['id']])
</div>

<div class="g-card">
    <div class="g-card-title">📅 7 hari terakhir</div>
    @include('partials.week', ['week' => $week])
</div>

{{-- Navigasi tarikh --}}
<div class="d-flex align-items-center justify-content-between mt-4 mb-2">
    <a class="btn btn-sm btn-outline-secondary" href="?tarikh={{ $prev }}"><i class="bi bi-chevron-left"></i></a>
    <form class="text-center" method="get">
        <input type="date" name="tarikh" value="{{ $date }}" max="{{ today_str() }}" class="form-control form-control-sm text-center fw-bold" onchange="this.form.submit()">
        <div class="small text-muted mt-1">{{ $isToday ? 'Hari ini' : tarikh($date) }}</div>
    </form>
    @if(!$isToday)<a class="btn btn-sm btn-outline-secondary" href="?tarikh={{ $next }}"><i class="bi bi-chevron-right"></i></a>@else<span style="width:38px"></span>@endif
</div>

<div class="g-card">
    <div class="d-flex align-items-center gap-3">
        <div class="g-ring" data-day-pct style="--p: {{ $day['pct'] ?? 0 }}"><span>{{ $day['pct'] === null ? '–' : $day['pct'] . '%' }}</span></div>
        <div class="flex-grow-1">
            <div class="fw-bold">Amalan sasaran: <span data-day-count>{{ $day['done'] }}/{{ $day['applicable'] }}</span></div>
            <div class="small text-muted">Peratus berwajaran domain. Status ⚪ uzur dan ➖ tidak berkenaan tidak dikira.</div>
        </div>
        <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#excuseModal">⚪ Uzur</button>
    </div>

    @php $currentDomain = null; @endphp
    <ul class="g-list mt-2">
    @forelse($day['items']['scheduled'] as $it)
        @if($currentDomain !== $it['domain_id'])
            @php $currentDomain = $it['domain_id']; @endphp
            <li class="g-domain-head">{{ $it['domain_icon'] }} {{ $it['domain_name'] }}</li>
        @endif
        @php $st = $it['status']; [$lbl, $ico] = status_meta($st); @endphp
        <li class="g-item {{ $st === 'done' ? 'is-done' : '' }}">
            <div class="emoji">{{ $it['icon'] ?: '📌' }}</div>
            <div class="body">
                <div class="name">{{ $it['name'] }}</div>
                <div class="meta">
                    <span data-status-label>{{ $ico }} {{ $lbl }}</span>
                    · {{ $it['per_unit'] ? $it['points'] . ' mata/' . $it['unit_label'] . ', sasaran ' . $it['target_qty'] : '+' . $it['points'] }}
                    @if($it['log'] && $it['log']['note']) · “{{ $it['log']['note'] }}” @endif
                </div>
                @if($it['log'])@include('partials.log-details', ['l' => ['note' => null] + $it['log'], 'photoRoute' => 'parent.photo', 'full' => true, 'canDelete' => true])@endif
                <form method="post" action="{{ route('parent.children.record', $child['id']) }}" data-ajax class="mt-1 d-flex flex-wrap align-items-center gap-1">
                    @csrf
                    <input type="hidden" name="activity_id" value="{{ $it['activity_id'] }}">
                    <input type="hidden" name="date" value="{{ $date }}">
                    @if($it['per_unit'])
                        <input type="number" name="qty" min="1" max="999" value="{{ $it['log']['quantity'] ?? $it['target_qty'] }}" class="form-control form-control-sm" style="width:70px" title="{{ $it['unit_label'] }}">
                    @endif
                    <div class="g-status-group">
                        @foreach($statusButtons as $k => $e)
                            <button name="status" value="{{ $k }}" class="btn btn-light border {{ $st === $k ? 'active' : '' }}" title="{{ status_meta($k)[0] }}">{{ $e }}</button>
                        @endforeach
                        <button name="status" value="clear" class="btn btn-light border text-muted" title="Kosongkan"><i class="bi bi-eraser"></i></button>
                    </div>
                </form>
            </div>
        </li>
    @empty
        <li class="g-empty"><div class="e">📋</div>Tiada amalan dijadualkan pada hari ini. <a href="{{ route('parent.children.assignments', $child['id']) }}">Tetapkan amalan</a>.</li>
    @endforelse
    </ul>
</div>

@if($day['items']['repeatable'])
<div class="g-card">
    <div class="g-card-title">➕ Amalan tambahan <span class="small text-muted fw-normal">(memberi mata, tidak menjejaskan peratus)</span></div>
    <ul class="g-list">
    @foreach($day['items']['repeatable'] as $it)
        <li class="g-item">
            <div class="emoji">{{ $it['icon'] ?: '📌' }}</div>
            <div class="body">
                <div class="name">{{ $it['name'] }}</div>
                <div class="meta">Hari ini: {{ $it['count'] }}{{ $it['unit_label'] ? ' × ' . $it['unit_label'] : ' kali' }}@if($it['pending']) · ⏳ {{ $it['pending'] }} menunggu @endif · +{{ $it['points'] }}{{ $it['per_unit'] ? '/' . $it['unit_label'] : '' }}</div>
                @foreach($it['logs'] as $l)
                    @php [$lbl, $ico] = status_meta($l['status']); @endphp
                    <form method="post" action="{{ route('parent.children.record', $child['id']) }}" class="d-inline" data-confirm="Padam rekod ini?">
                        @csrf <input type="hidden" name="activity_id" value="{{ $it['activity_id'] }}"><input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="log_id" value="{{ $l['id'] }}">
                        <button name="status" value="clear" class="g-chip border-0 mt-1" title="{{ $lbl }} — klik untuk padam">{{ $ico }} {{ $l['quantity'] }} <i class="bi bi-x"></i></button>
                    </form>
                @endforeach
                @foreach($it['logs'] as $l)
                    @if($l['details'] || $l['note'] || $l['photo_path'])<div class="g-log">@include('partials.log-details', ['l' => $l, 'photoRoute' => 'parent.photo', 'full' => true, 'canDelete' => true])</div>@endif
                @endforeach
            </div>
            <form method="post" action="{{ route('parent.children.record', $child['id']) }}" class="d-flex gap-1">
                @csrf <input type="hidden" name="activity_id" value="{{ $it['activity_id'] }}"><input type="hidden" name="date" value="{{ $date }}">
                <input type="number" name="qty" min="1" max="999" value="1" class="form-control form-control-sm" style="width:62px">
                <button name="status" value="done" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i></button>
            </form>
        </li>
    @endforeach
    </ul>
</div>
@endif

@if($day['domains'])
<div class="g-card">
    <div class="g-card-title">📊 Pencapaian mengikut domain</div>
    @foreach($day['domains'] as $d)
        <div class="d-flex justify-content-between small fw-semibold mt-2"><span>{{ $d['icon'] }} {{ $d['name'] }} <span class="text-muted fw-normal">({{ (float) $d['weight'] }}%)</span></span><span>{{ $d['pct'] }}%</span></div>
        <div class="progress mt-1" style="height:.5rem"><div class="progress-bar" style="width: {{ $d['pct'] }}%; background: {{ $d['color'] }}"></div></div>
    @endforeach
</div>
@endif

<div class="g-card">
    <div class="g-card-title">🧾 Transaksi mata terkini</div>
    @forelse($transactions as $t)
        <div class="d-flex justify-content-between border-bottom py-2 small">
            <div><div class="fw-semibold">{{ $t['reason'] }}</div><div class="text-muted">{{ \Carbon\Carbon::parse($t['created_at'])->format('d/m H:i') }} · {{ $t['source'] }}</div></div>
            <div class="text-end fw-bold text-nowrap">
                @if($t['xp'])<div class="{{ $t['xp'] > 0 ? 'text-purple' : 'text-danger' }}">{{ $t['xp'] > 0 ? '+' : '' }}{{ $t['xp'] }} XP</div>@endif
                @if($t['gp'])<div class="{{ $t['gp'] > 0 || $t['source'] === 'redeem' ? 'text-gold' : 'text-danger' }}">{{ $t['gp'] > 0 ? '+' : '' }}{{ $t['gp'] }} GP</div>@endif
            </div>
        </div>
    @empty
        <div class="g-empty small">Belum ada transaksi.</div>
    @endforelse
</div>

<div class="modal fade" id="excuseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="{{ route('parent.children.excuse', $child['id']) }}" class="modal-content rounded-4 border-0">
            @csrf <input type="hidden" name="date" value="{{ $date }}">
            <div class="modal-header border-0"><h5 class="modal-title">⚪ Tandakan uzur — {{ tarikh($date, false) }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="small text-muted">Amalan yang belum direkod dalam domain dipilih akan ditanda <em>dikecualikan</em> dan tidak dikira dalam peratus (cth. sakit, haid, musafir). Biarkan semua kosong untuk semua domain.</p>
                @foreach($domains as $d)
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="domains[]" value="{{ $d['id'] }}" id="ex{{ $d['id'] }}"><label class="form-check-label" for="ex{{ $d['id'] }}">{{ $d['icon'] }} {{ $d['name'] }}</label></div>
                @endforeach
            </div>
            <div class="modal-footer border-0"><button class="btn btn-primary">Tandakan uzur</button></div>
        </form>
    </div>
</div>
@endsection
