@extends('layouts.app', ['title' => 'Sesi telah tamat', 'nav' => 'none'])
@section('content')
<div class="g-auth"><div class="g-auth-card text-center">
    <div style="font-size:4rem">🍂</div>
    <h1 class="h4 mt-2">419 · Sesi telah tamat</h1>
    <p class="text-muted">Sila muat semula halaman dan cuba sekali lagi.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Kembali ke laman utama</a>
</div></div>
@endsection
