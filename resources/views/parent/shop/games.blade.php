@extends('layouts.app', ['title' => 'Had Masa Bermain'])
@section('content')
@php use App\Services\Games; $old = session()->hasOldInput(); @endphp
<a href="{{ route('parent.shop') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Kedai GP</a>
<h1 class="h4 my-2">🎮 Had masa bermain</h1>
<p class="small text-muted">Had ini meliputi semua permainan dalam sehari. Harga, tempoh dan waktu setiap permainan ditetapkan pada itemnya dalam kedai. Bermain sendirian tidak memberi mata, dan permainan berhenti sendiri apabila masa tamat. <a href="{{ route('parent.play') }}">Main bersama</a> turut dikira dalam had ini, kecuali <a href="{{ route('parent.playtime') }}">masa yang anda anugerahkan</a>.</p>
<a href="{{ route('parent.shop.create', ['jenis' => 'permainan']) }}" class="btn btn-outline-primary mb-3"><i class="bi bi-plus-lg"></i> Tambah permainan ke kedai</a>

<form method="post" action="{{ route('parent.games') }}" style="max-width:680px">
    @csrf
    <div class="g-card">
        <div class="form-check form-switch fs-5">
            <input class="form-check-input" type="checkbox" role="switch" id="gm-on" name="on" value="1" @checked($old ? old('on') : $on)>
            <label class="form-check-label fw-bold" for="gm-on">Buka permainan</label>
        </div>
        <div class="form-text mb-2">Matikan untuk menutup semua permainan buat sementara, contohnya pada musim peperiksaan. Baki masa anak kekal disimpan.</div>
        @foreach($children as $c)
        <div class="d-flex align-items-center gap-2 py-2 border-top">
            <label class="flex-grow-1 min-w-0" for="gl{{ $c['id'] }}"><span class="fs-4">{{ $c['avatar'] }}</span> {{ $c['name'] }}</label>
            <div class="input-group" style="width:11.5rem"><input type="number" class="form-control" id="gl{{ $c['id'] }}" name="limits[{{ $c['id'] }}]" min="0" max="{{ Games::DAILY_MAX }}" step="5" value="{{ old('limits.' . $c['id'], $limits[$c['id']]) }}" required><span class="input-group-text">minit sehari</span></div>
        </div>
        @endforeach
        <div class="form-text">Isi 0 jika anak ini tidak dibenarkan bermain.</div>
    </div>
    <button class="btn btn-primary btn-lg w-100 mt-3">Simpan</button>
</form>

<div class="g-section-title">🧪 Cuba sendiri</div>
<p class="small text-muted mb-2">Percuma dan tanpa had masa, untuk ibu bapa sahaja.</p>
<div class="g-games" style="max-width:680px">
    @foreach(Games::LIST as $code => $g)
    <a href="{{ route('parent.games.try', $code) }}" class="g-game is-{{ $code }}"><span class="e">{{ $g[0] }}</span><span class="fw-bold d-block">{{ $g[1] }}</span><span class="small text-muted">{{ $g[2] }}</span></a>
    @endforeach
</div>

@if($sessions)
<details class="g-card mt-3" style="max-width:680px">
    <summary class="fw-bold">Rekod masa bermain</summary>
    @foreach($sessions as $x)
    <div class="d-flex align-items-center gap-2 py-2 border-top {{ $loop->first ? 'mt-2' : '' }}">
        <span class="fs-4">{{ $x['avatar'] }}</span>
        <div class="small flex-grow-1">
            <div class="fw-semibold">{{ $x['child'] }} · {{ implode(', ', array_map(fn ($g) => Games::LIST[$g][1], Games::codes($x))) }} · {{ $x['minutes'] }} minit · {{ num($x['price']) }} GP</div>
            <div class="text-muted">{{ tarikh(substr($x['created_at'], 0, 10), false, true) }}, {{ jam(substr($x['created_at'], 11, 5)) }} · {{ $x['refunded_at'] ? 'GP dikembalikan' : ($x['left_sec'] > 0 ? 'Baki ' . (int) ceil($x['left_sec'] / 60) . ' minit' : 'Selesai') }}</div>
        </div>
        @unless($x['refunded_at'])<form method="post" action="{{ route('parent.games.refund', $x['id']) }}" data-confirm="Batalkan masa bermain ini dan kembalikan {{ num($x['price']) }} GP?">@csrf<button class="btn btn-sm btn-light border">Batal</button></form>@endunless
    </div>
    @endforeach
</details>
@endif
@endsection
