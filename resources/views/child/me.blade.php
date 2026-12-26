@extends('layouts.app', ['title' => 'Saya'])
@section('content')
<div class="g-card text-center">
    <div class="g-avatar g-avatar-lg mx-auto">{{ $c['avatar'] ?: '👦' }}</div>
    <h1 class="h4 mt-2 mb-0">{{ $c['name'] }}</h1>
    <div class="small text-muted">@ {{ $c['username'] }} · {{ $lvl['icon'] }} {{ $lvl['name'] }}</div>
    <div class="d-flex justify-content-center gap-3 fw-bold mt-2"><span class="text-purple">⭐ {{ num($tot['xp']) }}</span><span class="text-gold">🪙 {{ num($tot['gp']) }}</span></div>
</div>

<a href="{{ route('child.about') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🪪</span><span class="flex-grow-1"><span class="fw-bold d-block">Profil saya</span><span class="small text-muted">Cita-cita, hobi, makanan kegemaran dan lain-lain</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
<a href="{{ route('child.progress') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">📊</span><span class="flex-grow-1"><span class="fw-bold d-block">Prestasi saya</span><span class="small text-muted">Perjalanan kamu minggu dan bulan ini</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
<a href="{{ route('child.reflections') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🌙</span><span class="flex-grow-1"><span class="fw-bold d-block">Muhasabah</span><span class="small text-muted">Apa yang disyukuri, diperbaiki dan diazamkan</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
<a href="{{ route('child.messages') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">💌</span><span class="flex-grow-1"><span class="fw-bold d-block">Pesanan</span><span class="small text-muted">Kata-kata daripada ayah dan ibu</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
@if($boards)
<a href="{{ route('child.boarding') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🏫</span><span class="flex-grow-1"><span class="fw-bold d-block">Borang asrama</span><span class="small text-muted">Imbas atau isi rekod semasa kamu di asrama</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
@endif
<a href="{{ route('child.missions') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🎯</span><span class="flex-grow-1"><span class="fw-bold d-block">Misi saya</span><span class="small text-muted">Cabaran sekarang dan misi yang telah kamu jayakan</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
<a href="{{ route('child.badges') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🏅</span><span class="flex-grow-1"><span class="fw-bold d-block">Lencana saya</span><span class="small text-muted">Sifat baik dan pencapaian kamu</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
<a href="{{ route('child.rewards') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🎁</span><span class="flex-grow-1"><span class="fw-bold d-block">Ganjaran saya</span><span class="small text-muted">Sasaran sekarang dan ganjaran yang telah diterima</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
<a href="{{ route('child.shop') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">🛍️</span><span class="flex-grow-1"><span class="fw-bold d-block">Kedai ganjaran</span><span class="small text-muted">Tebus GP kamu dengan ganjaran daripada ayah dan ibu</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
<a href="{{ route('child.growth') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">📏</span><span class="flex-grow-1"><span class="fw-bold d-block">Jejak Tumbesaran</span><span class="small text-muted">Umur, tinggi, berat dan saiz kamu dari semasa ke semasa</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>
<a href="{{ route('child.feelings') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body">
    <span style="font-size:2rem">💗</span><span class="flex-grow-1"><span class="fw-bold d-block">Perasaan saya</span><span class="small text-muted">Catat dan lihat semula perasaan kamu</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>

<a href="{{ route('child.recovery') }}" class="g-card d-flex align-items-center gap-3 text-decoration-none text-body mb-3">
    <span style="font-size:2rem">🔧</span><span class="flex-grow-1"><span class="fw-bold d-block">Baiki dan pulih</span><span class="small text-muted">GP yang ditolak, sebabnya dan cara memulihkannya</span></span><i class="bi bi-chevron-right text-muted"></i>
</a>

<form method="post" action="{{ route('child.me') }}" class="g-card">
    @csrf
    <div class="g-card-title">🎨 Tukar avatar</div>
    <div class="mb-3">@include('partials.avatar-field', ['value' => $c['avatar'], 'id' => 'saya'])</div>
    <button class="btn btn-primary">Simpan</button>
</form>

<form method="post" action="{{ route('child.pin') }}" class="g-card" id="pin">
    @csrf
    <div class="g-card-title">🔐 Tukar PIN</div>
    <div class="row g-2">
        @foreach(['current_pin' => ['PIN sekarang', 'current-password'], 'pin' => ['PIN baharu', 'new-password'], 'pin_confirmation' => ['Ulang PIN baharu', 'new-password']] as $n => [$label, $ac])
        <div class="col-12 col-sm-4">
            <label class="form-label small fw-semibold mb-1" for="{{ $n }}">{{ $label }}</label>
            <input type="password" class="form-control text-center fw-bold" id="{{ $n }}" name="{{ $n }}" inputmode="numeric" pattern="[0-9]{4,6}" minlength="4" maxlength="6" required placeholder="4–6 digit" autocomplete="{{ $ac }}">
        </div>
        @endforeach
    </div>
    <div class="form-text mb-2">Lupa PIN? Ayah atau ibu boleh menetapkan PIN baharu untuk kamu.</div>
    <button class="btn btn-primary">Tukar PIN</button>
</form>

@includeWhen(!\App\Support\Ctx::viewing(), 'partials.notifikasi', ['kids' => true])

<div class="g-card">
    <div class="g-card-title">🧾 Sejarah mata</div>
    @forelse($transactions as $t)
        <div class="d-flex justify-content-between border-bottom py-2 small">
            <div><div class="fw-semibold">{{ $t['reason'] }}</div>@if($t['source'] === 'deduction')<a href="{{ route('child.recovery') }}">Lihat pemulihan</a>@endif<div class="text-muted">{{ \Carbon\Carbon::parse($t['created_at'])->format('d/m H:i') }}</div></div>
            <div class="text-end fw-bold text-nowrap">
                @if($t['xp'])<div class="{{ $t['xp'] > 0 ? 'text-purple' : 'text-danger' }}">{{ $t['xp'] > 0 ? '+' : '' }}{{ $t['xp'] }} XP</div>@endif
                @if($t['gp'])<div class="{{ $t['gp'] > 0 || $t['source'] === 'redeem' ? 'text-gold' : 'text-danger' }}">{{ $t['gp'] > 0 ? '+' : '' }}{{ $t['gp'] }} GP</div>@endif
            </div>
        </div>
    @empty
        <div class="g-empty small"><div class="e">🌰</div>Belum ada mata. Jom mulakan amalan pertama!</div>
    @endforelse
</div>

<div class="d-grid gap-2">
    <button type="button" class="btn btn-light border" data-toggle-theme><i data-theme-icon class="bi bi-moon-stars"></i> Tukar mod cerah / gelap</button>
    <form method="post" action="{{ route('switch') }}" class="d-grid" data-leave>@csrf<button class="btn btn-light border"><i class="bi bi-people"></i> Tukar profil</button></form>
    <form method="post" action="{{ route('logout') }}" class="d-grid" data-leave="keluar">@csrf<button class="btn btn-outline-danger"><i class="bi bi-box-arrow-right"></i> Log keluar</button></form>
</div>
@include('partials.parents-can-view')
@endsection
