@extends('layouts.app', ['title' => 'Tukar kata laluan', 'nav' => 'none'])
@section('content')
@component('auth._shell')
    <div class="g-card p-4">
        <h2 class="h5 mb-2">🔑 Tukar kata laluan</h2>
        <p class="small text-muted">{{ $me->name }}, pentadbir telah menetapkan kata laluan sementara untuk akaun anda. Pilih kata laluan baharu yang hanya anda tahu sebelum meneruskan.</p>
        <form method="post" action="{{ route('password.change') }}">
            @csrf
            <input type="email" class="d-none" name="email" value="{{ $me->email }}" autocomplete="username" readonly tabindex="-1" aria-hidden="true">
            @foreach(['current_password' => ['Kata laluan sementara', 'current-password'], 'new_password' => ['Kata laluan baharu (min. 8 aksara)', 'new-password'], 'new_password_confirmation' => ['Sahkan kata laluan baharu', 'new-password']] as $n => [$label, $ac])
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="{{ $n }}">{{ $label }}</label>
                    <input type="password" class="form-control" id="{{ $n }}" name="{{ $n }}" required autocomplete="{{ $ac }}" @if($ac === 'new-password') minlength="8" @endif>
                </div>
            @endforeach
            <button class="btn btn-primary btn-lg w-100">Simpan kata laluan baharu</button>
        </form>
    </div>
    <form method="post" action="{{ route('logout') }}" class="text-center mt-3">@csrf<button class="btn btn-link btn-sm">Log keluar</button></form>
@endcomponent
@endsection
