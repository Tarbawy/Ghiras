@extends('layouts.app', ['title' => 'Markah Spontan'])
@section('content')
@php $ded = $deductions && old('type') === 'deduction'; @endphp
<h1 class="h4 mb-1">Markah spontan</h1>
<p class="small text-muted">Hargai kebaikan sebaik sahaja ia berlaku (<strong>targhib</strong>). Anda boleh memilih beberapa anak serentak.</p>

<form method="post" action="{{ route('parent.points') }}" class="g-card">
    @csrf
    <input type="hidden" name="type" value="{{ $ded ? 'deduction' : 'bonus' }}" id="ptype">
    @if($deductions)
    <ul class="nav nav-pills mb-3" role="tablist">
        <li class="nav-item"><button type="button" class="nav-link {{ $ded ? '' : 'active' }}" data-bs-toggle="pill" data-bs-target="#tab-bonus" onclick="document.getElementById('ptype').value='bonus';document.getElementById('rec-wrap').hidden=true">🌟 Penghargaan</button></li>
        <li class="nav-item"><button type="button" class="nav-link {{ $ded ? 'active' : '' }}" data-bs-toggle="pill" data-bs-target="#tab-deduct" onclick="document.getElementById('ptype').value='deduction';document.getElementById('rec-wrap').hidden=false">🔧 Perlu diperbaiki</button></li>
    </ul>
    @endif

    <label class="form-label fw-semibold">Anak</label>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @forelse($children as $c)
            <input type="checkbox" class="btn-check" name="children[]" value="{{ $c['id'] }}" id="pc{{ $c['id'] }}" @checked(in_array($c['id'], (array) old('children', [])))>
            <label class="btn btn-outline-primary" for="pc{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }} <span class="small opacity-75">🪙{{ num($c['gp']) }}</span></label>
        @empty
            <span class="text-muted">Belum ada anak.</span>
        @endforelse
    </div>

    <div class="tab-content">
        <div class="tab-pane fade {{ $ded ? '' : 'show active' }}" id="tab-bonus">
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach($bonusPresets as [$i, $r, $p])
                    <button type="button" class="btn btn-sm btn-light border" data-preset data-reason="{{ $r }}" data-points="{{ $p }}">{{ $i }} {{ $r }} <strong>+{{ $p }}</strong></button>
                @endforeach
            </div>
        </div>
        @if($deductions)
        <div class="tab-pane fade {{ $ded ? 'show active' : '' }}" id="tab-deduct">
            <div class="alert alert-warning small">Potongan hanya mengurangkan <strong>GP</strong> (bukan XP/tahap) dan tidak akan menjadikan baki negatif. Beri tugasan yang berkait dengan kesilapan; GP dikembalikan selepas anak melaksanakannya dan anda mengesahkannya.</div>
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach($deductionPresets as [$i, $r, $p, $task])
                    <button type="button" class="btn btn-sm btn-light border" data-preset data-reason="{{ $r }}" data-points="{{ $p }}" data-task="{{ $task }}">{{ $i }} {{ $r }} <strong>−{{ $p }}</strong></button>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    <div class="row g-2">
        <div class="col-8 mb-3"><label class="form-label fw-semibold">Sebab</label><input class="form-control" name="reason" value="{{ old('reason') }}" required placeholder="cth. Menolong adik tanpa disuruh"></div>
        <div class="col-4 mb-3"><label class="form-label fw-semibold">Mata</label><input type="number" class="form-control" name="points" min="1" max="1000" value="{{ old('points', 10) }}" required></div>
    </div>
    @if($deductions)
    <div id="rec-wrap" @unless($ded) hidden @endunless>@include('parent.recovery._task-fields')</div>
    @endif
    <button class="btn btn-primary btn-lg w-100">Hantar</button>
</form>

<p class="small text-muted mt-2 mb-0">🎮 Mahu memberi ganjaran selain GP? <a href="{{ route('parent.playtime') }}">Anugerahkan masa main bersama</a>.</p>
@unless($deductions)
    <p class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Fungsi potongan mata dimatikan. Ia boleh diaktifkan di <a href="{{ route('parent.settings') }}">Tetapan</a> jika perlu.</p>
@endunless

<div class="g-section-title"><span>Rekod terkini</span><a href="{{ route('parent.recovery') }}" class="btn btn-sm btn-outline-primary">🔧 Pemulihan</a></div>
<div class="g-card">
    @forelse($recent as $t)
        <div class="d-flex align-items-center gap-2 border-bottom py-2">
            <span class="fs-4">{{ $t['avatar'] }}</span>
            <div class="flex-grow-1 small">
                <div class="fw-semibold {{ $t['cancelled'] ? 'text-decoration-line-through text-muted' : '' }}">{{ $t['reason'] }}</div>
                <div class="text-muted">{{ $t['child'] }} · {{ \Carbon\Carbon::parse($t['created_at'])->format('d/m H:i') }}</div>
            </div>
            <div class="fw-bold text-nowrap {{ $t['cancelled'] ? 'text-decoration-line-through text-muted' : ($t['gp'] < 0 ? 'text-danger' : 'text-emerald') }}">{{ $t['gp'] > 0 ? '+' : '' }}{{ $t['gp'] }}</div>
            @if($t['source'] === 'deduction')
                @php $st = $t['recovery'] ?? ($t['restored'] ? 'done' : 'none'); [$lbl, , $cls] = \App\Services\Recovery::STATES[$st]; @endphp
                <a href="{{ route('parent.recovery.show', $t['id']) }}" class="{{ $st === 'none' ? 'btn btn-sm btn-outline-primary' : 'g-chip text-decoration-none ' . $cls }}">{{ $st === 'none' ? 'Beri tugasan' : $lbl }}</a>
            @elseif($t['cancelled'])
                <span class="g-chip">Dibatalkan</span>
            @elseif($t['source'] === 'spontaneous')
                <form method="post" action="{{ route('parent.points.cancel', $t['id']) }}" data-confirm="Batalkan +{{ $t['gp'] }} ({{ $t['reason'] }}) untuk {{ $t['child'] }}? XP dan GP ini akan ditarik balik.">@csrf<button class="btn btn-sm btn-outline-danger" aria-label="Batalkan markah {{ $t['reason'] }} untuk {{ $t['child'] }}">Batal</button></form>
            @endif
        </div>
    @empty
        <div class="g-empty small">Belum ada rekod.</div>
    @endforelse
</div>
@endsection
