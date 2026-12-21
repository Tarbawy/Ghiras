@extends('layouts.app', ['title' => 'Masuk', 'nav' => 'none'])
@section('content')
<div class="g-auth g-kids-auth">
    <div class="g-auth-card" style="max-width:560px">
        <div class="text-center mb-3">
            <img src="{{ rel_asset('icons/anak.svg') }}" class="g-logo-big g-bounce mb-2" alt="Ghiras Anak">
            <h1 class="h3 mb-0 g-kids-title">Ghiras Anak</h1>
            <div class="small text-muted">Kebun kebaikanku 🌱</div>
        </div>
        @include('partials.flash', ['nav' => 'auth'])

        @if(!$family)
            <div class="g-card p-4">
                <h2 class="h5 mb-1">Assalamualaikum! 👋</h2>
                <p class="text-muted small mb-3">Minta ayah atau ibu masukkan kod keluarga. Ia hanya perlu dibuat sekali pada peranti ini.</p>
                <form method="post" action="{{ route('kids.code') }}" novalidate>
                    @csrf
                    <label class="form-label fw-semibold" for="code">Kod keluarga</label>
                    <input class="form-control form-control-lg text-uppercase fw-bold text-center mb-3" id="code" name="code" value="{{ old('code') }}" maxlength="12" required autocapitalize="characters" autocomplete="off" style="letter-spacing:4px">
                    <button class="btn btn-kids btn-lg w-100">Seterusnya ➜</button>
                </form>
            </div>
        @else
            <div class="text-center mb-3">
                <div class="fw-bold fs-5">Siapa tu? 😊</div>
                <div class="text-muted small">{{ $family->name }}</div>
            </div>
            @if($children)
                <div class="g-profile-grid g-kids-grid">
                    @foreach($children as $c)
                        <button type="button" class="g-profile" data-profile="{{ $c['id'] }}" data-name="{{ $c['name'] }}" data-role="child">
                            <div class="g-avatar">{{ $c['avatar'] ?: '🧒' }}</div>
                            <div class="nm">{{ $c['name'] }}</div>
                        </button>
                    @endforeach
                </div>
            @else
                <div class="g-card text-center text-muted">Belum ada profil anak. Minta ayah atau ibu tambah profil dahulu.</div>
            @endif

            <div class="modal fade" id="pinModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-sm">
                    <div class="modal-content rounded-4 border-0">
                        <form method="post" action="{{ route('kids.entry') }}" id="pin-form" data-pick="{{ session('pick') }}" class="modal-body p-4 text-center">
                            @csrf
                            <input type="hidden" name="user_id" value="">
                            <input type="hidden" name="secret" value="">
                            <div class="fw-bold fs-5 mb-1"><span data-who></span>, masukkan PIN 🔑</div>
                            <div class="g-pin-dots">@for($i = 0; $i < 6; $i++)<span></span>@endfor</div>
                            <div class="g-pinpad">
                                @foreach([1,2,3,4,5,6,7,8,9] as $k)<button type="button" data-k="{{ $k }}">{{ $k }}</button>@endforeach
                                <button type="button" data-k="del" aria-label="Padam"><i class="bi bi-backspace"></i></button>
                                <button type="button" data-k="0">0</button>
                                <button type="button" data-k="ok" class="text-success" aria-label="Masuk"><i class="bi bi-check-lg"></i></button>
                            </div>
                            <div data-password class="d-none"></div>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        <div class="text-center mt-4 small">
            <button type="button" class="btn btn-link btn-sm text-muted text-decoration-none" data-toggle-theme><i data-theme-icon class="bi bi-moon-stars"></i> Mod paparan</button>
            <a href="{{ route('login') }}" class="btn btn-link btn-sm text-muted text-decoration-none">Ibu bapa</a>
        </div>
    </div>
</div>
@endsection
