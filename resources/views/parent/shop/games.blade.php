@extends('layouts.app', ['title' => 'Permainan'])
@section('content')
@php use App\Services\Games; $old = session()->hasOldInput(); @endphp
<a href="{{ route('parent.shop') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Kedai ganjaran</a>
<h1 class="h4 my-2">🎮 Permainan</h1>
<p class="small text-muted">Anak menebus masa bermain dengan GP. Tebusan diluluskan secara automatik dalam had di bawah, dan bermain tidak memberi mata. Apabila masa tamat, permainan berhenti sendiri.</p>

<form method="post" action="{{ route('parent.games') }}" style="max-width:680px">
    @csrf
    <div class="g-card">
        <div class="form-check form-switch fs-5 mb-3">
            <input class="form-check-input" type="checkbox" role="switch" id="gm-on" name="on" value="1" @checked($old ? old('on') : $s['on'])>
            <label class="form-check-label fw-bold" for="gm-on">Buka permainan</label>
        </div>
        <div class="row g-2">
            <div class="col-12 col-sm-4">
                <label class="form-label fw-semibold" for="gm-min">Tempoh satu sesi</label>
                <select class="form-select" id="gm-min" name="minutes">@foreach(Games::MINUTES as $m)<option value="{{ $m }}" @selected((int) old('minutes', $s['minutes']) === $m)>{{ $m }} minit</option>@endforeach</select>
            </div>
            <div class="col-6 col-sm-4"><label class="form-label fw-semibold" for="gm-from">Dibuka dari</label><input type="time" class="form-control" id="gm-from" name="from" value="{{ old('from', $s['from']) }}" required></div>
            <div class="col-6 col-sm-4"><label class="form-label fw-semibold" for="gm-until">Hingga</label><input type="time" class="form-control" id="gm-until" name="until" value="{{ old('until', $s['until']) }}" required></div>
        </div>
    </div>

    @foreach($rules as $cid => $r)
    @php $c = $r['child']; $games = $old ? (array) old("rules.$cid.games", []) : $r['games']; $years = age($c['birth_date']); @endphp
    <div class="g-card">
        <div class="g-card-title"><span class="fs-4">{{ $c['avatar'] }}</span> {{ $c['name'] }}@if($years !== null)<span class="small fw-normal text-muted">{{ $years }} tahun</span>@endif</div>
        @foreach(Games::LEVELS as $level => $label)
        <div class="small fw-semibold text-muted mb-1">{{ $label }}</div>
        <div class="d-flex flex-wrap gap-2 mb-2">
            @foreach(array_filter(Games::LIST, fn ($g) => $g[3] === $level) as $code => $g)
            <input type="checkbox" class="btn-check" name="rules[{{ $cid }}][games][]" value="{{ $code }}" id="g{{ $cid }}-{{ $code }}" @checked(in_array((string) $code, $games, true)) autocomplete="off">
            <label class="btn btn-outline-primary" for="g{{ $cid }}-{{ $code }}">{{ $g[0] }} {{ $g[1] }}</label>
            @endforeach
        </div>
        @endforeach
        <div class="row g-2 mt-1">
            <div class="col-6"><label class="form-label small fw-semibold mb-1" for="gp{{ $cid }}">Harga satu sesi (GP)</label><input type="number" class="form-control" id="gp{{ $cid }}" name="rules[{{ $cid }}][price]" min="1" max="100000" value="{{ old("rules.$cid.price", $r['price']) }}" required></div>
            <div class="col-6"><label class="form-label small fw-semibold mb-1" for="gd{{ $cid }}">Had sehari</label>
                <select class="form-select" id="gd{{ $cid }}" name="rules[{{ $cid }}][per_day]">@for($n = 1; $n <= Games::MAX_PER_DAY; $n++)<option value="{{ $n }}" @selected((int) old("rules.$cid.per_day", $r['per_day']) === $n)>{{ $n }} sesi</option>@endfor</select></div>
        </div>
        <div class="form-text">Purata {{ num($r['average']) }} GP seminggu.{{ $r['saved'] ? '' : ' Pilihan di atas ialah cadangan mengikut umur.' }} Jika tiada permainan dipilih, permainan ditutup untuk anak ini.</div>
    </div>
    @endforeach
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
            <div class="fw-semibold">{{ $x['child'] }} · {{ $x['minutes'] }} minit · {{ num($x['price']) }} GP</div>
            <div class="text-muted">{{ tarikh(substr($x['created_at'], 0, 10), false, true) }}, {{ jam(substr($x['created_at'], 11, 5)) }} · {{ $x['refunded_at'] ? 'GP dikembalikan' : ($x['left_sec'] > 0 ? 'Baki ' . (int) ceil($x['left_sec'] / 60) . ' minit' : 'Selesai') }}</div>
        </div>
        @unless($x['refunded_at'])<form method="post" action="{{ route('parent.games.refund', $x['id']) }}" data-confirm="Batalkan sesi ini dan kembalikan {{ num($x['price']) }} GP?">@csrf<button class="btn btn-sm btn-light border">Batal</button></form>@endunless
    </div>
    @endforeach
</details>
@endif
@endsection
