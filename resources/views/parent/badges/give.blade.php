@extends('layouts.app', ['title' => 'Beri Lencana'])
@section('content')
@php $picked = array_map('intval', (array) old('children', $pick ? [$pick] : [])); @endphp
<a href="{{ route('parent.badges') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Lencana</a>
<h1 class="h4 my-2">Beri lencana</h1>
<form method="post" action="{{ route('parent.badges.give') }}" class="g-card" style="max-width:760px">
    @csrf
    <div class="form-label fw-semibold">Anak</div>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @forelse($children as $c)
            <input type="checkbox" class="btn-check" name="children[]" value="{{ $c['id'] }}" id="bc{{ $c['id'] }}" @checked(in_array((int) $c['id'], $picked, true))>
            <label class="btn btn-outline-primary" for="bc{{ $c['id'] }}">{{ $c['avatar'] }} {{ $c['name'] }}</label>
        @empty
            <span class="text-muted">Belum ada anak.</span>
        @endforelse
    </div>

    <div class="form-label fw-semibold">Lencana</div>
    <div class="g-form-types mb-2">
        @foreach($badges as $b)
        <label><input type="radio" name="code" value="{{ $b['code'] }}" required @checked(old('code') === $b['code'])><span><strong>{{ $b['icon'] }} {{ $b['name'] }}</strong><small>{{ $b['desc'] }}</small></span></label>
        @endforeach
    </div>
    <a href="{{ route('parent.badges.custom') }}" class="small fw-bold d-inline-block mb-3">Cipta lencana sendiri</a>

    <div class="mb-3">
        <label class="form-label fw-semibold" for="bg-note">Apa yang anda lihat?</label>
        <textarea class="form-control" id="bg-note" name="note" rows="2" maxlength="255" required placeholder="cth. Berani keluar rumah waktu malam untuk membuat tugasan">{{ old('note') }}</textarea>
        <div class="form-text">Anak akan membaca cerita ini. Sebut perbuatannya, supaya anak tahu apa yang patut diteruskan.</div>
    </div>
    <button class="btn btn-primary btn-lg w-100">Beri lencana Gangsa</button>
    <div class="form-text text-center">Setiap lencana bermula dengan Gangsa dan boleh dinaikkan ke Perak dan Emas.</div>
</form>
@endsection
