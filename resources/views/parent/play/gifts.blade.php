@extends('layouts.app', ['title' => 'Beri Masa Bermain'])
@section('content')
@php use App\Services\PlayGifts; @endphp
<a href="{{ route('parent.play') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Main bersama</a>
<h1 class="h4 my-2">🎁 Beri masa bermain</h1>
<p class="small text-muted">Ganjaran untuk kerja yang telah dilaksanakan. Masa ini di luar <a href="{{ route('parent.games') }}">had masa sehari</a>: had harian digunakan dahulu, kemudian masa anugerah, dan bakinya disimpan untuk hari lain. Ia hanya untuk Main bersama, dalam waktu bermain yang ditetapkan.</p>

<form method="post" action="{{ route('parent.playtime') }}" class="g-card" style="max-width:680px">
    @csrf
    <div class="form-label fw-semibold">Anak</div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @forelse($children as $c)
        <input type="checkbox" class="btn-check" name="children[]" value="{{ $c['id'] }}" id="pg{{ $c['id'] }}" @checked(in_array($c['id'], (array) old('children', [])))>
        <label class="btn btn-outline-primary" for="pg{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }}@if($left[$c['id']]) <span class="small opacity-75">baki {{ (int) ceil($left[$c['id']] / 60) }} minit</span>@endif</label>
        @empty
        <span class="text-muted">Belum ada anak.</span>
        @endforelse
    </div>
    <label class="form-label fw-semibold" for="pg-reason">Kerja yang dilaksanakan</label>
    <input class="form-control mb-3" id="pg-reason" name="reason" maxlength="120" value="{{ old('reason') }}" placeholder="cth. Mengemas bilik tanpa disuruh" required>
    <label class="form-label fw-semibold" for="pg-min">Tempoh</label>
    <div class="input-group mb-1"><input type="number" class="form-control" id="pg-min" name="minutes" min="{{ PlayGifts::MIN }}" max="{{ PlayGifts::MAX }}" step="5" value="{{ old('minutes', 15) }}" required><span class="input-group-text">minit</span></div>
    <div class="form-text mb-3">Satu permainan mengambil masa paling lama 4 hingga 20 minit. Anak akan melihat sebab dan tempohnya.</div>
    <button class="btn btn-gold btn-lg w-100">Beri masa bermain</button>
</form>

@if($history)
<div class="g-section-title">📋 Masa yang telah diberi</div>
<div class="g-card" style="max-width:680px">
    @foreach($history as $g)
    <div class="d-flex align-items-center gap-2 py-2 {{ $loop->first ? '' : 'border-top' }}">
        <span class="fs-4">{{ $g['avatar'] ?: '🧒' }}</span>
        <div class="small flex-grow-1 min-w-0">
            <div class="fw-semibold">{{ $g['child'] }} · {{ $g['minutes'] }} minit</div>
            <div>{{ $g['reason'] }}</div>
            <div class="text-muted">{{ tarikh(substr($g['created_at'], 0, 10), false, true) }} · {{ $g['cancelled_at'] ? 'Dibatalkan' : ($g['left_sec'] > 0 ? 'Baki ' . (int) ceil($g['left_sec'] / 60) . ' minit' : 'Habis digunakan') }}</div>
        </div>
        @if(!$g['cancelled_at'] && $g['left_sec'] > 0)<form method="post" action="{{ route('parent.playtime.cancel', $g['id']) }}" data-confirm="Batalkan baki masa bermain ini?">@csrf<button class="btn btn-sm btn-light border">Batal</button></form>@endif
    </div>
    @endforeach
</div>
@endif
@endsection
