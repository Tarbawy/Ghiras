@extends('layouts.app', ['title' => 'Log Masuk', 'nav' => 'none'])
@section('content')
@component('auth._shell')
    <div class="g-card p-4">
        <h2 class="h5 mb-3">Log masuk ibu bapa</h2>
        <form method="post" action="{{ url('/masuk') }}" novalidate>
            @csrf
            <div class="mb-3">
                <label class="form-label fw-semibold" for="email">E-mel</label>
                <input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" autofocus>
            </div>
            <div class="mb-3">
                <label class="form-label fw-semibold" for="password">Kata laluan</label>
                <input type="password" class="form-control" id="password" name="password" required autocomplete="current-password">
            </div>
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" name="remember" value="1" id="remember" checked>
                <label class="form-check-label" for="remember">Ingat saya pada peranti ini</label>
            </div>
            <button class="btn btn-primary btn-lg w-100">Log masuk</button>
        </form>
    </div>
    <a href="{{ route('login.child') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none mt-3">
        <span style="font-size:2rem">🧒</span>
        <span><span class="fw-bold d-block">Saya anak</span><span class="small text-muted">Masuk dengan kod keluarga dan PIN</span></span>
        <i class="bi bi-chevron-right ms-auto text-muted"></i>
    </a>
    @if($allowRegister)
        <p class="text-center mt-3 mb-0">Belum berdaftar? <a href="{{ route('register') }}" class="fw-bold">Daftar keluarga baharu</a></p>
    @endif
@endcomponent
@endsection
