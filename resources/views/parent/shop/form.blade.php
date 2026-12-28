@extends('layouts.app', ['title' => $i ? 'Urus Item Kedai' : 'Tambah Item Kedai'])
@section('content')
@php
    $v = fn ($k, $def = null) => old($k, $i[$k] ?? $def);
    $all = !$i || $i['for_all'];
    $picked = session()->hasOldInput() ? array_map('intval', (array) old('children', [])) : ($all ? array_map(fn ($c) => (int) $c['id'], $children) : $i['children']);
@endphp
<a href="{{ route('parent.shop') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Kedai GP</a>
<h1 class="h4 my-2">{{ $i ? 'Urus item' : 'Tambah item ke kedai' }}</h1>
@unless($i)
<div class="btn-group w-100 mb-3" style="max-width:680px" role="group" aria-label="Jenis item">
    <a href="{{ route('parent.shop.create') }}" class="btn {{ $isGame ? 'btn-outline-primary' : 'btn-primary' }}" @unless($isGame) aria-current="true" @endunless>🎁 Barang atau perkhidmatan</a>
    <a href="{{ route('parent.shop.create', ['jenis' => 'permainan']) }}" class="btn {{ $isGame ? 'btn-primary' : 'btn-outline-primary' }}" @if($isGame) aria-current="true" @endif>🎮 Permainan</a>
</div>
@endunless

