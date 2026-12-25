@extends('layouts.app', ['title' => 'Lencana Sendiri'])
@section('content')
<a href="{{ route('parent.badges') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Lencana</a>
<h1 class="h4 my-2">{{ $edit ? 'Ubah lencana' : 'Cipta lencana sendiri' }}</h1>
<form method="post" action="{{ $edit ? route('parent.badges.custom.edit', $edit['id']) : route('parent.badges.custom') }}" class="g-card" style="max-width:680px">
    @csrf
    <div class="row g-2">
        <div class="col-3 col-sm-2 mb-2"><label class="form-label fw-semibold" for="cb-icon">Ikon</label><input class="form-control text-center fs-4 p-1" id="cb-icon" name="icon" value="{{ old('icon', $edit['icon'] ?? '⭐') }}" maxlength="16" required autocomplete="off"></div>
        <div class="col-9 col-sm-10 mb-2"><label class="form-label fw-semibold" for="cb-name">Nama lencana</label><input class="form-control" id="cb-name" name="name" value="{{ old('name', $edit['name'] ?? '') }}" maxlength="60" required placeholder="cth. Chef Cilik"></div>
    </div>
    @include('partials.icon-picker', ['target' => '#cb-icon'])
    <div class="mb-3"><label class="form-label fw-semibold" for="cb-desc">Maksud (pilihan)</label><input class="form-control" id="cb-desc" name="description" value="{{ old('description', $edit['description'] ?? '') }}" maxlength="190" placeholder="cth. Rajin membantu di dapur"></div>
    <button class="btn btn-primary w-100">Simpan</button>
</form>

@if($list)
<div class="g-section-title">Lencana keluarga kami</div>
<div class="g-card" style="max-width:680px">
    @foreach($list as $x)
    <div class="d-flex align-items-center gap-2 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
        <span class="fs-3">{{ $x['icon'] }}</span>
        <div class="flex-grow-1 small"><div class="fw-bold">{{ $x['name'] }}@unless($x['is_active']) <span class="g-chip">Disembunyikan</span>@endunless</div><div class="text-muted">{{ $x['description'] }}</div></div>
        <a href="{{ route('parent.badges.custom.edit', $x['id']) }}" class="btn btn-sm btn-light border" aria-label="Ubah {{ $x['name'] }}"><i class="bi bi-pencil"></i></a>
        @if($x['is_active'])
        <form method="post" action="{{ route('parent.badges.custom.remove', $x['id']) }}" data-confirm="Buang {{ $x['name'] }} daripada pilihan? Anak yang telah menerimanya masih memilikinya.">@csrf<button class="btn btn-sm btn-outline-danger" aria-label="Buang {{ $x['name'] }}"><i class="bi bi-trash"></i></button></form>
        @else
        <form method="post" action="{{ route('parent.badges.custom.restore', $x['id']) }}">@csrf<button class="btn btn-sm btn-outline-primary">Papar</button></form>
        @endif
    </div>
    @endforeach
</div>
@endif
@endsection
