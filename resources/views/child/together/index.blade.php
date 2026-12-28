@extends('layouts.app', ['title' => 'Main Bersama'])
@section('content')
@php $full = $prizes['cap'] > 0 && $prizes['today'] >= $prizes['cap']; @endphp
<a href="{{ route('child.shop') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Kedai GP</a>
<h1 class="h4 my-2">🤝 Main bersama</h1>

<div id="g-lobby" @unless($why) data-url="{{ rel_route('child.together.rooms') }}" @endunless>@include('child.together._rooms')</div>

@if($why)
<div class="g-card g-empty small"><div class="e">🌿</div>{{ $why }}</div>
@else
<form method="post" action="{{ route('child.together') }}">
    @csrf
    <div class="g-section-title">1. Pilih permainan</div>
    <div class="g-pick">
        @foreach(\App\Services\Together::GAMES as $code => [$icon, $name, $about])
        <label><input type="radio" name="game" value="{{ $code }}" @checked($loop->first)>
            <span><span class="e">{{ $icon }}</span><b class="d-block">{{ $name }}</b><small>{{ $about }}</small>
            @if($prizes['cap'])<small class="gp">🪙 {{ $code === 'masjid' ? "Jika siap, setiap orang {$prizes['team']} GP" : "Pemenang {$prizes['win']} GP, menyertai {$prizes['join']} GP" }}</small>@endif</span></label>
        @endforeach
    </div>
    <div class="g-section-title">2. Pilih soalan</div>
    <div class="g-pick is-small">
        @foreach($topics as $code => [$icon, $name])
        <label><input type="radio" name="topic" value="{{ $code }}" @checked($loop->first)><span>{{ $icon }} <b>{{ $name }}</b></span></label>
        @endforeach
    </div>
    <button class="btn btn-gold btn-lg w-100 mt-3">Ajak adik-beradik</button>
</form>
@if($prizes['cap'])
<p class="small text-muted text-center mt-2 mb-0">{{ $full ? 'Kamu sudah mendapat semua GP permainan untuk hari ini. Kamu masih boleh bermain untuk berseronok.' : 'GP permainan hari ini: ' . $prizes['today'] . ' daripada ' . $prizes['cap'] . '. Amalan memberi lebih banyak GP!' }}</p>
@endif
@endif
<p class="g-principle mt-3">Menang dengan rendah hati, kalah dengan hati terbuka. Yang penting, kita bersama. 🤲</p>
@endsection
@push('scripts')
<script src="{{ asset_v('assets/js/permainan/bersama.js') }}"></script>
@endpush