<form method="post" class="g-card p-4" style="max-width:680px" id="shop-form" action="{{ $i ? route('parent.shop.edit', $i['id']) : route('parent.shop.create') }}">
    @csrf
    @if($isGame)
    @unless($i)<input type="hidden" name="type" value="game">@endunless
    <div class="mb-3">
        <div class="form-label fw-semibold">Permainan</div>
        @foreach(\App\Services\Games::LEVELS as $level => $label)
        <div class="small fw-semibold text-muted mb-1">{{ $label }}</div>
        <div class="d-flex flex-wrap gap-2 mb-2">
            @foreach(array_filter(\App\Services\Games::LIST, fn ($g) => $g[3] === $level) as $code => $g)
            <input type="radio" class="btn-check" name="game" value="{{ $code }}" id="sg-{{ $code }}" @checked((string) $v('game') === (string) $code) required autocomplete="off">
            <label class="btn btn-outline-primary" for="sg-{{ $code }}">{{ $g[0] }} {{ $g[1] }}</label>
            @endforeach
        </div>
        @endforeach
    </div>
    <div class="row g-2">
        <div class="col-12 col-sm-4 mb-3"><label class="form-label fw-semibold" for="sg-min">Tempoh bermain</label>
            <select class="form-select" id="sg-min" name="minutes">@foreach(array_unique([...\App\Services\Games::MINUTES, (int) ($i['minutes'] ?? 10)]) as $m)<option value="{{ $m }}" @selected((int) $v('minutes', 10) === $m)>{{ $m }} minit</option>@endforeach</select></div>
        <div class="col-6 col-sm-4 mb-3"><label class="form-label fw-semibold" for="sg-from">Dibuka dari</label><input type="time" class="form-control" id="sg-from" name="opens_at" value="{{ $v('opens_at', '17:00') }}" required></div>
        <div class="col-6 col-sm-4 mb-3"><label class="form-label fw-semibold" for="sg-until">Hingga</label><input type="time" class="form-control" id="sg-until" name="closes_at" value="{{ $v('closes_at', '21:00') }}" required></div>
    </div>
    @else
    <div class="row g-2">
        <div class="col-3 col-sm-2 mb-2"><label class="form-label fw-semibold" for="sh-icon">Ikon</label><input class="form-control text-center fs-4 p-1" id="sh-icon" name="icon" value="{{ $v('icon', '🎁') }}" maxlength="16" autocomplete="off"></div>
        <div class="col-9 col-sm-10 mb-2"><label class="form-label fw-semibold" for="sh-name">Ganjaran</label><input class="form-control" id="sh-name" name="name" value="{{ $v('name') }}" maxlength="120" required placeholder="cth. Pilih menu makan malam"></div>
    </div>
    @unless($i)
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach($ideas as [$icon, $name, $price])<button type="button" class="btn btn-sm btn-light border" data-idea="{{ $name }}" data-icon-value="{{ $icon }}" data-price="{{ $price }}">{{ $icon }} {{ $name }} · {{ num($price) }} GP</button>@endforeach
    </div>
    @endunless
    @endif
    <div class="mb-3"><label class="form-label fw-semibold" for="sh-note">Penerangan atau syarat (pilihan)</label><input class="form-control" id="sh-note" name="note" value="{{ $v('note') }}" maxlength="255" placeholder="cth. Pada hujung minggu sahaja"></div>

    <div class="row g-2">
        <div class="col-sm-6 mb-3">
            <label class="form-label fw-semibold" for="sh-price">Harga (GP)</label>
            <input type="number" class="form-control" id="sh-price" name="price" min="1" max="100000" value="{{ $v('price') }}" required>
            @if($isGame)<div class="form-text">Permainan yang melatih minda boleh diberi harga lebih murah untuk menggalakkannya.</div>@endif
        </div>
        @unless($isGame)
        <div class="col-sm-6 mb-3">
            <label class="form-label fw-semibold" for="sh-limit">Had setiap anak</label>
            <select class="form-select" id="sh-limit" name="limit_per">
                <option value="">Tiada had</option>
                @foreach(\App\Services\Shop::LIMITS as $k => $label)<option value="{{ $k }}" @selected($v('limit_per') === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
        @endunless
    </div>

    <div class="mb-3">
        <div class="form-label fw-semibold">Untuk siapa?</div>
        @foreach($children as $c)
        <div class="form-check py-1">
            <input class="form-check-input" type="checkbox" name="children[]" value="{{ $c['id'] }}" id="sc{{ $c['id'] }}" @checked(in_array((int) $c['id'], $picked, true))>
            <label class="form-check-label" for="sc{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }} <span class="small text-muted d-block">Purata {{ num($average[$c['id']] ?? 0) }} GP seminggu</span></label>
        </div>
        @endforeach
        <div class="form-text">Jika purata anak jauh berbeza, sediakan ganjaran berasingan dengan harga yang sesuai bagi adik dan abang. Apabila semua anak dipilih, anak yang ditambah kemudian juga akan melihatnya.</div>
    </div>
    @if($isGame)<p class="small text-muted">Permainan terus boleh dimainkan selepas ditebus, tanpa menunggu kelulusan. Jumlah masa sehari bagi setiap anak ditetapkan dalam <a href="{{ route('parent.games') }}">Had masa bermain</a>.</p>@endif
    <button class="btn btn-primary btn-lg w-100">Simpan</button>
</form>

@if($i)
<div class="g-card mt-3 d-flex flex-wrap gap-2" style="max-width:680px">
    <form method="post" action="{{ route('parent.shop.toggle', $i['id']) }}">@csrf<button class="btn btn-outline-secondary">{{ $i['is_active'] ? 'Sembunyikan daripada kedai' : 'Paparkan semula' }}</button></form>
    <form method="post" action="{{ route('parent.shop.delete', $i['id']) }}" data-confirm="Padam item ini sepenuhnya?">@csrf<button class="btn btn-outline-danger">Padam</button></form>
</div>
@endif
@endsection
@push('scripts')
<script>
document.getElementById('shop-form').addEventListener('click', (e) => {
    const b = e.target.closest('[data-idea]');
    if (!b) return;
    const f = e.currentTarget.elements;
    f.name.value = b.dataset.idea;
    f.icon.value = b.dataset.iconValue;
    f.price.value = b.dataset.price;
});
</script>
@endpush
