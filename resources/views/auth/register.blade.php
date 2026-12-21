@extends('layouts.app', ['title' => 'Daftar Keluarga', 'nav' => 'none'])
@section('content')
@component('auth._shell')
    <div class="g-card p-4">
        <h2 class="h5 mb-1">Daftar keluarga baharu</h2>
        <p class="text-muted small mb-3">Akaun ini untuk ibu bapa atau penjaga. Profil anak ditambah selepas ini.</p>
        <form method="post" action="{{ url('/daftar') }}" novalidate>
            @csrf
            <div class="mb-3">
                <label class="form-label fw-semibold" for="family">Nama keluarga</label>
                <input class="form-control" id="family" name="family" value="{{ old('family') }}" placeholder="cth. Keluarga Abdullah" required>
            </div>
            <div class="row g-2">
                <div class="col-7 mb-3">
                    <label class="form-label fw-semibold" for="name">Nama anda</label>
                    <input class="form-control" id="name" name="name" value="{{ old('name') }}" required>
                </div>
                <div class="col-5 mb-3">
                    <label class="form-label fw-semibold" for="relation">Saya</label>
                    <select class="form-select" id="relation" name="relation" required>
                        @foreach(['ayah' => 'Ayah', 'ibu' => 'Ibu', 'penjaga' => 'Penjaga'] as $k => $v)
                            <option value="{{ $k }}" @selected(old('relation') === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="email">E-mel</label>
                <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required autocomplete="username">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="password">Kata laluan (min. 8 aksara)</label>
                <input type="password" class="form-control" id="password" name="password" required autocomplete="new-password">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="password_confirmation">Sahkan kata laluan</label>
                <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" required autocomplete="new-password">
            </div>
            <button class="btn btn-primary btn-lg w-100">Daftar &amp; mula menyemai 🌱</button>
        </form>
    </div>
    <p class="text-center mt-3 mb-0">Sudah ada akaun? <a href="{{ route('login') }}" class="fw-bold">Log masuk</a></p>
@endcomponent
@endsection
