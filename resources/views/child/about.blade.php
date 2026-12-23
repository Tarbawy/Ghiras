@extends('layouts.app', ['title' => 'Profil saya'])
@section('content')
@php use App\Services\ChildAbout; $total = count(ChildAbout::keys()); $n = count($about); @endphp
<a href="{{ route('child.me') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Saya</a>
<div class="g-card mt-2 d-flex align-items-center gap-3">
    <div class="g-avatar g-avatar-lg">{{ $c['avatar'] ?: '👦' }}</div>
    <div class="flex-grow-1"><h1 class="h4 mb-0">Inilah saya, {{ $c['name'] }}!</h1>
        <div class="small text-muted">{{ $n }} daripada {{ $total }} diisi. Isi yang kamu suka sahaja, sedikit demi sedikit.</div>
        <div class="progress mt-2"><div class="progress-bar" style="width: {{ round($n / $total * 100) }}%"></div></div></div>
</div>
<form method="post" action="{{ route('child.about') }}" class="mt-3">
    @csrf
    @foreach(ChildAbout::SECTIONS as $title => $fields)
    <div class="g-card">
        <div class="g-card-title">{{ $title }}</div>
        @foreach($fields as $k => [$label, $ph])
            <div class="mb-3"><label class="form-label fw-semibold mb-1" for="ab-{{ $k }}">{{ $label }}</label>
            <textarea class="form-control g-auto" rows="1" id="ab-{{ $k }}" name="about[{{ $k }}]" maxlength="{{ ChildAbout::MAX }}" dir="auto" placeholder="{{ $ph }}">{{ old("about.$k", $about[$k] ?? '') }}</textarea></div>
        @endforeach
    </div>
    @endforeach
    <p class="small text-muted mt-3">👀 Ayah dan ibu boleh membaca profil ini. Jangan tulis PIN atau kata laluan di sini.</p>
    <div class="g-sticky-actions"><button class="btn btn-primary btn-lg w-100 shadow">Simpan profil</button></div>
</form>
@endsection
