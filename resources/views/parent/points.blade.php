@extends('layouts.app', ['title' => 'Markah Spontan'])
@section('content')
<h1 class="h4 mb-1">Markah spontan</h1>
<p class="small text-muted">Hargai kebaikan sebaik sahaja ia berlaku (<strong>targhib</strong>). Anda boleh memilih beberapa anak serentak.</p>

<form method="post" action="{{ route('parent.points') }}" class="g-card">
    @csrf
    <input type="hidden" name="type" value="bonus" id="ptype">
    @if($deductions)
    <ul class="nav nav-pills mb-3" role="tablist">
        <li class="nav-item"><button type="button" class="nav-link active" data-bs-toggle="pill" data-bs-target="#tab-bonus" onclick="document.getElementById('ptype').value='bonus'">🌟 Penghargaan</button></li>
        <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="pill" data-bs-target="#tab-deduct" onclick="document.getElementById('ptype').value='deduction'">🔧 Perlu diperbaiki</button></li>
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
        <div class="tab-pane fade show active" id="tab-bonus">
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach($bonusPresets as [$i, $r, $p])
                    <button type="button" class="btn btn-sm btn-light border" data-preset data-reason="{{ $r }}" data-points="{{ $p }}">{{ $i }} {{ $r }} <strong>+{{ $p }}</strong></button>
                @endforeach
            </div>
        </div>
        @if($deductions)
        <div class="tab-pane fade" id="tab-deduct">
            <div class="alert alert-warning small">Potongan hanya mengurangkan <strong>GP</strong> (bukan XP/tahap) dan tidak akan menjadikan baki negatif. Utamakan pemulihan: apabila anak meminta maaf dan membetulkan tindakan, tekan <em>Pulihkan</em>.</div>
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach($deductionPresets as [$i, $r, $p])
                    <button type="button" class="btn btn-sm btn-light border" data-preset data-reason="{{ $r }}" data-points="{{ $p }}">{{ $i }} {{ $r }} <strong>−{{ $p }}</strong></button>
                @endforeach
            </div>
        </div>
        @endif
    </div>

    <div class="row g-2">
        <div class="col-8 mb-3"><label class="form-label fw-semibold">Sebab</label><input class="form-control" name="reason" value="{{ old('reason') }}" required placeholder="cth. Menolong adik tanpa disuruh"></div>
        <div class="col-4 mb-3"><label class="form-label fw-semibold">Mata</label><input type="number" class="form-control" name="points" min="1" max="1000" value="{{ old('points', 10) }}" required></div>
    </div>
    <button class="btn btn-primary btn-lg w-100">Hantar</button>
</form>

@unless($deductions)
    <p class="small text-muted mt-2"><i class="bi bi-info-circle"></i> Fungsi potongan mata dimatikan. Ia boleh diaktifkan di <a href="{{ route('parent.settings') }}">Tetapan</a> jika perlu.</p>
@endunless

<div class="g-section-title">Rekod terkini</div>
<div class="g-card">
    @forelse($recent as $t)
        <div class="d-flex align-items-center gap-2 border-bottom py-2">
            <span class="fs-4">{{ $t['avatar'] }}</span>
            <div class="flex-grow-1 small">
                <div class="fw-semibold">{{ $t['reason'] }}</div>
                <div class="text-muted">{{ $t['child'] }} · {{ \Carbon\Carbon::parse($t['created_at'])->format('d/m H:i') }}</div>
            </div>
            <div class="fw-bold text-nowrap {{ $t['gp'] < 0 ? 'text-danger' : 'text-emerald' }}">{{ $t['gp'] > 0 ? '+' : '' }}{{ $t['gp'] }}</div>
            @if($t['source'] === 'deduction' && !$t['restored'])
                <form method="post" action="{{ route('parent.points.restore', $t['id']) }}">@csrf<button class="btn btn-sm btn-outline-primary">Pulihkan</button></form>
            @elseif($t['source'] === 'deduction')
                <span class="g-chip g-chip-emerald">Dipulihkan</span>
            @endif
        </div>
    @empty
        <div class="g-empty small">Belum ada rekod.</div>
    @endforelse
</div>
@endsection
