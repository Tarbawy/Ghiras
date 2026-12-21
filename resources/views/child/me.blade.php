@extends('layouts.app', ['title' => 'Saya'])
@section('content')
<div class="g-card text-center">
    <div class="g-avatar g-avatar-lg mx-auto">{{ $c['avatar'] ?: '👦' }}</div>
    <h1 class="h4 mt-2 mb-0">{{ $c['name'] }}</h1>
    <div class="small text-muted">@ {{ $c['username'] }} · {{ $lvl['icon'] }} {{ $lvl['name'] }}</div>
    <div class="d-flex justify-content-center gap-3 fw-bold mt-2"><span class="text-purple">⭐ {{ num($tot['xp']) }}</span><span class="text-gold">🪙 {{ num($tot['gp']) }}</span></div>
</div>

<form method="post" action="{{ route('child.me') }}" class="g-card">
    @csrf
    <div class="g-card-title">🎨 Tukar avatar</div>
    <div class="emoji-picker mb-3">
        @foreach($avatars as $a)
            <label><input type="radio" name="avatar" value="{{ $a }}" @checked($c['avatar'] === $a)><span>{{ $a }}</span></label>
        @endforeach
    </div>
    <button class="btn btn-primary">Simpan</button>
</form>

<div class="g-card">
    <div class="g-card-title">🧾 Sejarah mata</div>
    @forelse($transactions as $t)
        <div class="d-flex justify-content-between border-bottom py-2 small">
            <div><div class="fw-semibold">{{ $t['reason'] }}</div><div class="text-muted">{{ \Carbon\Carbon::parse($t['created_at'])->format('d/m H:i') }}</div></div>
            <div class="text-end fw-bold text-nowrap">
                @if($t['xp'])<div class="{{ $t['xp'] > 0 ? 'text-purple' : 'text-danger' }}">{{ $t['xp'] > 0 ? '+' : '' }}{{ $t['xp'] }} XP</div>@endif
                @if($t['gp'])<div class="{{ $t['gp'] > 0 ? 'text-gold' : 'text-danger' }}">{{ $t['gp'] > 0 ? '+' : '' }}{{ $t['gp'] }} GP</div>@endif
            </div>
        </div>
    @empty
        <div class="g-empty small"><div class="e">🌰</div>Belum ada mata. Jom mulakan amalan pertama!</div>
    @endforelse
</div>

<div class="d-grid gap-2">
    <button type="button" class="btn btn-light border" data-toggle-theme><i data-theme-icon class="bi bi-moon-stars"></i> Tukar mod cerah / gelap</button>
    <form method="post" action="{{ route('switch') }}" class="d-grid">@csrf<button class="btn btn-light border"><i class="bi bi-people"></i> Tukar profil</button></form>
    <form method="post" action="{{ route('logout') }}" class="d-grid">@csrf<button class="btn btn-outline-danger"><i class="bi bi-box-arrow-right"></i> Log keluar</button></form>
</div>
@endsection
