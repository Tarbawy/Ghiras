@extends('layouts.app', ['title' => 'Pemulihan'])
@section('content')
@php
    [$lbl, $ico, $cls] = \App\Services\Recovery::STATES[$r['state']];
    $open = in_array($r['state'], \App\Services\Recovery::OPEN, true);
@endphp
<a href="{{ route('parent.recovery') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Pemulihan</a>
<div class="g-card mt-2">
    <div class="d-flex align-items-center gap-3">
        <div class="g-avatar">{{ $r['avatar'] ?: '👦' }}</div>
        <div class="flex-grow-1">
            <h1 class="h5 mb-0">{{ $r['reason'] }}</h1>
            <div class="small text-muted">{{ $r['child'] }} · {{ tarikh($r['deducted_at']) }}@if($r['giver']) · oleh {{ $r['giver'] }}@endif</div>
        </div>
        <div class="fw-bold text-danger text-nowrap">{{ $r['gp'] }} GP</div>
    </div>
    <span class="g-chip {{ $cls }} mt-2">{{ $ico }} {{ $lbl }}</span>
    @if((int) $r['gp'] === 0)<div class="small text-muted mt-2">Baki GP anak ialah 0 ketika itu, jadi tiada mata ditolak. Tugasan masih boleh diberi untuk mendidik.</div>@endif
</div>

@if($r['task'])
<div class="g-card">
    <div class="g-card-title">🔧 Tugasan</div>
    <div class="g-pre">{{ $r['task'] }}</div>
    @if($r['guidance'])<div class="g-principle g-pre mt-2">{{ $r['guidance'] }}</div>@endif
    @if($r['due_on'])<div class="small text-muted mt-2">📅 Sebaiknya siap sebelum {{ tarikh($r['due_on']) }}</div>@endif
    @if($r['reflection'])
        <hr>
        <div class="fw-bold mb-2">Renungan {{ $r['child'] }}</div>
        @include('partials.reflection', ['reflection' => $r['reflection']])
    @endif
    @if($r['parent_comment'])<div class="small mt-2 g-pre">💌 Komen terakhir anda: {{ $r['parent_comment'] }}</div>@endif
</div>
@endif

@if($open)
<form method="post" action="{{ route('parent.recovery.review', $r['tx_id']) }}" class="g-card">
    @csrf
    <div class="g-card-title">{{ $r['state'] === 'submitted' ? '💬 Semakan anda' : '✅ Anak sudah melaksanakannya?' }}</div>
    @if($r['state'] !== 'submitted')<p class="small text-muted">Anda boleh mengesahkan terus, contohnya bagi anak kecil yang telah berbincang dengan anda secara lisan.</p>@endif
    <label class="form-label fw-semibold" for="comment">Kata-kata kepada anak <span class="text-muted fw-normal">{{ $r['state'] === 'submitted' ? '(wajib jika dikembalikan)' : '(pilihan)' }}</span></label>
    <textarea class="form-control mb-3" id="comment" name="comment" rows="2" maxlength="500" placeholder="cth. Terima kasih kerana jujur dan meminta maaf.">{{ old('comment') }}</textarea>
    <div class="d-grid gap-2">
        <button name="action" value="approve" class="btn btn-primary">Sahkan{{ (int) $r['gp'] ? ' dan kembalikan ' . abs((int) $r['gp']) . ' GP' : '' }}</button>
        @if($r['state'] === 'submitted')<button name="action" value="return" class="btn btn-light border">Kembalikan untuk dibaiki</button>@endif
    </div>
</form>
@endif

@if(in_array($r['state'], ['none', 'assigned', 'returned'], true))
<form method="post" action="{{ route('parent.recovery.assign', $r['tx_id']) }}" class="g-card">
    @csrf
    <div class="g-card-title">{{ $r['state'] === 'none' ? '🔧 Beri tugasan pemulihan' : '✏️ Ubah tugasan' }}</div>
    @include('parent.recovery._task-fields', ['r' => $r])
    <button class="btn {{ $r['state'] === 'none' ? 'btn-primary' : 'btn-outline-primary' }} w-100">Simpan tugasan</button>
</form>
@endif

@if($open || $r['state'] === 'none')
<form method="post" action="{{ route('parent.points.restore', $r['tx_id']) }}" class="text-center mt-3" data-confirm="Batalkan potongan ini dan kembalikan GP tanpa tugasan?">
    @csrf<button class="btn btn-link btn-sm text-muted">Potongan ini tersilap? Batalkan</button>
</form>
@endif
@endsection
