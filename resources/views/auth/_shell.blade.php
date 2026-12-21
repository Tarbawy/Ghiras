{{-- Rangka skrin log masuk --}}
<div class="g-auth">
    <div class="g-auth-card {{ $wide ?? false ? '' : '' }}" style="{{ ($wide ?? false) ? 'max-width:640px' : '' }}">
        <div class="text-center mb-4">
            <img src="{{ rel_asset('icons/logo.svg') }}" class="g-logo-big mb-2" alt="Ghiras">
            <h1 class="h3 mb-0">GHIRAS <span class="arabic text-muted fw-bold">غِرَاس</span></h1>
            <div class="g-slogan small">Menanam Kebaikan, Menuai Kesolehan</div>
        </div>
        @include('partials.flash', ['nav' => 'auth'])
        {{ $slot }}
        <div class="text-center mt-4 small text-muted">
            <button type="button" class="btn btn-link btn-sm text-muted text-decoration-none" data-toggle-theme><i data-theme-icon class="bi bi-moon-stars"></i> Mod paparan</button>
        </div>
    </div>
</div>
