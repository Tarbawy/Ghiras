{{-- Satu item amalan dijadualkan untuk anak. $it, $date --}}
@php
    $st = $it['status'];
    [$lbl, $ico] = status_meta($st);
    $locked = $it['verification'] === 'parent' || in_array($st, ['excused', 'na', 'not_done'], true) || ($it['log'] && (int) $it['log']['logged_by'] !== \App\Support\Ctx::actorId() && $st !== 'rejected');
    $checkIcon = ['done' => '✅', 'partial' => '🟡', 'pending' => '⏳', 'rejected' => '↩️', 'excused' => '⚪', 'na' => '➖', 'not_done' => '❌'][$st] ?? '';
    // Borang khas, nota atau gambar: buka halaman butiran supaya tulisan anak tidak terpadam dengan sekali tekan
    $entryUrl = route('child.entry', ['activity' => $it['activity_id'], 'tarikh' => $date]);
    $useEntry = \App\Services\ActivityForms::needsEntry($it) || ($it['log'] && ($it['log']['details'] || $it['log']['note'] || $it['log']['photo_path']));
    $mode = $st && $st !== 'rejected' ? 'undo' : 'done';
@endphp
<li id="amalan-{{ $it['activity_id'] }}" class="g-item {{ $st === 'done' ? 'is-done' : '' }} {{ in_array($st, ['excused', 'na'], true) ? 'is-muted' : '' }}">
    <div class="emoji">{{ $it['icon'] ?: '📌' }}</div>
    <div class="body">
        <div class="name">{{ $it['name'] }}</div>
        <div class="meta">
            @if($it['per_unit']) Sasaran {{ $it['target_qty'] }} {{ $it['unit_label'] }} · {{ $it['points'] }} XP/{{ $it['unit_label'] }} @else +{{ $it['points'] }} XP @endif
            @if($st) · <span data-status-label>{{ $lbl }}</span>@endif
            @if($it['verification'] === 'parent' && !$st) · direkod oleh ayah/ibu @endif
            @if($it['verification'] === 'approval' && !$st) · perlu disahkan @endif
        </div>
        @if($it['log'])@include('partials.log-details', ['l' => $it['log'], 'photoRoute' => 'child.photo'])@endif
        @if(!$locked && !$useEntry)<a href="{{ $entryUrl }}" class="g-note-link"><i class="bi bi-pencil"></i> {{ $it['photo_mode'] === 'off' ? 'Tambah nota' : 'Tambah nota atau gambar' }}</a>@endif
    </div>
    @if($locked)
        <span class="g-check {{ $st === 'done' ? 'done' : '' }}" aria-label="{{ $lbl }}">{{ $checkIcon ?: '🔒' }}</span>
    @elseif($useEntry)
        <a href="{{ $entryUrl }}" class="g-check text-decoration-none {{ ['done' => 'done', 'partial' => 'partial', 'pending' => 'pending', 'rejected' => 'rejected'][$st] ?? 'g-check-open' }}" aria-label="{{ $st ? 'Lihat atau ubah' : 'Isi' }} {{ $it['name'] }}">{!! $checkIcon ?: '<i class="bi bi-pencil-fill"></i>' !!}</a>
    @else
        <form method="post" action="{{ route('child.record') }}" data-ajax data-offline="{{ $it['name'] }}" data-once="{{ $it['activity_id'] }}" data-default-mode="done" class="d-flex align-items-center gap-1">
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
