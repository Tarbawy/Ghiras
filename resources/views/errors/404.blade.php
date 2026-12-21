@extends('layouts.app', ['title' => 'Halaman tidak dijumpai', 'nav' => 'none'])
@section('content')
<div class="g-auth"><div class="g-auth-card text-center">
    <div style="font-size:4rem">🍂</div>
    <h1 class="h4 mt-2">404 · Halaman tidak dijumpai</h1>
    <p class="text-muted">Mungkin pautan telah berubah atau benih ini belum disemai.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Kembali ke laman utama</a>
</div></div>
@endsection
