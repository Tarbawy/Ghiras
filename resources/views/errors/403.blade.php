@extends('layouts.app', ['title' => 'Akses ditolak', 'nav' => 'none'])
@section('content')
<div class="g-auth"><div class="g-auth-card text-center">
    <div style="font-size:4rem">🍂</div>
    <h1 class="h4 mt-2">403 · Akses ditolak</h1>
    <p class="text-muted">Anda tidak mempunyai kebenaran untuk halaman ini.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Kembali ke laman utama</a>
</div></div>
@endsection
