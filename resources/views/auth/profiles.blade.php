@extends('layouts.app', ['title' => 'Pilih Profil', 'nav' => 'none'])
@section('content')
@component('auth._shell', ['wide' => true])
    <div class="text-center mb-3">
        <h2 class="h4 mb-0">Keluarga {{ $family->name }}</h2>
        <div class="text-muted">Siapa yang ingin masuk?</div>
    </div>
    <div class="g-profile-grid">
        @foreach($children as $c)
            <button type="button" class="g-profile" data-profile="{{ $c['id'] }}" data-name="{{ $c['name'] }}" data-role="child">
                <div class="g-avatar">{{ $c['avatar'] ?: '👦' }}</div>
                <div class="nm">{{ $c['name'] }}</div>
            </button>
        @endforeach
        @foreach($parents as $p)
            <button type="button" class="g-profile" data-profile="{{ $p['id'] }}" data-name="{{ $p['name'] }}" data-role="parent" data-pin="{{ $p['has_pin'] ? 1 : 0 }}">
                <div class="g-avatar" style="background:var(--bs-secondary-bg)">{{ $p['avatar'] ?: '🧔' }}</div>
                <div class="nm">{{ $p['name'] }}</div>
                <div class="small text-muted text-capitalize">{{ $p['relation'] }}</div>
            </button>
        @endforeach
    </div>
    <div class="text-center mt-4 d-flex flex-wrap justify-content-center gap-2">
        <a href="{{ route('login') }}" class="btn btn-outline-secondary btn-sm">Log masuk dengan e-mel</a>
        <form method="post" action="{{ route('logout') }}" class="d-none" id="forget-form">@csrf<input type="hidden" name="forget" value="1"></form>
    </div>

    <div class="modal fade" id="pinModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content rounded-4 border-0">
                <form method="post" action="{{ url('/profil') }}" id="pin-form" data-pick="{{ session('pick') }}" class="modal-body p-4 text-center">
                    @csrf
                    <input type="hidden" name="user_id" value="">
                    <input type="hidden" name="secret" value="">
                    <div class="fw-bold fs-5 mb-1" data-who></div>
                    <div class="g-pin-dots">@for($i = 0; $i < 6; $i++)<span></span>@endfor</div>
                    <div class="g-pinpad">
                        @foreach([1,2,3,4,5,6,7,8,9] as $k)<button type="button" data-k="{{ $k }}">{{ $k }}</button>@endforeach
                        <button type="button" data-k="del" aria-label="Padam"><i class="bi bi-backspace"></i></button>
                        <button type="button" data-k="0">0</button>
                        <button type="button" data-k="ok" class="text-emerald" aria-label="Masuk"><i class="bi bi-check-lg"></i></button>
                    </div>
                    <div data-password class="d-none text-start">
                        <label class="form-label fw-semibold">Kata laluan</label>
                        <input type="password" class="form-control mb-3" autocomplete="current-password">
                        <button class="btn btn-primary w-100">Masuk</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endcomponent
@endsection
