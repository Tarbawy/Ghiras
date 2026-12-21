@extends('layouts.app', ['title' => 'Luar Talian', 'nav' => 'none'])
@section('content')
<div class="g-auth"><div class="g-auth-card text-center">
    <div style="font-size:4rem">🌱📶</div>
    <h1 class="h4 mt-2">Anda sedang luar talian</h1>
    <p class="text-muted">Sambungan ke pelayan Ghiras terputus. Sabar ya, pokok juga memerlukan masa untuk tumbuh. Cuba lagi sebentar nanti.</p>
    <a href="./" class="btn btn-primary" onclick="location.reload();return false;">Cuba lagi</a>
</div></div>
@endsection
