@extends('layouts.app', ['title' => $i ? 'Urus Ganjaran Kedai' : 'Tambah Ganjaran Kedai'])
@section('content')
@php
    $v = fn ($k, $def = null) => old($k, $i[$k] ?? $def);
    $all = !$i || $i['for_all'];
    $picked = session()->hasOldInput() ? array_map('intval', (array) old('children', [])) : ($all ? array_map(fn ($c) => (int) $c['id'], $children) : $i['children']);
@endphp
<a href="{{ route('parent.shop') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Kedai ganjaran</a>
<h1 class="h4 my-2">{{ $i ? 'Urus ganjaran' : 'Tambah ganjaran ke kedai' }}</h1>

<form method="post" class="g-card p-4" style="max-width:680px" id="shop-form" action="{{ $i ? route('parent.shop.edit', $i['id']) : route('parent.shop.create') }}">
    @csrf
    <div class="row g-2">
        <div class="col-3 col-sm-2 mb-2"><label class="form-label fw-semibold" for="sh-icon">Ikon</label><input class="form-control text-center fs-4 p-1" id="sh-icon" name="icon" value="{{ $v('icon', '🎁') }}" maxlength="16" autocomplete="off"></div>
        <div class="col-9 col-sm-10 mb-2"><label class="form-label fw-semibold" for="sh-name">Ganjaran</label><input class="form-control" id="sh-name" name="name" value="{{ $v('name') }}" maxlength="120" required placeholder="cth. Pilih menu makan malam"></div>
    </div>
    @unless($i)
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach($ideas as [$icon, $name, $price])<button type="button" class="btn btn-sm btn-light border" data-idea="{{ $name }}" data-icon-value="{{ $icon }}" data-price="{{ $price }}">{{ $icon }} {{ $name }} · {{ num($price) }} GP</button>@endforeach
    </div>
    @endunless
    <div class="mb-3"><label class="form-label fw-semibold" for="sh-note">Penerangan atau syarat (pilihan)</label><input class="form-control" id="sh-note" name="note" value="{{ $v('note') }}" maxlength="255" placeholder="cth. Pada hujung minggu sahaja"></div>

    <div class="row g-2">
        <div class="col-sm-6 mb-3">
            <label class="form-label fw-semibold" for="sh-price">Harga (GP)</label>
            <input type="number" class="form-control" id="sh-price" name="price" min="1" max="100000" value="{{ $v('price') }}" required>
        </div>
        <div class="col-sm-6 mb-3">
            <label class="form-label fw-semibold" for="sh-limit">Had setiap anak</label>
            <select class="form-select" id="sh-limit" name="limit_per">
                <option value="">Tiada had</option>
                @foreach(\App\Services\Shop::LIMITS as $k => $label)<option value="{{ $k }}" @selected($v('limit_per') === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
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
    <button class="btn btn-primary btn-lg w-100">Simpan</button>
</form>

@if($i)
<div class="g-card mt-3 d-flex flex-wrap gap-2" style="max-width:680px">
    <form method="post" action="{{ route('parent.shop.toggle', $i['id']) }}">@csrf<button class="btn btn-outline-secondary">{{ $i['is_active'] ? 'Sembunyikan daripada kedai' : 'Paparkan semula' }}</button></form>
    <form method="post" action="{{ route('parent.shop.delete', $i['id']) }}" data-confirm="Padam ganjaran ini sepenuhnya?">@csrf<button class="btn btn-outline-danger">Padam</button></form>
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
