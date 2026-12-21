@extends('layouts.app', ['title' => 'Ralat pelayan', 'nav' => 'none'])
@section('content')
<div class="g-auth"><div class="g-auth-card text-center">
    <div style="font-size:4rem">🍂</div>
    <h1 class="h4 mt-2">500 · Ralat pelayan</h1>
    <p class="text-muted">Maaf, berlaku masalah teknikal. Sila cuba lagi sebentar nanti.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Kembali ke laman utama</a>
</div></div>
@endsection
