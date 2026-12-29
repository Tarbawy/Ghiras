@extends('layouts.app', ['title' => 'Main Bersama'])
@section('content')
@php $full = $prizes['cap'] > 0 && $prizes['today'] >= $prizes['cap']; @endphp
<a href="{{ route('child.home') }}" class="small text-decoration-none"><i class="bi bi-arrow-left"></i> Utama</a>
<h1 class="h4 my-2">🤝 Main bersama</h1>

@if($gift)
<div class="g-card small">🎁 Kamu ada <b>{{ (int) ceil($gift / 60) }} minit</b> masa bermain hadiah. Ia digunakan selepas masa harian kamu habis, dan bakinya disimpan.</div>
@endif
<div id="g-lobby" @unless($why) data-url="{{ rel_route('child.together.rooms') }}" @endunless>@include('child.together._rooms')</div>

@if($why)
<div class="g-card g-empty small"><div class="e">🌿</div>{{ $why }}</div>
@else
<form method="post" action="{{ route('child.together') }}" class="g-ajak">
    @csrf
    @include('child.together._pick')
    <button class="btn btn-gold btn-lg w-100 mt-3">Ajak bermain</button>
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
