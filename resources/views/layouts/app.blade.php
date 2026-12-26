@php
    use App\Support\Ctx;
    $nav = $nav ?? (auth()->check() ? ((request()->routeIs('admin.*') && Ctx::isAdmin()) ? 'admin' : (Ctx::isChild() ? 'child' : (Ctx::isParent() ? 'parent' : (Ctx::isAdmin() ? 'admin' : 'none')))) : 'none');
    $pendingCount = $nav === 'parent' ? \App\Services\Tracker::pendingCount(Ctx::familyId()) + \App\Services\Recovery::waitingCount(Ctx::familyId()) + \App\Services\QuranTasks::waitingCount(Ctx::familyId()) + \App\Services\Hadiths::waitingCount(Ctx::familyId()) : 0;
    $user = auth()->user();
    // App Ghiras Anak (PWA berasingan, skop /anak/)
    $kidsApp = request()->is('anak', 'anak/*');
    // Ibu bapa sedang melihat paparan anak (lihat sahaja)
    $viewing = Ctx::viewing();
@endphp
<!DOCTYPE html>
<html lang="ms" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if($nav === 'child' && !$viewing && Ctx::isChild())<meta name="ghiras-child" content="{{ $user->id }}">@endif
    @if($user && Ctx::familyId() && !$viewing)<meta name="ghiras-user" content="{{ $user->id }}">@endif
    <meta name="theme-color" content="{{ $kidsApp ? '#F97316' : '#059669' }}">
    <meta name="description" content="Ghiras — Sistem Tarbiah dan Pembangunan Sahsiah Keluarga">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="{{ $kidsApp ? 'Ghiras Anak' : 'Ghiras' }}">
    <title>{{ isset($title) ? $title . ' · ' : '' }}{{ $kidsApp ? 'Ghiras Anak' : 'Ghiras | غِرَاس' }}</title>
    <link rel="manifest" href="{{ rel_asset($kidsApp && !$viewing ? 'anak.webmanifest' : 'manifest.webmanifest') }}">
    <link rel="icon" href="{{ rel_asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" href="{{ rel_asset($kidsApp ? 'icons/anak.svg' : 'icons/logo.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ rel_asset($kidsApp ? 'icons/anak-180.png' : 'icons/apple-touch-icon.png') }}">
    <script>
        (function () { var t = localStorage.getItem('ghiras-theme'); if (!t || t === 'auto') t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; document.documentElement.setAttribute('data-bs-theme', t); })();
        window.GHIRAS_BASE = @json(rel_asset(''));
    </script>
    <link rel="stylesheet" href="{{ asset_v('assets/vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset_v('assets/vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    <link rel="stylesheet" href="{{ asset_v('assets/css/app.css') }}">
    @stack('head')
</head>
<body class="{{ $nav === 'none' ? 'no-nav' : 'has-nav' }} {{ $kidsApp ? 'g-kids' : '' }} {{ $bodyClass ?? '' }}">

