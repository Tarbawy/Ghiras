@extends('layouts.app', ['title' => 'Pemasangan', 'nav' => 'none'])
@section('content')
@component('auth._shell', ['wide' => true])
    <div class="g-card p-4 mb-3">
        <h2 class="h5">Semakan sistem</h2>
        <ul class="list-unstyled mb-0">
            @foreach($checks as $label => $ok)
                <li class="py-1"><span class="me-2">{{ $ok ? '✅' : '❌' }}</span>{{ $label }}</li>
            @endforeach
        </ul>
    </div>
    <div class="g-card p-4">
        <h2 class="h5 mb-1">Cipta akaun pentadbir</h2>
        <p class="text-muted small">Langkah ini akan mencipta jadual pangkalan data, data asas dan akaun pentadbir sistem. Isi nama keluarga jika anda juga ingin menggunakan Ghiras untuk keluarga sendiri.</p>
        <form method="post" action="{{ url('/pasang') }}">
            @csrf
            @if($needToken)
                <div class="mb-3"><label class="form-label fw-semibold">Token pemasangan (INSTALL_TOKEN dalam .env)</label><input class="form-control" name="token" required></div>
            @endif
            <div class="mb-3"><label class="form-label fw-semibold">Nama</label><input class="form-control" name="name" value="{{ old('name') }}" required></div>
            <div class="mb-3"><label class="form-label fw-semibold">E-mel</label><input type="email" class="form-control" name="email" value="{{ old('email') }}" required></div>
            <div class="row g-2">
                <div class="col-sm-6 mb-3"><label class="form-label fw-semibold">Kata laluan</label><input type="password" class="form-control" name="password" required></div>
                <div class="col-sm-6 mb-3"><label class="form-label fw-semibold">Sahkan kata laluan</label><input type="password" class="form-control" name="password_confirmation" required></div>
            </div>
            <div class="row g-2">
                <div class="col-sm-8 mb-3"><label class="form-label fw-semibold">Nama keluarga (pilihan)</label><input class="form-control" name="family" value="{{ old('family') }}" placeholder="cth. Keluarga Ahmad"></div>
                <div class="col-sm-4 mb-3"><label class="form-label fw-semibold">Saya</label>
                    <select class="form-select" name="relation"><option value="ayah">Ayah</option><option value="ibu">Ibu</option><option value="penjaga">Penjaga</option></select></div>
            </div>
            <button class="btn btn-primary btn-lg w-100" @disabled(in_array(false, $checks, true))>Pasang Ghiras</button>
        </form>
    </div>
@endcomponent
@endsection
