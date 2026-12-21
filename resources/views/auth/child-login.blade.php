@extends('layouts.app', ['title' => 'Log Masuk Anak', 'nav' => 'none'])
@section('content')
@component('auth._shell')
    <div class="g-card p-4">
        <h2 class="h5 mb-1">Assalamualaikum! 👋</h2>
        <p class="text-muted small mb-3">Minta ayah atau ibu berikan kod keluarga jika belum tahu.</p>
        <form method="post" action="{{ url('/masuk/anak') }}" novalidate>
            @csrf
            <div class="mb-3">
                <label class="form-label fw-semibold" for="code">Kod keluarga</label>
                <input class="form-control form-control-lg text-uppercase fw-bold" id="code" name="code" value="{{ old('code', $code) }}" maxlength="12" required autocapitalize="characters" style="letter-spacing:3px">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="username">Nama pengguna</label>
                <input class="form-control form-control-lg" id="username" name="username" value="{{ old('username') }}" required autocapitalize="off" autocomplete="username">
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="pin">PIN</label>
                <input type="password" class="form-control form-control-lg text-center fw-bold" id="pin" name="pin" inputmode="numeric" pattern="[0-9]*" maxlength="6" required autocomplete="current-password" style="letter-spacing:8px">
            </div>
            <button class="btn btn-primary btn-lg w-100">Jom masuk 🌱</button>
        </form>
    </div>
    <p class="text-center mt-3 mb-0"><a href="{{ route('login') }}"><i class="bi bi-arrow-left"></i> Log masuk ibu bapa</a></p>
@endcomponent
@endsection