@if($nav !== 'none')
<header class="g-topbar">
    <div class="container-lg d-flex align-items-center gap-2 py-2">
        <a href="{{ Ctx::home() }}" class="g-brand me-auto">
            @if($kidsApp)
                <img src="{{ rel_asset('icons/anak.svg') }}" alt=""> <span class="g-kids-title">GHIRAS ANAK</span>
            @else
                <img src="{{ rel_asset('icons/logo.svg') }}" alt=""> GHIRAS <span class="ar d-none d-sm-inline">غِرَاس</span>
            @endif
        </a>
        <nav class="g-desktop-nav d-none d-lg-flex gap-1 me-2">
            @include('partials.nav-links', ['nav' => $nav, 'pendingCount' => $pendingCount, 'desktop' => true])
        </nav>
        @if($nav === 'parent' && $pendingCount)
            <a href="{{ route('parent.approvals') }}" class="g-icon-btn" title="Pengesahan"><i class="bi bi-bell"></i><span class="badge rounded-pill text-bg-danger">{{ $pendingCount }}</span></a>
        @endif
        <button type="button" class="g-icon-btn" data-toggle-theme title="Mod cerah/gelap"><i data-theme-icon class="bi bi-moon-stars"></i></button>
        @if($viewing)
            <span class="px-1" style="font-size:1.5rem" aria-hidden="true">{{ $viewing['avatar'] ?: '👦' }}</span>
        @else
        <div class="dropdown">
            <button class="g-icon-btn" data-bs-toggle="dropdown" aria-label="Menu akaun"><span style="font-size:1.5rem">{{ $user->avatar ?: '👤' }}</span></button>
            <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-4">
                <li class="px-3 py-2"><div class="fw-bold">{{ $user->name }}</div>
                    <div class="small text-muted">{{ match($nav) { 'parent' => 'Ibu bapa', 'child' => 'Anak', 'admin' => 'Pentadbir sistem', default => '' } }}{{ Ctx::family() ? ' · ' . Ctx::family()->name : '' }}</div></li>
                <li><hr class="dropdown-divider"></li>
                @if($nav === 'parent')
                    <li><a class="dropdown-item" href="{{ route('parent.settings') }}"><i class="bi bi-gear me-2"></i>Tetapan</a></li>
                @elseif($nav === 'child')
                    <li><a class="dropdown-item" href="{{ route('child.me') }}"><i class="bi bi-person me-2"></i>Profil saya</a></li>
                @endif
                @if(Ctx::isAdmin() && $nav !== 'admin')
                    <li><a class="dropdown-item" href="{{ route('admin.home') }}"><i class="bi bi-shield-lock me-2"></i>Pentadbir sistem</a></li>
                @elseif($nav === 'admin' && Ctx::isParent())
                    <li><a class="dropdown-item" href="{{ route('parent.home') }}"><i class="bi bi-house-heart me-2"></i>Keluarga saya</a></li>
                @endif
                @if(Ctx::familyId())
                    <li><form method="post" action="{{ route('switch') }}" data-leave>@csrf<button class="dropdown-item"><i class="bi bi-people me-2"></i>Tukar profil</button></form></li>
                @endif
                <li><form method="post" action="{{ route('logout') }}" data-leave="keluar">@csrf<button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Log keluar</button></form></li>
            </ul>
        </div>
        @endif
    </div>
    @if($viewing)
    <div class="g-viewing" role="status">
        <form method="post" action="{{ route('parent.children.view.stop') }}" class="container-lg d-flex align-items-center gap-2 py-2">
            @csrf
            <i class="bi bi-eye-fill"></i>
            <span class="flex-grow-1">Anda sedang melihat paparan <strong>{{ $viewing['name'] }}</strong> <span class="text-nowrap">(lihat sahaja)</span></span>
            <button class="btn btn-sm btn-light fw-bold text-nowrap"><i class="bi bi-arrow-left"></i> Kembali</button>
        </form>
    </div>
    @endif
</header>
@endif

<main class="{{ $nav === 'none' ? '' : 'container-lg py-3' }}" style="{{ $nav === 'none' ? '' : 'max-width: 1080px' }}">
    @include('partials.flash')
    @if($viewing)
        {{-- Semua borang dan butang dimatikan sekali gus; pautan masih boleh dibuka --}}
        <fieldset disabled class="g-view-only">@yield('content')</fieldset>
    @else
        @yield('content')
    @endif
</main>

@if($nav !== 'none')
<nav class="g-bottom-nav" aria-label="Navigasi utama">
    @include('partials.nav-links', ['nav' => $nav, 'pendingCount' => $pendingCount, 'desktop' => false])
</nav>
@endif

<script src="{{ asset_v('assets/vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset_v('assets/js/segerak.js') }}"></script>
<script src="{{ asset_v('assets/js/app.js') }}"></script>
<script src="{{ asset_v('assets/js/notifikasi.js') }}"></script>
@stack('scripts')
</body>
</html>
